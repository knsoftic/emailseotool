<?php

namespace Tests\Feature\Mail;

use App\Models\Admin;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Dns\TlsProbe;
use App\Services\Mail\DkimKeyStore;
use App\Services\Mail\DoveadmClient;
use App\Services\Mail\MailboxUsageSync;
use App\Services\Mail\MailLogImporter;
use App\Services\Mail\MailServerStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 4: Dovecot API (sizes, inbox counts, removing deleted mail), DKIM key files
 * for Rspamd and the admin's Mail Server page.
 */
class MailServerIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'http://127.0.0.1:8095/doveadm/v1';

    private User $user;

    private Domain $domain;

    private ?string $dkimDir = null;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mailserver.connected' => true,
            'mailserver.doveadm.url' => self::API,
            'mailserver.doveadm.key' => 'test-api-key',
        ]);

        $this->user = User::factory()->create(['name' => 'Usman']);
        $this->domain = Domain::factory()->create(['name' => 'hunario.com']);
    }

    protected function tearDown(): void
    {
        if ($this->dkimDir !== null) {
            array_map('unlink', glob($this->dkimDir.'/*') ?: []);
            @rmdir($this->dkimDir);
        }
        parent::tearDown();
    }

    private function mailbox(string $local, ?User $owner = null): EmailAccount
    {
        return EmailAccount::factory()->for($owner ?? $this->user)->for($this->domain)
            ->create(['local_part' => $local, 'email' => "{$local}@hunario.com"]);
    }

    /**
     * Fake doveadm API: answers every command like Dovecot does; $errors maps a
     * command name to an exit code to return instead.
     *
     * @param  array<string, int>  $errors
     */
    private function fakeDovecot(array $errors = []): void
    {
        Http::fake([self::API => function (Request $request) use ($errors) {
            $answers = [];
            foreach ($request->data() as [$command, $params, $tag]) {
                $params = (array) $params; // sent as a JSON object
                if (isset($errors[$command])) {
                    $answers[] = ['error', ['type' => 'exitCode', 'exitCode' => $errors[$command]], $tag];

                    continue;
                }

                $answers[] = ['doveadmResponse', match ($command) {
                    'quotaGet' => [
                        ['root' => 'User quota', 'type' => 'STORAGE', 'value' => str_starts_with($params['user'], 'usman') ? '2048' : '0', 'limit' => '1048576', 'percent' => '0'],
                        ['root' => 'User quota', 'type' => 'MESSAGE', 'value' => '14', 'limit' => '-', 'percent' => '0'],
                    ],
                    'mailboxStatus' => [['mailbox' => 'INBOX', 'messages' => '12', 'unseen' => '3']],
                    default => [],
                }, $tag];
            }

            return Http::response($answers);
        }]);
    }

    public function test_usage_sync_copies_sizes_and_inbox_counts(): void
    {
        $usman = $this->mailbox('usman');
        $info = $this->mailbox('info');
        $this->fakeDovecot();

        $this->artisan('mail:sync-usage')->expectsOutputToContain('Synced 2 mailboxes')->assertSuccessful();

        $usman->refresh();
        $this->assertSame(2048 * 1024, $usman->used_bytes);
        $this->assertSame(12, $usman->inbox_messages);
        $this->assertSame(3, $usman->inbox_unread);
        $this->assertNotNull($usman->last_synced_at);
        $this->assertSame(0, $info->fresh()->used_bytes);

        Http::assertSent(fn (Request $request) => $request->url() === self::API
            && $request->header('Authorization')[0] === 'X-Dovecot-API '.base64_encode('test-api-key')
            && $request->data()[0][0] === 'quotaGet'
            && ((array) $request->data()[1][1])['mailboxMask'] === ['INBOX']);

        // The user panel shows the unread count.
        $this->actingAs($this->user)->get('/')->assertSee('Unread emails')->assertSee('24 in inbox');
    }

    public function test_usage_sync_reports_an_unreachable_server(): void
    {
        $this->mailbox('usman');
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $this->artisan('mail:sync-usage')->assertFailed();
        $this->assertStringContainsString('not reachable', Cache::get(MailboxUsageSync::LAST_RUN_KEY)['error']);

        config(['mailserver.doveadm.url' => null]);
        $this->artisan('mail:sync-usage')->expectsOutputToContain('nothing to sync')->assertSuccessful();
    }

    public function test_deleting_a_mailbox_first_removes_its_mail_from_the_server(): void
    {
        $account = $this->mailbox('usman');
        $this->fakeDovecot();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->delete(route('admin.email-accounts.destroy', $account))
            ->assertSessionHas('success');

        $this->assertModelMissing($account);
        Http::assertSent(fn (Request $request) => $request->data()[0][0] === 'expunge'
            && (array) $request->data()[0][1] === ['user' => 'usman@hunario.com', 'query' => ['mailbox', '*', 'all']]);
    }

    public function test_mailbox_stays_when_its_mail_cannot_be_removed(): void
    {
        $account = $this->mailbox('usman');
        $this->fakeDovecot(['expunge' => 75]);

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->delete(route('admin.email-accounts.destroy', $account))
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'was not deleted') && str_contains($message, 'doveadm error 75'));

        $this->assertModelExists($account);
    }

    public function test_a_never_used_mailbox_can_be_deleted(): void
    {
        $account = $this->mailbox('usman');
        $this->fakeDovecot(['expunge' => DoveadmClient::NO_SUCH_USER]);

        $this->actingAs(Admin::factory()->create(), 'admin')->delete(route('admin.email-accounts.destroy', $account));

        $this->assertModelMissing($account);
    }

    public function test_deleting_a_user_empties_all_their_mailboxes_first(): void
    {
        $this->mailbox('usman');
        $this->mailbox('info');
        $this->fakeDovecot();

        $this->actingAs(Admin::factory()->create(), 'admin')->delete(route('admin.users.destroy', $this->user));

        $this->assertModelMissing($this->user);
        Http::assertSent(fn (Request $request) => count($request->data()) === 2
            && collect($request->data())->pluck('1.user')->sort()->values()->all() === ['info@hunario.com', 'usman@hunario.com']);
    }

    public function test_user_stays_when_the_mail_server_is_down(): void
    {
        $this->mailbox('usman');
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->delete(route('admin.users.destroy', $this->user))
            ->assertSessionHas('error');

        $this->assertModelExists($this->user);
        $this->assertSame(1, EmailAccount::count());
    }

    public function test_without_a_mail_server_nothing_is_called(): void
    {
        config(['mailserver.connected' => false]);
        $account = $this->mailbox('usman');
        Http::fake();

        $this->actingAs(Admin::factory()->create(), 'admin')->delete(route('admin.email-accounts.destroy', $account));

        $this->assertModelMissing($account);
        Http::assertNothingSent();
    }

    public function test_dkim_keys_are_written_for_rspamd_and_kept_in_line(): void
    {
        $this->dkimDir = sys_get_temp_dir().'/dkim-'.uniqid();
        mkdir($this->dkimDir);
        config(['mailserver.dkim_key_path' => $this->dkimDir]);
        $this->domain->update(['dkim_private_key' => "-----BEGIN PRIVATE KEY-----\nabc\n-----END PRIVATE KEY-----\n"]);
        $other = Domain::factory()->create(['name' => 'knsoftic.com', 'dkim_selector' => 'mail']);
        file_put_contents($this->dkimDir.'/old-domain.com.mail.key', 'stale');

        $this->artisan('mail:sync-dkim')->expectsOutputToContain('2 written, 0 unchanged, 1 removed')->assertSuccessful();

        $this->assertStringEqualsFile($this->dkimDir.'/hunario.com.mail.key', "-----BEGIN PRIVATE KEY-----\nabc\n-----END PRIVATE KEY-----\n");
        $this->assertFileExists($this->dkimDir.'/knsoftic.com.mail.key');
        $this->assertFileDoesNotExist($this->dkimDir.'/old-domain.com.mail.key');
        $this->assertStringEqualsFile($this->dkimDir.'/selectors.map', "hunario.com mail\nknsoftic.com mail\n");

        // Nothing changed: nothing rewritten. A deleted domain loses its key.
        $this->artisan('mail:sync-dkim')->expectsOutputToContain('0 written, 2 unchanged, 0 removed');
        $other->delete();
        $this->artisan('mail:sync-dkim')->expectsOutputToContain('0 written, 1 unchanged, 1 removed');
        $this->assertFileDoesNotExist($this->dkimDir.'/knsoftic.com.mail.key');
    }

    public function test_dkim_sync_reports_a_missing_folder(): void
    {
        config(['mailserver.dkim_key_path' => sys_get_temp_dir().'/missing-'.uniqid()]);

        $this->artisan('mail:sync-dkim')->assertFailed();
        $this->assertStringContainsString('does not exist', Cache::get(DkimKeyStore::LAST_RUN_KEY)['error']);

        config(['mailserver.dkim_key_path' => null]);
        $this->artisan('mail:sync-dkim')->expectsOutputToContain('nothing to write')->assertSuccessful();
    }

    public function test_status_checks_report_real_state(): void
    {
        config(['mailserver.hostname' => 'mail.hunario.com', 'mailserver.log_file' => '/var/log/hunario-mail.log', 'mailserver.dkim_key_path' => null]);
        $this->fakeDovecot();
        Cache::forever(MailLogImporter::LAST_RUN_KEY, ['at' => now()->subMinute()->toIso8601String(), 'error' => null, 'lines' => 40, 'events' => 12, 'logs' => 3]);
        Cache::forever(MailboxUsageSync::LAST_RUN_KEY, ['at' => now()->subHour()->toIso8601String(), 'synced' => 2, 'failed' => 0]);

        $tls = $this->createMock(TlsProbe::class);
        $tls->expects($this->never())->method('check');

        // Ports: SMTP answers, IMAP does not (so the SSL check waits).
        $status = new class(app(DoveadmClient::class), $tls) extends MailServerStatus
        {
            protected function port(string $label, int $port, bool $readBanner): array
            {
                return $port === 993
                    ? ['label' => $label, 'ok' => false, 'detail' => 'Nothing answers on this port.']
                    : ['label' => $label, 'ok' => true, 'detail' => 'Answering: 220 mail.hunario.com ESMTP'];
            }
        };

        $checks = collect($status->checks())->keyBy('label');

        $this->assertTrue($checks['Incoming mail (SMTP, port 25)']['ok']);
        $this->assertFalse($checks['IMAP, SSL (port 993)']['ok']);
        $this->assertTrue($checks['Dovecot API (mailbox sizes, removing deleted mail)']['ok']);
        $this->assertNull($checks['SSL certificate of mail.hunario.com']['ok']);
        $this->assertTrue($checks['Mail log import (every minute)']['ok']);
        $this->assertStringContainsString('40 log lines read, 3 email records written', $checks['Mail log import (every minute)']['detail']);
        $this->assertNull($checks['DKIM keys for Rspamd (every minute)']['ok']);
        $this->assertFalse($checks['Mailbox sizes and inbox counts (every 5 minutes)']['ok']);
        $this->assertStringContainsString('scheduler seems to have stopped', $checks['Mailbox sizes and inbox counts (every 5 minutes)']['detail']);
    }

    public function test_mail_server_page_lists_checks_and_filtered_activity(): void
    {
        $account = $this->mailbox('usman');
        EmailLog::create(['email_account_id' => $account->id, 'direction' => 'out', 'to_email' => 'ali@gmail.com', 'subject' => 'Quarterly report', 'status' => 'bounced', 'smtp_response' => '550 5.1.1 User unknown']);
        EmailLog::create(['email_account_id' => $account->id, 'direction' => 'in', 'from_email' => 'sara@yahoo.com', 'subject' => 'Lunch?', 'status' => 'received']);

        $this->app->instance(MailServerStatus::class, new class extends MailServerStatus
        {
            public function __construct() {}

            public function checks(): array
            {
                return [['label' => 'Incoming mail (SMTP, port 25)', 'ok' => true, 'detail' => 'Answering: 220 mail.hunario.com ESMTP']];
            }
        });

        // Users cannot open it.
        $this->actingAs($this->user)->get('/admin/mail-server')->assertRedirect('/admin/login');

        $this->actingAs(Admin::factory()->create(), 'admin')->get(route('admin.mail-server.index'))
            ->assertOk()
            ->assertSee('220 mail.hunario.com ESMTP')
            ->assertSee('Quarterly report')
            ->assertSee('550 5.1.1 User unknown')
            ->assertSee('Lunch?');

        $this->get(route('admin.mail-server.index', ['direction' => 'in']))
            ->assertSee('Lunch?')
            ->assertDontSee('Quarterly report');

        $this->get(route('admin.mail-server.index', ['status' => 'bounced']))
            ->assertSee('Quarterly report')
            ->assertDontSee('Lunch?');
    }
}
