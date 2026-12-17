<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Services\Dkim\DkimKeyGenerator;
use App\Services\Dns\DnsResolver;
use App\Services\Dns\TlsProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainManagementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::factory()->create();
        config(['mailserver.hostname' => 'mail.hunario.com', 'mailserver.ip' => '203.0.113.10']);
    }

    /**
     * Replace real DNS and TLS lookups with fixed answers.
     *
     * @param  array<string, list<string>>  $txt
     */
    private function fakeDns(array $mx = [], array $a = [], array $txt = [], ?string $ptr = null, bool $ssl = false): void
    {
        $this->app->instance(DnsResolver::class, new class($mx, $a, $txt, $ptr) extends DnsResolver
        {
            public function __construct(private array $mxRecords, private array $aRecords, private array $txtRecords, private ?string $ptrName) {}

            public function mx(string $domain): array
            {
                return $this->mxRecords;
            }

            public function a(string $host): array
            {
                return $this->aRecords;
            }

            public function txt(string $host): array
            {
                return $this->txtRecords[$host] ?? [];
            }

            public function ptr(string $ip): ?string
            {
                return $this->ptrName;
            }
        });

        $this->app->instance(TlsProbe::class, new class($ssl) extends TlsProbe
        {
            public function __construct(private bool $ok) {}

            public function check(string $host, int $port, int $timeout = 6): array
            {
                return ['ok' => $this->ok, 'message' => $this->ok ? 'Valid certificate' : 'No valid SSL'];
            }
        });
    }

    public function test_admin_can_add_a_domain_with_a_real_dkim_key(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post('/admin/domains', ['name' => '  Hunario.COM ', 'mail_host' => '', 'is_active' => '1'])
            ->assertRedirect();

        $domain = Domain::where('name', 'hunario.com')->firstOrFail();
        $this->assertSame('mail.hunario.com', $domain->mail_host);
        $this->assertSame('mail', $domain->dkim_selector);

        // Private key is stored encrypted and is a real RSA key matching the public key.
        $raw = \DB::table('domains')->where('id', $domain->id)->value('dkim_private_key');
        $this->assertStringNotContainsString('PRIVATE KEY', $raw);
        $private = openssl_pkey_get_private($domain->dkim_private_key);
        $this->assertNotFalse($private);
        $public = preg_replace('/-----[^-]+-----|\s+/', '', openssl_pkey_get_details($private)['key']);
        $this->assertSame($domain->dkim_public_key, $public);
    }

    public function test_domain_name_is_validated_and_unique(): void
    {
        Domain::factory()->create(['name' => 'hunario.com']);

        $this->actingAs($this->admin, 'admin')->post('/admin/domains', ['name' => 'hunario.com'])->assertSessionHasErrors('name');
        $this->post('/admin/domains', ['name' => 'http://site.com'])->assertSessionHasErrors('name');
        $this->post('/admin/domains', ['name' => 'nodot'])->assertSessionHasErrors('name');
        $this->post('/admin/domains', ['name' => 'ok.com', 'mail_host' => 'bad host'])->assertSessionHasErrors('mail_host');
    }

    public function test_domain_page_shows_the_dns_records_to_add(): void
    {
        $domain = Domain::factory()->create(['name' => 'hunario.com', 'mail_host' => 'mail.hunario.com']);

        $this->actingAs($this->admin, 'admin')->get(route('admin.domains.show', $domain))
            ->assertOk()
            ->assertSee('mail._domainkey.hunario.com')
            ->assertSee('v=DKIM1; k=rsa; p='.$domain->dkim_public_key)
            ->assertSee('v=spf1 mx ip4:203.0.113.10 ~all')
            ->assertSee('_dmarc.hunario.com')
            ->assertSee('203.0.113.10');
    }

    public function test_dns_check_passes_when_all_records_are_correct(): void
    {
        $domain = Domain::factory()->create(['name' => 'hunario.com', 'mail_host' => 'mail.hunario.com']);

        $this->fakeDns(
            mx: ['mail.hunario.com'],
            a: ['203.0.113.10'],
            txt: [
                'hunario.com' => ['google-site-verification=abc', 'v=spf1 mx ~all'],
                'mail._domainkey.hunario.com' => [$domain->dkimRecordValue()],
                '_dmarc.hunario.com' => ['v=DMARC1; p=none'],
            ],
            ptr: 'mail.hunario.com',
            ssl: true,
        );

        $this->actingAs($this->admin, 'admin')->post(route('admin.domains.check', $domain))
            ->assertRedirect(route('admin.domains.show', $domain))
            ->assertSessionHas('success', 'DNS checked: 5 of 5 checks passed.');

        $domain->refresh();
        $this->assertTrue($domain->mx_ok && $domain->spf_ok && $domain->dkim_ok && $domain->dmarc_ok && $domain->ssl_ok);
        $this->assertTrue($domain->isVerified());
        $this->assertNotNull($domain->verified_at);
        $this->assertTrue($domain->dns_report['ptr']['ok']);
    }

    public function test_dns_check_reports_each_problem(): void
    {
        $domain = Domain::factory()->create(['name' => 'hunario.com', 'mail_host' => 'mail.hunario.com']);

        $this->fakeDns(
            mx: ['aspmx.l.google.com'],
            a: ['198.51.100.7'],
            txt: [
                'hunario.com' => ['v=spf1 include:_spf.google.com ~all', 'v=spf1 mx ~all'],
                'mail._domainkey.hunario.com' => ['v=DKIM1; k=rsa; p=SOMEOTHERKEY'],
            ],
        );

        $this->actingAs($this->admin, 'admin')->post(route('admin.domains.check', $domain))
            ->assertSessionHas('error', 'DNS checked: 0 of 5 checks passed.');

        $domain->refresh();
        $this->assertFalse($domain->mx_ok);
        $this->assertStringContainsString('aspmx.l.google.com', $domain->dns_report['mx']['message']);
        $this->assertStringContainsString('More than one SPF', $domain->dns_report['spf']['message']);
        $this->assertStringContainsString('does not match', $domain->dns_report['dkim']['message']);
        $this->assertStringContainsString('No DMARC', $domain->dns_report['dmarc']['message']);
        $this->assertNull($domain->verified_at);
    }

    public function test_mx_fails_when_the_mail_host_points_to_another_server(): void
    {
        $domain = Domain::factory()->create(['name' => 'hunario.com', 'mail_host' => 'mail.hunario.com']);
        $this->fakeDns(mx: ['mail.hunario.com'], a: ['198.51.100.7']);

        $this->actingAs($this->admin, 'admin')->post(route('admin.domains.check', $domain));

        $this->assertFalse($domain->fresh()->mx_ok);
        $this->assertStringContainsString('not to this server', $domain->fresh()->dns_report['mx']['message']);
    }

    public function test_changing_the_mail_host_clears_old_dns_results(): void
    {
        $domain = Domain::factory()->create(['mail_host' => 'mail.old.test']);
        $domain->forceFill(['mx_ok' => true, 'spf_ok' => true, 'last_checked_at' => now()])->save();

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.domains.update', $domain), ['mail_host' => 'mx.new.test', 'is_active' => '1'])
            ->assertRedirect(route('admin.domains.show', $domain));

        $domain->refresh();
        $this->assertSame('mx.new.test', $domain->mail_host);
        $this->assertNull($domain->mx_ok);
        $this->assertNull($domain->last_checked_at);
    }

    public function test_domain_with_mailboxes_cannot_be_deleted(): void
    {
        $domain = Domain::factory()->create();
        EmailAccount::factory()->for($domain)->create();

        $this->actingAs($this->admin, 'admin')->from(route('admin.domains.show', $domain))
            ->delete(route('admin.domains.destroy', $domain))
            ->assertSessionHas('error');

        $this->assertModelExists($domain);
    }

    public function test_empty_domain_can_be_deleted(): void
    {
        $domain = Domain::factory()->create();

        $this->actingAs($this->admin, 'admin')->delete(route('admin.domains.destroy', $domain))
            ->assertRedirect(route('admin.domains.index'));

        $this->assertModelMissing($domain);
    }

    public function test_check_dns_command_checks_active_domains(): void
    {
        $active = Domain::factory()->create(['name' => 'active.test', 'mail_host' => 'mail.hunario.com']);
        $inactive = Domain::factory()->inactive()->create(['name' => 'off.test']);
        $this->fakeDns(mx: ['mail.hunario.com'], a: ['203.0.113.10']);

        $this->artisan('domains:check-dns')->expectsOutputToContain('active.test')->assertSuccessful();

        $this->assertTrue($active->fresh()->mx_ok);
        $this->assertNull($inactive->fresh()->last_checked_at);
    }

    public function test_dkim_generator_creates_a_2048_bit_key(): void
    {
        $keys = app(DkimKeyGenerator::class)->generate();

        $details = openssl_pkey_get_details(openssl_pkey_get_private($keys['private']));
        $this->assertSame(2048, $details['bits']);
    }
}
