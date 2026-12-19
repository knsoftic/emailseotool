<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 3: user panel dashboard, own mailboxes, storage and profile.
 */
class UserAccountAreaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Domain $domain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Usman', 'storage_limit_mb' => 2048, 'daily_send_limit' => 5]);
        $this->domain = Domain::factory()->create(['name' => 'hunario.com', 'mail_host' => 'mail.hunario.com']);
    }

    private function mailbox(array $attributes = [], ?User $owner = null): EmailAccount
    {
        return EmailAccount::factory()->for($owner ?? $this->user)->for($this->domain)->create($attributes);
    }

    private function log(EmailAccount $account, string $direction, string $status, $at = null): void
    {
        EmailLog::create(['email_account_id' => $account->id, 'direction' => $direction, 'status' => $status])
            ->forceFill(['created_at' => $at ?? now()])->save();
    }

    public function test_dashboard_shows_only_own_mailboxes_and_real_counts(): void
    {
        $mine = $this->mailbox(['local_part' => 'usman', 'email' => 'usman@hunario.com', 'quota_mb' => 1024]);
        $this->mailbox(['local_part' => 'ali', 'email' => 'ali@hunario.com'], User::factory()->create());

        $this->log($mine, 'out', 'sent');
        $this->log($mine, 'out', 'sent', now()->subDays(2));
        $this->log($mine, 'out', 'failed');
        $this->log($mine, 'in', 'received');

        $this->actingAs($this->user)->get('/')
            ->assertOk()
            ->assertSee('usman@hunario.com')
            ->assertDontSee('ali@hunario.com')
            ->assertViewHas('sentTotal', 2)
            ->assertViewHas('sentToday', 1)
            ->assertViewHas('receivedTotal', 1)
            ->assertViewHas('allocatedMb', 1024);
    }

    public function test_dashboard_without_mailboxes_says_so(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk()->assertSee('has not created an email account for you yet');
    }

    public function test_dashboard_warns_about_expiry_full_mailbox_and_sending_limit(): void
    {
        $this->user->update(['expires_at' => now()->addDays(5)]);
        $full = $this->mailbox(['email' => 'full@hunario.com', 'quota_mb' => 100, 'used_bytes' => 95 * 1048576]);
        foreach (range(1, 5) as $i) {
            $this->log($full, 'out', 'sent');
        }

        $this->actingAs($this->user)->get('/')
            ->assertSee('Your account expires on')
            ->assertSee('is 95% full', false)
            ->assertSee("reached today's sending limit", false);
    }

    public function test_user_sees_connection_settings_for_own_mailbox(): void
    {
        $account = $this->mailbox(['email' => 'usman@hunario.com', 'smtp_enabled' => false]);

        $this->actingAs($this->user)->get(route('email-accounts.show', $account->id))
            ->assertOk()
            ->assertSee('mail.hunario.com')
            ->assertSee('993')
            ->assertSee('587')
            ->assertSee('Turned off');
    }

    public function test_user_cannot_open_or_change_another_users_mailbox(): void
    {
        $other = $this->mailbox(['email' => 'ali@hunario.com'], User::factory()->create());
        $oldHash = $other->password_hash;

        $this->actingAs($this->user)->get(route('email-accounts.show', $other->id))->assertNotFound();
        $this->put(route('email-accounts.password', $other->id), [
            'current_password' => 'password',
            'password' => 'taken-over-123',
            'password_confirmation' => 'taken-over-123',
        ])->assertNotFound();

        $this->assertSame($oldHash, $other->fresh()->password_hash);
        $this->get('/email-accounts')->assertDontSee('ali@hunario.com');
    }

    public function test_mailbox_password_change_needs_the_login_password(): void
    {
        $account = $this->mailbox();

        $this->actingAs($this->user)->put(route('email-accounts.password', $account->id), [
            'current_password' => 'wrong',
            'password' => 'new-mailbox-pass',
            'password_confirmation' => 'new-mailbox-pass',
        ])->assertSessionHasErrors('current_password');
        $this->assertFalse($account->fresh()->checkPassword('new-mailbox-pass'));

        $this->put(route('email-accounts.password', $account->id), [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->put(route('email-accounts.password', $account->id), [
            'current_password' => 'password',
            'password' => 'new-mailbox-pass',
            'password_confirmation' => 'new-mailbox-pass',
        ])->assertRedirect(route('email-accounts.show', $account->id));

        $account->refresh();
        $this->assertTrue($account->checkPassword('new-mailbox-pass'));
        $this->assertStringStartsWith('{SHA512-CRYPT}', $account->password_hash);
    }

    public function test_storage_page_shows_limits_and_quotas(): void
    {
        $this->mailbox(['email' => 'a@hunario.com', 'quota_mb' => 1024, 'used_bytes' => 10 * 1048576]);
        $this->mailbox(['email' => 'b@hunario.com', 'quota_mb' => 512]);

        $this->actingAs($this->user)->get('/storage')
            ->assertOk()
            ->assertViewHas('allocatedMb', 1536)
            ->assertViewHas('freeMb', 512)
            ->assertViewHas('allocatedPercent', 75)
            ->assertSee('a@hunario.com')
            ->assertSee('1.5 GB / 2 GB');
    }

    public function test_user_can_update_name_and_phone(): void
    {
        $this->actingAs($this->user)->put('/profile', [
            'name' => 'Usman Ali',
            'email' => $this->user->email,
            'phone' => '+92 300 7654321',
            'username' => 'hacker',
        ])->assertRedirect(route('profile.edit'));

        $this->user->refresh();
        $this->assertSame('Usman Ali', $this->user->name);
        $this->assertSame('+92 300 7654321', $this->user->phone);
        $this->assertNotSame('hacker', $this->user->username);
    }

    public function test_changing_login_email_needs_the_current_password(): void
    {
        $this->actingAs($this->user)->put('/profile', ['name' => 'Usman', 'email' => 'new@example.com'])
            ->assertSessionHasErrors('current_password');
        $this->put('/profile', ['name' => 'Usman', 'email' => 'new@example.com', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->assertNotSame('new@example.com', $this->user->fresh()->email);

        $this->put('/profile', ['name' => 'Usman', 'email' => 'New@Example.com', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('new@example.com', $this->user->fresh()->email);
    }

    public function test_login_email_must_stay_unique(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($this->user)->put('/profile', ['name' => 'Usman', 'email' => 'taken@example.com', 'current_password' => 'password'])
            ->assertSessionHasErrors('email');
    }

    public function test_preferences_are_saved_and_dates_use_the_timezone(): void
    {
        $this->actingAs($this->user)->put('/profile/settings', ['theme' => 'dark', 'timezone' => 'Asia/Karachi'])
            ->assertRedirect(route('profile.edit'));

        $settings = $this->user->fresh()->settings;
        $this->assertSame('dark', $settings->theme);
        $this->assertSame('Asia/Karachi', $settings->timezone);

        // 10:00 UTC = 15:00 in Karachi; the saved theme is applied before paint.
        $this->withSession(['previous_login' => ['at' => '2026-12-17T10:00:00+00:00', 'ip' => '203.0.113.5']])
            ->get('/')->assertSee('17 Dec 2026, 15:00')->assertSee('from 203.0.113.5')->assertSee('var pref = "dark"', false);

        // The expiry date is the date the admin picked, whatever the timezone.
        $this->user->forceFill(['expires_at' => '2030-12-27 23:59:59'])->save();
        $this->get('/profile')->assertSee('27 Dec 2030')->assertDontSee('28 Dec 2030');

        $this->put('/profile/settings', ['theme' => 'neon', 'timezone' => 'Mars/Base'])
            ->assertSessionHasErrors(['theme', 'timezone']);
    }

    public function test_panel_shows_the_login_before_this_one(): void
    {
        $this->user->forceFill(['last_login_at' => '2026-12-16 08:30:00', 'last_login_ip' => '198.51.100.7'])->save();

        $this->post('/login', ['email' => $this->user->email, 'password' => 'password'])->assertRedirect('/');

        // Saved as 08:30 UTC, shown in Pakistan time.
        $this->get('/')->assertSee('16 Dec 2026, 13:30')->assertSee('from 198.51.100.7');
        $this->assertTrue($this->user->fresh()->last_login_at->isToday());

        // A brand-new account says so.
        $new = User::factory()->create();
        $this->post('/logout');
        $this->post('/login', ['email' => $new->email, 'password' => 'password']);
        $this->get('/')->assertSee('This is your first login');
    }

    public function test_theme_button_saves_to_the_account(): void
    {
        $this->actingAs($this->user)->patchJson('/profile/theme', ['theme' => 'light'])
            ->assertOk()->assertJson(['theme' => 'light']);

        $this->assertSame('light', $this->user->fresh()->settings->theme);
        $this->patchJson('/profile/theme', ['theme' => 'pink'])->assertUnprocessable();
    }

    public function test_deleting_a_user_removes_their_settings(): void
    {
        $this->user->settings()->updateOrCreate([], ['theme' => 'dark']);

        $this->user->delete();

        $this->assertDatabaseCount('user_settings', 0);
    }
}
