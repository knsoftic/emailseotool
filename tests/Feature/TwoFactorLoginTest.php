<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function code(string $secret): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    /** Two-factor on, with the given secret; returns the recovery codes. */
    private function enable(User|Admin $account, string $secret): array
    {
        return app(TwoFactor::class)->enable($account, $secret, 0);
    }

    public function test_user_sets_up_two_factor_with_the_app(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('two-factor.show'))->assertOk()->assertSee('Set up two-factor login');

        $this->post(route('two-factor.start'))->assertRedirect(route('two-factor.show'));
        $secret = session('two_factor.setup.web');
        $this->assertIsString($secret);
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->get(route('two-factor.show'))->assertOk()->assertSee('<svg', false)->assertSee(substr($secret, 0, 4));

        $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->post(route('two-factor.confirm'), ['code' => $this->code($secret)])
            ->assertRedirect(route('two-factor.show'))
            ->assertSessionHas('two_factor_codes', fn ($codes) => count($codes) === 8);

        $user->refresh();
        $this->assertTrue($user->hasTwoFactor());
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertNull(session('two_factor.setup.web'));
        // Stored encrypted, recovery codes only as hashes.
        $raw = \DB::table('users')->where('id', $user->id)->first();
        $this->assertStringNotContainsString($secret, $raw->two_factor_secret);
        $this->assertStringNotContainsString(session('two_factor_codes')[0], $raw->two_factor_recovery_codes);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'action' => 'security.two_factor_on']);
    }

    public function test_login_asks_for_the_code_and_logs_in_only_with_a_right_one(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        $secret = app(TwoFactor::class)->newSecret();
        $this->enable($user, $secret);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass-123'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest('web');
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('authenticator app');

        $this->post(route('two-factor.challenge'), ['code' => '111111'])->assertSessionHasErrors('code');
        $this->assertGuest('web');

        $code = $this->code($secret);
        $this->post(route('two-factor.challenge'), ['code' => substr($code, 0, 3).' '.substr($code, 3)])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->fresh()->last_login_at);

        // The same code cannot be used again.
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass-123']);
        $this->post(route('two-factor.challenge'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest('web');
    }

    public function test_wrong_password_never_reaches_the_code_page(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        $this->enable($user, app(TwoFactor::class)->newSecret());

        $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_recovery_code_works_once(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        $codes = $this->enable($user, app(TwoFactor::class)->newSecret());

        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass-123']);
        $this->post(route('two-factor.challenge'), ['code' => strtoupper($codes[0])])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('warning');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame(7, $user->fresh()->recoveryCodesLeft());

        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass-123']);
        $this->post(route('two-factor.challenge'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest('web');
    }

    public function test_too_many_wrong_codes_or_waiting_too_long_ends_the_login(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        $secret = app(TwoFactor::class)->newSecret();
        $this->enable($user, $secret);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass-123']);
        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('two-factor.challenge'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.challenge'), ['code' => '000000'])->assertRedirect(route('login'));
        $this->post(route('two-factor.challenge'), ['code' => $this->code($secret)])->assertRedirect(route('login'));
        $this->assertGuest('web');

        // The code page runs out after a few minutes.
        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass-123']);
        Carbon::setTestNow(now()->addMinutes(6));
        $this->post(route('two-factor.challenge'), ['code' => $this->code($secret)])->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_suspended_user_cannot_finish_the_code_step(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        $secret = app(TwoFactor::class)->newSecret();
        $this->enable($user, $secret);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass-123']);
        $user->update(['is_active' => false]);
        $this->post(route('two-factor.challenge'), ['code' => $this->code($secret)])->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_turning_off_and_new_codes_need_the_password(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        $old = $this->enable($user, app(TwoFactor::class)->newSecret());
        $this->actingAs($user);

        $this->get(route('two-factor.show'))->assertOk()->assertSee('Recovery codes left: 8 of 8');

        $this->post(route('two-factor.recovery-codes'), ['password' => 'wrong'])->assertSessionHasErrorsIn('recovery', 'password');
        $this->post(route('two-factor.recovery-codes'), ['password' => 'secret-pass-123'])
            ->assertSessionHas('two_factor_codes', fn ($codes) => count($codes) === 8 && $codes[0] !== $old[0]);

        $this->delete(route('two-factor.disable'), ['password' => 'wrong'])->assertSessionHasErrorsIn('disable', 'password');
        $this->assertTrue($user->fresh()->hasTwoFactor());

        $this->delete(route('two-factor.disable'), ['password' => 'secret-pass-123'])->assertSessionHas('success');
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_admin_using_login_as_user_cannot_change_the_users_two_factor(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($admin, 'admin')->post(route('admin.users.login-as', $user));
        // actingAs(..., 'admin') makes "admin" the default guard for the test; a real request starts with "web".
        $this->app['auth']->shouldUse('web');

        $this->get(route('two-factor.show'))->assertOk()->assertSee('Only '.$user->name.' can turn two-factor login on or off');
        $this->post(route('two-factor.start'))->assertSessionHas('error');
        $this->assertNull(session('two_factor.setup.web'));
    }

    public function test_admin_login_with_two_factor(): void
    {
        $admin = Admin::factory()->create(['password' => 'admin-pass-123']);
        $secret = app(TwoFactor::class)->newSecret();

        // Set up from the admin panel.
        $this->actingAs($admin, 'admin');
        $this->post(route('admin.two-factor.start'));
        $secret = session('two_factor.setup.admin');
        $this->post(route('admin.two-factor.confirm'), ['code' => $this->code($secret)])->assertSessionHas('two_factor_codes');
        $this->assertTrue($admin->fresh()->hasTwoFactor());
        $codes = session('two_factor_codes');
        $this->post(route('admin.logout'));

        $this->post(route('admin.login'), ['email' => $admin->email, 'password' => 'admin-pass-123'])
            ->assertRedirect(route('admin.two-factor.challenge'));
        $this->assertGuest('admin');
        // A pending admin login does not open the user code page.
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));

        $this->post(route('admin.two-factor.challenge'), ['code' => $codes[3]])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_admin_turns_off_a_users_two_factor_and_the_command_does_too(): void
    {
        $user = User::factory()->create();
        $this->enable($user, app(TwoFactor::class)->newSecret());

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get(route('admin.users.show', $user))->assertOk()->assertSee('Two-factor login');
        $this->delete(route('admin.users.two-factor.disable', $user))->assertSessionHas('success');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $admin = Admin::factory()->create(['email' => 'boss@example.com']);
        $this->enable($admin, app(TwoFactor::class)->newSecret());
        $this->artisan('two-factor:off', ['email' => 'BOSS@example.com'])->assertFailed();
        $this->artisan('two-factor:off', ['email' => 'BOSS@example.com', '--admin' => true])->assertSuccessful();
        $this->assertFalse($admin->fresh()->hasTwoFactor());
    }
}
