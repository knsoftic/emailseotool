<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\PageView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ScreenTimeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-22 05:00:00', 'UTC')); // 10:00 in Pakistan
        $this->user = User::factory()->create(['name' => 'Sana']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_page_of_the_panel_gets_a_record_and_the_script(): void
    {
        $response = $this->actingAs($this->user)->get(route('marketing.contacts.index'))->assertOk();

        $view = PageView::sole();
        $this->assertSame($this->user->id, $view->user_id);
        $this->assertSame('marketing.contacts.index', $view->route);
        $this->assertSame('/marketing/contacts', $view->path);
        $this->assertSame('Contacts', $view->label());
        $response->assertSee('data-url="'.route('screen-time.ping', $view).'"', false)
            ->assertSee('js/screen-time.js', false)
            ->assertSee('js/mail-alerts.js', false);

        // Students do not see that it is recorded, and cannot open the admin page.
        $this->get('/profile')->assertSee('New email alerts')->assertDontSee('Your administrator sees');
        $this->get(route('admin.activity.screen-time', $this->user))->assertRedirect(route('admin.login'));
    }

    public function test_reports_add_up_but_never_more_than_the_time_that_passed(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk();
        $view = PageView::sole();

        $this->travel(40)->seconds();
        $this->post(route('screen-time.ping', $view), ['visible' => 30, 'active' => 45])->assertNoContent();
        $view->refresh();
        $this->assertSame(30, $view->visible_seconds);
        $this->assertSame(30, $view->active_seconds, 'active is never more than on screen');

        // A changed script claiming hours gets only what passed (+10 s slack).
        $this->travel(20)->seconds();
        $this->post(route('screen-time.ping', $view), ['visible' => 5000, 'active' => 0])->assertNoContent();
        $this->assertSame(60, $view->fresh()->visible_seconds);
        $this->assertSame(60, $view->fresh()->openSeconds());

        // Bad input, another student's page, a tab left open for days.
        $this->post(route('screen-time.ping', $view), ['visible' => -1, 'active' => 'x'])->assertSessionHasErrors(['visible', 'active']);
        $other = User::factory()->create();
        $this->actingAs($other)->post(route('screen-time.ping', $view), ['visible' => 5, 'active' => 5])->assertNotFound();

        $this->travel(2)->days();
        $this->actingAs($this->user)->post(route('screen-time.ping', $view), ['visible' => 30, 'active' => 30])->assertNoContent();
        $this->assertSame(60, $view->fresh()->visible_seconds);
    }

    public function test_login_as_user_is_not_counted(): void
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->post(route('admin.users.login-as', $this->user))->assertRedirect();
        $this->app['auth']->shouldUse('web');

        $this->get('/')->assertOk()->assertDontSee('id="screen-time"', false);
        $this->assertSame(0, PageView::count());
    }

    public function test_admin_sees_screen_time_by_student_day_and_page(): void
    {
        $make = fn (string $route, string $at, int $visible, int $active) => $this->user->pageViews()->forceCreate([
            'user_id' => $this->user->id, 'route' => $route, 'path' => '/x', 'started_at' => $at,
            'last_seen_at' => Carbon::parse($at)->addSeconds($visible + 60), 'visible_seconds' => $visible, 'active_seconds' => $active,
        ]);
        $make('mail.show', '2026-12-22 04:00:00', 3600, 2400);   // 09:00 PKT today: 1h, 40m active
        $make('mail.show', '2026-12-21 20:00:00', 600, 0);       // 01:00 PKT today (still the 22nd in Pakistan)
        $make('marketing.contacts.index', '2026-12-20 06:00:00', 900, 900);
        $make('dashboard', '2026-11-01 06:00:00', 9999, 9999);   // outside 30 days

        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->get(route('admin.activity.index'))
            ->assertOk()->assertSee('1h 25m')->assertSee('/ 55m');

        $page = $this->get(route('admin.activity.screen-time', $this->user))->assertOk();
        $page->assertSee('Screen time: Sana')
            ->assertSee('Tue, 22 Dec')
            ->assertSee('01:00 – 10:01')       // first and last, Pakistan time
            ->assertSee('Webmail: reading an email')
            ->assertSee('1h 10m')               // 22 Dec on screen
            ->assertSee('Contacts');
        $this->assertSame(['screen' => 5100, 'active' => 3300, 'idle' => 1800, 'pages' => 3], $page->viewData('totals'));

        $today = $this->get(route('admin.activity.screen-time', ['user' => $this->user, 'days' => 1]));
        $this->assertSame(2, $today->viewData('totals')['pages']);
        // 30 days: 1 Nov is too old.
        $this->assertSame(3, $this->get(route('admin.activity.screen-time', ['user' => $this->user, 'days' => 30]))->viewData('totals')['pages']);
    }

    public function test_old_records_are_pruned(): void
    {
        $this->user->pageViews()->forceCreate(['user_id' => $this->user->id, 'path' => '/', 'started_at' => now()->subDays(200), 'last_seen_at' => now()->subDays(200)]);
        $this->user->pageViews()->forceCreate(['user_id' => $this->user->id, 'path' => '/', 'started_at' => now()->subDays(10), 'last_seen_at' => now()->subDays(10)]);

        $this->artisan('model:prune', ['--model' => [PageView::class]])->assertSuccessful();

        $this->assertSame(1, PageView::count());
    }
}
