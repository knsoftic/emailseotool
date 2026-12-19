<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Dns\DnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_platform_shows_zeros_and_empty_states(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin')->get('/admin')
            ->assertOk()
            ->assertViewHas('totalUsers', 0)
            ->assertViewHas('sentTotal', 0)
            ->assertViewHas('bounceRate', null)
            ->assertSee('No emails sent or received')
            ->assertSee('No outgoing mail yet');
    }

    public function test_user_mailbox_and_storage_figures(): void
    {
        User::factory()->count(2)->create();
        User::factory()->inactive()->create();
        User::factory()->expired()->create();
        $domain = Domain::factory()->create(['name' => 'hunario.com']);
        EmailAccount::factory()->for($domain)->create(['quota_mb' => 512, 'used_bytes' => 3 * 1048576]);
        EmailAccount::factory()->for($domain)->create(['quota_mb' => 1024, 'is_active' => false]);

        $this->actingAs(Admin::factory()->create(), 'admin')->get('/admin')
            ->assertOk()
            ->assertViewHas('totalUsers', 6) // 4 + the 2 mailbox owners
            ->assertViewHas('activeUsers', 4)
            ->assertViewHas('suspendedUsers', 1)
            ->assertViewHas('expiredUsers', 1)
            ->assertViewHas('totalAccounts', 2)
            ->assertViewHas('disabledAccounts', 1)
            ->assertViewHas('storageUsedBytes', 3 * 1048576)
            ->assertViewHas('storageAllocatedMb', 1536)
            ->assertSee('hunario.com');
    }

    public function test_mail_statistics_come_from_email_logs(): void
    {
        $account = EmailAccount::factory()->create();
        $log = fn (string $direction, string $status, $at = null) => EmailLog::create([
            'email_account_id' => $account->id, 'direction' => $direction, 'status' => $status, 'to_email' => 'ali@gmail.com',
        ])->forceFill(['created_at' => $at ?? now()])->save();

        $log('out', 'sent');
        $log('out', 'sent');
        $log('out', 'sent', now()->subDays(3));
        $log('out', 'bounced', now()->subDays(2));
        $log('out', 'failed');
        $log('in', 'received');
        $log('in', 'received', now()->subDays(20)); // outside the 14-day chart

        $response = $this->actingAs(Admin::factory()->create(), 'admin')->get('/admin')->assertOk();

        $response->assertViewHas('sentTotal', 4)
            ->assertViewHas('sentToday', 2)
            ->assertViewHas('receivedTotal', 2)
            ->assertViewHas('receivedToday', 1)
            ->assertViewHas('failedTotal', 1)
            ->assertViewHas('bounceRate', 25.0)
            ->assertDontSee('No emails sent or received')
            ->assertSee('Show as table');

        $traffic = $response->viewData('traffic');
        $this->assertCount(14, $traffic);
        $this->assertSame(['out' => 3, 'in' => 1], array_intersect_key(end($traffic), ['out' => 0, 'in' => 0]));
        $this->assertSame(5, array_sum(array_column($traffic, 'out')));
    }

    public function test_pending_work_is_listed_until_it_is_done(): void
    {
        config(['mailserver.ip' => '187.77.138.214', 'mailserver.hostname' => 'mail.hunario.com']);
        $this->mock(DnsResolver::class)->shouldReceive('ptr')->once()->with('187.77.138.214')->andReturn('srv1910435.hstgr.cloud');

        $response = $this->actingAs(Admin::factory()->create(), 'admin')->get('/admin')
            ->assertOk()
            ->assertSee('Pending work')
            ->assertSee('Reverse DNS (PTR) for the mail server')
            ->assertSee('set 187.77.138.214 to mail.hunario.com')
            ->assertSee('Scheduler (cron) for campaign sending')
            ->assertDontSee('Campaigns: send a template to chosen contacts'); // built

        // Plans (Phase 7) and two-factor login (Phase 8) are built, and the
        // Phase 9 test round is written up in docs/test-report.md.
        $titles = array_column($response->viewData('pendingWork'), 'title');
        $this->assertNotContains('Subscription plans', $titles);
        $this->assertNotContains('Two-factor login', $titles);
        $this->assertNotContains('Full test round with a written report', $titles);
        $this->assertSame(3, count($titles));
    }

    public function test_finished_items_leave_the_list_by_themselves(): void
    {
        config(['mailserver.ip' => '187.77.138.214', 'mailserver.hostname' => 'mail.hunario.com']);
        $this->mock(DnsResolver::class)->shouldReceive('ptr')->once()->andReturn('mail.hunario.com');
        $this->artisan('campaigns:send')->assertSuccessful(); // the scheduler ran

        $admin = Admin::factory()->create();
        $response = $this->actingAs($admin, 'admin')->get('/admin')
            ->assertOk()
            ->assertDontSee('Reverse DNS (PTR) for the mail server')
            ->assertDontSee('Scheduler (cron) for campaign sending');
        $this->assertSame(1, count($response->viewData('pendingWork'))); // only the optional opens and clicks

        // The DNS answer is kept for a while: the second visit does not look it up again.
        $this->actingAs($admin, 'admin')->get('/admin')->assertOk();
    }

    public function test_pending_ptr_without_server_settings_skips_the_lookup(): void
    {
        config(['mailserver.ip' => null, 'mailserver.hostname' => null]);
        $this->mock(DnsResolver::class)->shouldNotReceive('ptr');

        $this->actingAs(Admin::factory()->create(), 'admin')->get('/admin')
            ->assertOk()
            ->assertSee('Set MAIL_SERVER_IP and MAIL_SERVER_HOSTNAME in .env first.');
    }
}
