<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_admin_login(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/users')->assertRedirect(route('admin.login'));
        $this->get('/admin/login')->assertOk()->assertSee('Admin Panel');
    }

    public function test_admin_can_log_in_and_login_is_recorded(): void
    {
        $admin = Admin::factory()->create();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertGuest('web');
        $this->assertNotNull($admin->fresh()->last_login_at);
    }

    public function test_inactive_admin_cannot_log_in(): void
    {
        $admin = Admin::factory()->inactive()->create();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest('admin');
    }

    public function test_a_user_account_cannot_log_in_to_or_open_the_admin_panel(): void
    {
        $user = User::factory()->create();

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('admin');

        $this->actingAs($user, 'web')->get('/admin')->assertRedirect(route('admin.login'));
        $this->actingAs($user, 'web')->get('/admin/users')->assertRedirect(route('admin.login'));
    }

    public function test_deactivated_admin_is_logged_out_on_next_request(): void
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->get('/admin')->assertOk();

        $admin->update(['is_active' => false]);

        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_dashboard_shows_real_user_counts(): void
    {
        $admin = Admin::factory()->create();
        User::factory()->count(3)->create();
        User::factory()->inactive()->create(['name' => 'Suspended Person']);

        $this->actingAs($admin, 'admin')->get('/admin')
            ->assertOk()
            ->assertViewHas('totalUsers', 4)
            ->assertViewHas('activeUsers', 3)
            ->assertViewHas('suspendedUsers', 1)
            ->assertSee('Suspended Person');
    }

    public function test_admin_can_search_and_filter_users(): void
    {
        $admin = Admin::factory()->create();
        User::factory()->create(['name' => 'Zara Khan']);
        User::factory()->create(['name' => 'Ali Raza']);
        User::factory()->inactive()->create(['name' => 'Usman Tariq']);

        $this->actingAs($admin, 'admin')->get('/admin/users?search=Zara')
            ->assertOk()->assertSee('Zara Khan')->assertDontSee('Ali Raza');

        $this->actingAs($admin, 'admin')->get('/admin/users?status=suspended')
            ->assertOk()->assertSee('Usman Tariq')->assertDontSee('Zara Khan');
    }

    public function test_admin_can_create_a_user_who_can_then_log_in(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')->post('/admin/users', [
            'name' => 'Usman',
            'email' => 'usman@example.com',
            'password' => 'secret-pass-123',
            'password_confirmation' => 'secret-pass-123',
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'usman@example.com')->firstOrFail();
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('secret-pass-123', $user->password));
    }

    public function test_admin_can_update_a_user_without_changing_the_password(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();
        $oldHash = $user->password;

        $this->actingAs($admin, 'admin')->put("/admin/users/{$user->id}", [
            'name' => 'Renamed',
            'email' => $user->email,
            'password' => '',
            'password_confirmation' => '',
            'is_active' => '0',
        ])->assertRedirect(route('admin.users.index'));

        $user->refresh();
        $this->assertSame('Renamed', $user->name);
        $this->assertFalse($user->is_active);
        $this->assertSame($oldHash, $user->password);
    }

    public function test_update_works_when_the_password_field_is_missing(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($admin, 'admin')->put("/admin/users/{$user->id}", [
            'name' => 'No Password Field',
            'email' => $user->email,
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertSame('No Password Field', $user->fresh()->name);
    }

    public function test_admin_can_delete_a_user(): void
    {
        $admin = Admin::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($admin, 'admin')->delete("/admin/users/{$user->id}")
            ->assertRedirect(route('admin.users.index'));

        $this->assertModelMissing($user);
    }

    public function test_admin_can_change_own_password(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')->put('/admin/password', [
            'current_password' => 'password',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertTrue(Hash::check('brand-new-pass', $admin->fresh()->password));
    }

    public function test_admin_logout(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')->post('/admin/logout')->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
    }
}
