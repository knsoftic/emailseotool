<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DisplayTimezoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_times_are_saved_in_utc_but_shown_in_pakistan_time_by_default(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('Asia/Karachi', Format::displayTimezone());

        $user = User::factory()->create();
        $this->assertSame('Asia/Karachi', $user->settings->timezoneName());

        // 03:04 UTC is 08:04 in Pakistan.
        $saved = Carbon::parse('2026-12-19 03:04:00', 'UTC');
        $this->assertSame('19 Dec 2026, 08:04', $user->localTime($saved)->format('d M Y, H:i'));
        $this->assertSame('08:04', Format::local($saved)->format('H:i'));
        $this->assertSame('03:04', $saved->format('H:i'), 'the saved date itself is not changed');
        $this->assertNull(Format::local(null));
    }

    public function test_a_users_own_timezone_still_wins(): void
    {
        $user = User::factory()->create();
        $user->settings()->updateOrCreate([], ['timezone' => 'Europe/London']);
        $user->unsetRelation('settings');

        $saved = Carbon::parse('2026-12-19 03:04:00', 'UTC');
        $this->assertSame('03:04', Format::local($saved, $user)->format('H:i'));
        $this->assertSame('08:04', Format::local($saved, Admin::factory()->make())->format('H:i'));
    }

    public function test_the_display_timezone_can_be_changed_in_the_env(): void
    {
        config(['app.display_timezone' => 'Asia/Dubai']);

        $this->assertSame('07:04', Format::local(Carbon::parse('2026-12-19 03:04:00', 'UTC'))->format('H:i'));
        $this->assertSame('Asia/Dubai', User::factory()->create()->settings->timezoneName());
    }

    public function test_admin_pages_show_pakistan_time(): void
    {
        $user = User::factory()->create(['created_at' => '2026-12-18 22:30:00']);

        // 22:30 UTC on the 18th is 03:30 on the 19th in Pakistan.
        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('19 Dec 2026, 03:30')
            ->assertDontSee('18 Dec 2026, 22:30');
    }

    public function test_the_user_panel_shows_pakistan_time_until_the_user_picks_another(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['previous_login' => ['at' => '2026-12-19T03:04:00+00:00', 'ip' => '203.0.113.5']])
            ->get('/')
            ->assertSee('19 Dec 2026, 08:04');

        $this->get('/profile')->assertSee('<option value="Asia/Karachi" selected', false);
    }
}
