<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LoginAsUserTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::factory()->create();
    }

    private function loginAs(User $user)
    {
        $response = $this->actingAs($this->admin, 'admin')->post(route('admin.users.login-as', $user));

        // actingAs(..., 'admin') makes "admin" the default guard for the whole test;
        // a real next request starts again with the default "web" guard.
        $this->app['auth']->shouldUse('web');

        return $response;
    }

    public function test_admin_opens_the_user_panel_and_stays_logged_in_as_admin(): void
    {
        $lastLogin = Carbon::parse('2026-12-01 08:30:00');
        $user = User::factory()->create([
            'last_login_at' => $lastLogin,
            'last_login_ip' => '203.0.113.7',
            'remember_token' => 'keep-this-token',
        ]);

        $this->loginAs($user)->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertAuthenticatedAs($this->admin, 'admin');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Back to admin')
            ->assertSee($user->email)
            ->assertSee('203.0.113.7');

        // The visit is not the user's own login.
        $user->refresh();
        $this->assertTrue($user->last_login_at->equalTo($lastLogin));
        $this->assertSame('203.0.113.7', $user->last_login_ip);
    }

    public function test_back_to_admin_ends_it_and_keeps_the_users_own_sessions(): void
    {
        $user = User::factory()->create(['remember_token' => 'keep-this-token']);
        $this->loginAs($user);

        $this->post(route('impersonation.leave'))
            ->assertRedirect(route('admin.users.show', $user));

        $this->assertGuest('web');
        $this->assertAuthenticatedAs($this->admin, 'admin');
        $this->assertFalse(session()->has(Impersonation::SESSION_KEY));
        $this->assertSame('keep-this-token', $user->refresh()->remember_token);
    }

    public function test_logout_in_the_user_panel_returns_the_admin_to_the_admin_panel(): void
    {
        $user = User::factory()->create(['remember_token' => 'keep-this-token']);
        $this->loginAs($user);

        $this->post(route('logout'))->assertRedirect(route('admin.users.show', $user));

        $this->assertGuest('web');
        $this->assertAuthenticatedAs($this->admin, 'admin');
        $this->assertSame('keep-this-token', $user->refresh()->remember_token);
    }

    public function test_admin_logout_also_closes_the_user_account(): void
    {
        $user = User::factory()->create();
        $this->loginAs($user);

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        $this->assertGuest('web');
        $this->assertGuest('admin');
    }

    public function test_it_ends_when_the_admin_is_deactivated(): void
    {
        $user = User::factory()->create();
        $this->loginAs($user);

        $this->admin->update(['is_active' => false]);

        $this->get(route('dashboard'))->assertRedirect(route('admin.login'));
        $this->assertGuest('web');
    }

    public function test_suspended_or_expired_users_cannot_be_opened(): void
    {
        $suspended = User::factory()->inactive()->create();
        $expired = User::factory()->create(['expires_at' => now()->subDay()]);

        $this->actingAs($this->admin, 'admin')
            ->from(route('admin.users.show', $suspended))
            ->post(route('admin.users.login-as', $suspended))
            ->assertRedirect(route('admin.users.show', $suspended))
            ->assertSessionHas('error');

        $this->from(route('admin.users.index'))
            ->post(route('admin.users.login-as', $expired))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error');

        $this->assertGuest('web');
    }

    public function test_only_admins_can_use_it(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->post(route('admin.users.login-as', $other))->assertRedirect(route('admin.login'));

        $this->actingAs($user, 'web')
            ->post(route('admin.users.login-as', $other))
            ->assertRedirect(route('admin.login'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_button_shows_only_for_users_who_can_log_in(): void
    {
        $active = User::factory()->create();
        $suspended = User::factory()->inactive()->create();

        $this->actingAs($this->admin, 'admin');

        $this->get(route('admin.users.index'))
            ->assertSee(route('admin.users.login-as', $active))
            ->assertDontSee(route('admin.users.login-as', $suspended));

        $this->get(route('admin.users.show', $active))->assertSee('Login as user');
        $this->get(route('admin.users.show', $suspended))->assertDontSee('Login as user');
    }

    public function test_users_who_log_in_themselves_see_no_admin_bar(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Back to admin');
    }
}
