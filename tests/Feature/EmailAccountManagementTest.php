<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\User;
use App\Support\MailboxPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailAccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private User $user;

    private Domain $domain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::factory()->create();
        $this->user = User::factory()->create(['name' => 'Usman', 'username' => 'usman', 'storage_limit_mb' => 2048]);
        $this->domain = Domain::factory()->create(['name' => 'hunario.com']);
    }

    /**
     * @return array<string, mixed>
     */
    private function mailboxData(array $overrides = []): array
    {
        return $overrides + [
            'user_id' => $this->user->id,
            'domain_id' => $this->domain->id,
            'local_part' => 'usman',
            'password' => '',
            'password_confirmation' => '',
            'quota_mb' => '1024',
            'is_active' => '1',
            'imap_enabled' => '1',
            'smtp_enabled' => '1',
        ];
    }

    public function test_mailbox_gets_a_generated_dovecot_password_hash(): void
    {
        $this->actingAs($this->admin, 'admin')->post('/admin/email-accounts', $this->mailboxData(['local_part' => ' Usman ']))
            ->assertRedirect(route('admin.email-accounts.index'));

        $account = EmailAccount::where('email', 'usman@hunario.com')->firstOrFail();
        $generated = session('generated_password');

        $this->assertSame('usman@hunario.com', $generated['for']);
        $this->assertSame(16, strlen($generated['password']));
        $this->assertStringStartsWith('{SHA512-CRYPT}$6$rounds=5000$', $account->password_hash);
        $this->assertStringNotContainsString($generated['password'], $account->password_hash);
        $this->assertTrue($account->checkPassword($generated['password']));
        $this->assertFalse($account->checkPassword('wrong-password'));
        $this->assertTrue($account->imap_enabled && $account->smtp_enabled && $account->is_active);
        $this->assertSame(1024, $account->quota_mb);
    }

    public function test_typed_password_is_used_and_not_shown_again(): void
    {
        $this->actingAs($this->admin, 'admin')->post('/admin/email-accounts', $this->mailboxData([
            'password' => 'my-own-pass-123',
            'password_confirmation' => 'my-own-pass-123',
        ]))->assertSessionMissing('generated_password');

        $this->assertTrue(EmailAccount::where('email', 'usman@hunario.com')->firstOrFail()->checkPassword('my-own-pass-123'));
    }

    public function test_hash_works_with_crypt_like_dovecot_does(): void
    {
        $hash = MailboxPassword::hash('Secret123');
        $crypted = substr($hash, strlen('{SHA512-CRYPT}'));

        $this->assertSame($crypted, crypt('Secret123', $crypted));
    }

    public function test_quota_cannot_exceed_the_users_free_storage(): void
    {
        EmailAccount::factory()->for($this->user)->for($this->domain)->create(['local_part' => 'first', 'quota_mb' => 1500]);

        $this->actingAs($this->admin, 'admin')->post('/admin/email-accounts', $this->mailboxData(['quota_mb' => '600']))
            ->assertSessionHasErrors('quota_mb');

        $this->post('/admin/email-accounts', $this->mailboxData(['quota_mb' => '548']))->assertSessionHasNoErrors();
    }

    public function test_duplicate_address_and_bad_names_are_rejected(): void
    {
        EmailAccount::factory()->for($this->user)->for($this->domain)->create(['local_part' => 'usman', 'email' => 'usman@hunario.com']);

        $this->actingAs($this->admin, 'admin')->post('/admin/email-accounts', $this->mailboxData())->assertSessionHasErrors('local_part');
        $this->post('/admin/email-accounts', $this->mailboxData(['local_part' => 'bad name']))->assertSessionHasErrors('local_part');
        $this->post('/admin/email-accounts', $this->mailboxData(['local_part' => '.dot']))->assertSessionHasErrors('local_part');
    }

    public function test_mailbox_cannot_be_created_on_a_disabled_domain(): void
    {
        $off = Domain::factory()->inactive()->create();

        $this->actingAs($this->admin, 'admin')->post('/admin/email-accounts', $this->mailboxData(['domain_id' => $off->id]))
            ->assertSessionHasErrors('domain_id');
    }

    public function test_create_page_needs_a_domain_first(): void
    {
        $this->domain->delete();

        $this->actingAs($this->admin, 'admin')->get('/admin/email-accounts/create')
            ->assertRedirect(route('admin.domains.create'));
    }

    public function test_create_from_user_page_prefills_and_returns_there(): void
    {
        $this->actingAs($this->admin, 'admin')->get('/admin/email-accounts/create?user='.$this->user->id)
            ->assertOk()
            ->assertSee('value="usman"', false);

        $this->post('/admin/email-accounts', $this->mailboxData(['from_user' => '1']))
            ->assertRedirect(route('admin.users.show', $this->user));
    }

    public function test_admin_can_reset_disable_enable_and_delete_a_mailbox(): void
    {
        $account = EmailAccount::factory()->for($this->user)->for($this->domain)->create();
        $oldHash = $account->password_hash;

        $this->actingAs($this->admin, 'admin')->post(route('admin.email-accounts.reset-password', $account))->assertRedirect();
        $account->refresh();
        $this->assertNotSame($oldHash, $account->password_hash);
        $this->assertTrue($account->checkPassword(session('generated_password')['password']));

        $this->patch(route('admin.email-accounts.toggle', $account))->assertRedirect();
        $this->assertFalse($account->fresh()->is_active);
        $this->patch(route('admin.email-accounts.toggle', $account), ['from' => 'user'])
            ->assertRedirect(route('admin.users.show', $this->user));
        $this->assertTrue($account->fresh()->is_active);

        $this->delete(route('admin.email-accounts.destroy', $account))->assertRedirect(route('admin.email-accounts.index'));
        $this->assertModelMissing($account);
    }

    public function test_admin_can_change_quota_and_access(): void
    {
        $account = EmailAccount::factory()->for($this->user)->for($this->domain)->create(['quota_mb' => 512]);

        $this->actingAs($this->admin, 'admin')->put(route('admin.email-accounts.update', $account), [
            'quota_mb' => '2048',
            'is_active' => '1',
            'imap_enabled' => '1',
            'smtp_enabled' => '0',
        ])->assertRedirect(route('admin.email-accounts.index'));

        $account->refresh();
        $this->assertSame(2048, $account->quota_mb);
        $this->assertFalse($account->smtp_enabled);

        $this->put(route('admin.email-accounts.update', $account), ['quota_mb' => '2049', 'is_active' => '1'])
            ->assertSessionHasErrors('quota_mb');
    }

    public function test_list_can_be_searched_and_filtered(): void
    {
        $other = Domain::factory()->create(['name' => 'knsoftic.com']);
        EmailAccount::factory()->for($this->user)->for($this->domain)->create(['local_part' => 'sales', 'email' => 'sales@hunario.com']);
        EmailAccount::factory()->for($this->user)->for($other)->create(['local_part' => 'info', 'email' => 'info@knsoftic.com', 'is_active' => false]);

        $this->actingAs($this->admin, 'admin')->get('/admin/email-accounts?search=sales')
            ->assertSee('sales@hunario.com')->assertDontSee('info@knsoftic.com');
        $this->get('/admin/email-accounts?domain='.$other->id)
            ->assertSee('info@knsoftic.com')->assertDontSee('sales@hunario.com');
        $this->get('/admin/email-accounts?status=disabled')
            ->assertSee('info@knsoftic.com')->assertDontSee('sales@hunario.com');
    }
}
