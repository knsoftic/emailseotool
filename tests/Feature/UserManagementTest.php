<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\EmailAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase 2: full user management in the admin panel.
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function userData(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Usman Ali',
            'username' => 'usman',
            'email' => 'usman@example.com',
            'phone' => '',
            'password' => '',
            'password_confirmation' => '',
            'is_active' => '1',
            'storage_limit_mb' => '2048',
            'daily_send_limit' => '100',
            'expires_at' => '',
        ];
    }

    public function test_blank_password_generates_one_that_is_shown_once_and_works(): void
    {
        $response = $this->actingAs($this->admin, 'admin')->post('/admin/users', $this->userData());

        $user = User::where('username', 'usman')->firstOrFail();
        $response->assertRedirect(route('admin.users.show', $user));

        $generated = session('generated_password');
        $this->assertSame('usman@example.com', $generated['for']);
        $this->assertTrue(Hash::check($generated['password'], $user->password));

        // Shown on the next page, then gone.
        $this->get(route('admin.users.show', $user))->assertSee($generated['password']);
        $this->get(route('admin.users.show', $user))->assertDontSee($generated['password']);
    }

    public function test_username_must_be_unique_and_valid(): void
    {
        User::factory()->create(['username' => 'usman']);

        $this->actingAs($this->admin, 'admin')->post('/admin/users', $this->userData())
            ->assertSessionHasErrors('username');

        $this->post('/admin/users', $this->userData(['username' => 'bad name!', 'email' => 'x@example.com']))
            ->assertSessionHasErrors('username');

        $this->post('/admin/users', $this->userData(['username' => 'ok', 'email' => 'y@example.com', 'phone' => 'call me']))
            ->assertSessionHasErrors(['username', 'phone']);
    }

    public function test_expiry_date_is_saved_as_end_of_day(): void
    {
        $this->actingAs($this->admin, 'admin')->post('/admin/users', $this->userData(['expires_at' => '2030-05-10']));

        $user = User::where('username', 'usman')->firstOrFail();
        $this->assertSame('2030-05-10 23:59:59', $user->expires_at->format('Y-m-d H:i:s'));
    }

    public function test_details_page_shows_profile_limits_and_mailboxes(): void
    {
        $user = User::factory()->create(['name' => 'Usman Ali', 'phone' => '+92 300 1234567', 'storage_limit_mb' => 2048]);
        EmailAccount::factory()->for($user)->create(['local_part' => 'usman', 'quota_mb' => 512]);

        $this->actingAs($this->admin, 'admin')->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('Usman Ali')
            ->assertSee('+92 300 1234567')
            ->assertSee('usman@')
            ->assertSee('512 MB / 2 GB')
            ->assertViewHas('allocatedMb', 512);
    }

    public function test_admin_can_suspend_and_activate_a_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin, 'admin')->patch(route('admin.users.status', $user))->assertRedirect();
        $this->assertFalse($user->fresh()->is_active);

        $this->patch(route('admin.users.status', $user))->assertRedirect();
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_reset_password_gives_a_new_working_login_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin, 'admin')->post(route('admin.users.reset-password', $user))->assertRedirect();

        $password = session('generated_password')['password'];
        $this->assertFalse(Hash::check('password', $user->fresh()->password));

        $this->post('/admin/logout');
        $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect(route('dashboard'));
    }

    public function test_storage_limit_cannot_go_below_quota_already_given(): void
    {
        $user = User::factory()->create(['storage_limit_mb' => 2048]);
        EmailAccount::factory()->for($user)->create(['quota_mb' => 1500]);

        $this->actingAs($this->admin, 'admin')->put(route('admin.users.update', $user), $this->userData([
            'username' => $user->username,
            'email' => $user->email,
            'storage_limit_mb' => '1000',
        ]))->assertSessionHasErrors('storage_limit_mb');

        $this->assertSame(2048, $user->fresh()->storage_limit_mb);
    }

    public function test_deleting_a_user_deletes_their_mailboxes(): void
    {
        $user = User::factory()->create();
        $account = EmailAccount::factory()->for($user)->create();

        $this->actingAs($this->admin, 'admin')->delete(route('admin.users.destroy', $user))->assertRedirect(route('admin.users.index'));

        $this->assertModelMissing($user);
        $this->assertModelMissing($account);
    }

    public function test_status_filter_finds_expired_users(): void
    {
        User::factory()->expired()->create(['name' => 'Expired Person']);
        User::factory()->create(['name' => 'Current Person']);

        $this->actingAs($this->admin, 'admin')->get('/admin/users?status=expired')
            ->assertSee('Expired Person')->assertDontSee('Current Person');

        $this->get('/admin/users?status=active')
            ->assertSee('Current Person')->assertDontSee('Expired Person');
    }

    public function test_expired_user_cannot_log_in(): void
    {
        $user = User::factory()->expired()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_logged_in_user_is_logged_out_when_the_account_expires(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertOk();

        $user->update(['expires_at' => now()->subMinute()]);

        $this->get('/')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_user_login_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertSame('127.0.0.1', $user->fresh()->last_login_ip);
    }
}
