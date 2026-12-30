<?php

namespace Tests\Feature\Mail;

use App\Models\Admin;
use App\Models\Domain;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Admin > Email Queue: what deploy/mail-queue-agent.py reports, and the speed
 * the admin chooses for it.
 */
class MailQueueTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/mail-queue-'.bin2hex(random_bytes(4)));
        config(['mailserver.queue.path' => $this->dir]);
        Domain::factory()->create(['name' => 'hunario.com']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function admin(): static
    {
        return $this->actingAs(Admin::factory()->create(), 'admin');
    }

    /** @param array<string, mixed> $changes dotted keys */
    private function report(array $changes = []): void
    {
        $message = fn (string $id, string $from, string $to, string $reason = '') => [
            'id' => $id, 'name' => 'deferred', 'at' => now()->subHours(3)->timestamp, 'size' => 2000,
            'from' => $from, 'to' => [$to], 'recipients' => 1, 'reason' => $reason,
        ];
        $status = [
            'at' => now()->timestamp,
            'line' => ['port' => 'open', 'checked_at' => now()->timestamp, 'paused' => false, 'paused_by' => null, 'paused_since' => null,
                'next_test' => null, 'last_sent' => ['at' => now()->timestamp, 'host' => 'aspmx.l.google.com'], 'last_closed' => null],
            'speed' => ['per_minute' => 2, 'delay' => 30],
            'sent' => ['ten_minutes' => 20, 'hour' => 118, 'today' => 400],
            'queue' => ['total' => 4, 'change_hour' => -12, 'by_domain' => ['hunario.com' => 3, 'other-shop.test' => 1], 'messages' => [
                $message('4aaaaaaaaaaaaa', 'usman@hunario.com', 'first@example.com'),
                $message('4bbbbbbbbbbbbb', 'usman@hunario.com', 'second@example.com', 'connect to mx.example.com[192.0.2.1]:25: Connection timed out'),
                $message('4cccccccccccc1', 'ali@hunario.com', 'third@example.com', 'deferred transport'),
                $message('4dddddddddddd1', 'shop@other-shop.test', 'secret-buyer@example.com'),
            ]],
        ];
        foreach ($changes as $key => $value) {
            data_set($status, $key, $value);
        }

        File::ensureDirectoryExists($this->dir);
        File::put($this->dir.'/status.json', json_encode($status));

        // A test keeps the controller between requests, and the controller the last report.
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }
    }

    public function test_only_admins_see_the_queue(): void
    {
        $this->get('/admin/mail-queue')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->get('/admin/mail-queue')->assertRedirect('/admin/login');
        $this->put('/admin/mail-queue', ['per_minute' => 3])->assertRedirect('/admin/login');
        $this->assertFileDoesNotExist($this->dir.'/wanted.json');
    }

    public function test_before_the_server_part_is_installed_the_page_says_so(): void
    {
        $this->admin()->get('/admin/mail-queue')->assertOk()->assertSee('mail-queue-install.sh')->assertDontSee('Waiting to go out');
    }

    public function test_waiting_emails_speed_and_open_port_are_shown(): void
    {
        $this->report();
        EmailLog::create(['direction' => 'out', 'queue_id' => '4aaaaaaaaaaaaa', 'from_email' => 'usman@hunario.com',
            'to_email' => 'first@example.com', 'subject' => 'Offer for your site', 'status' => 'queued']);

        $this->admin()->get('/admin/mail-queue')->assertOk()
            ->assertSeeInOrder(['Port 25 (outgoing)', 'Open', 'aspmx.l.google.com', '2/min', '118'])
            ->assertSee('12 fewer than an hour ago')
            ->assertSee('first@example.com')->assertSee('Offer for your site')
            ->assertSee('Tried: port 25 gave no answer.')
            ->assertSee('Waiting for its turn.')
            // Another website's emails are counted, not shown.
            ->assertSee('1 more email from other websites')
            ->assertDontSee('secret-buyer@example.com')->assertDontSee('other-shop.test');
    }

    public function test_a_closed_port_and_the_pause_are_shown(): void
    {
        $this->report(['line.port' => 'closed', 'line.paused' => true, 'line.paused_by' => 'agent',
            'line.paused_since' => now()->timestamp, 'line.next_test' => now()->addMinutes(15)->timestamp]);

        $this->admin()->get('/admin/mail-queue')->assertOk()
            ->assertSeeInOrder(['Port 25 (outgoing)', 'Closed', 'Sending is paused'])
            ->assertDontSee('Empty in about');
        $this->admin()->get('/admin')->assertOk()->assertSee('port 25 is closed');
    }

    public function test_the_bar_counts_down_to_the_next_email(): void
    {
        $this->travelTo(now()->startOfSecond());
        $at = now()->timestamp;
        $hours = array_map(fn (int $back) => ['at' => $at - 3600 * $back, 'sent' => $back === 2 ? 73 : 0, 'closed' => $back === 5 ? 1100 : 0], range(23, 0));
        $this->report(['pace' => 40, 'hours' => $hours, 'next' => array_map(fn (int $n) => ['at' => $at + 30 + 40 * $n, 'again' => false], range(0, 3)), 'latest' => [
            ['at' => $at - 10, 'kind' => 'sent', 'host' => 'mx.zoho.com'],
            ['at' => $at - 50, 'kind' => 'closed', 'host' => 'aspmx.l.google.com'],
        ]]);

        $this->admin()->get('/admin/mail-queue')->assertOk()
            ->assertSee('data-queue-run="send"', false)
            ->assertSeeInOrder(['Sending: next email', 'in 30 s', 'width: 25%', '2nd', 'in 1 min 10 s', '4th', 'in 2 min 30 s'], false)
            ->assertDontSee('5th') // four are waiting
            ->assertSee('Today: 400 sent, 4 waiting')
            ->assertSee('Empty in about 3m')
            ->assertSeeInOrder(['Last tries', 'Sent', 'mx.zoho.com', 'No answer', 'aspmx.l.google.com'])
            ->assertSee('73 sent, 0 tries without an answer')->assertSee('0 sent, 1,100 tries without an answer');
    }

    public function test_an_email_that_was_not_taken_shows_its_next_try(): void
    {
        $this->travelTo(now()->setTime(6, 0));
        $at = now()->timestamp;
        $try = fn (int $seconds, bool $again) => ['at' => $at + $seconds, 'again' => $again];
        $list = fn (string $id, string $reason, ?int $next) => ['id' => $id, 'name' => 'deferred', 'at' => $at - 9000, 'size' => 1, 'from' => 'usman@hunario.com', 'to' => ["{$id}@example.com"], 'recipients' => 1, 'reason' => $reason]
            + ($next === null ? [] : ['next' => $at + $next]);
        $refused = 'connect to dead.example[192.0.2.1]:25: Connection refused';
        $latest = ['pace' => 65, 'latest' => [['at' => $at - 100, 'kind' => 'other', 'host' => 'dead.example']]];

        // Only emails their servers did not take: the last try was long ago, the next one is in ten minutes.
        $this->report($latest + ['queue.total' => 2, 'queue.again' => 2, 'next' => [$try(600, true), $try(900, true)],
            'queue.messages' => [$list('one', $refused, 600), $list('two', $refused, 900)]]);
        $this->admin()->get('/admin/mail-queue')->assertOk()
            ->assertSeeInOrder(['Next try', 'in 10 min 00 s', 'width: 14.3%', '2nd', 'in 15 min 00 s', 'The receiving servers have not taken these emails yet.', 'gives up after 5 days'], false)
            ->assertSeeInOrder(['data-until="'.($at + 600).'"', 'data-queue-step="'.($at + 900).'"'], false)
            ->assertSeeInOrder(['the receiving server refused the connection.', 'Next try about '.Format::local(now()->addMinutes(10))->format('H:i')])
            ->assertDontSee('any moment now')->assertDontSee('Empty in about')->assertDontSee('About one email every');

        // A new email goes before them.
        $this->report($latest + ['queue.total' => 3, 'queue.again' => 1, 'next' => [$try(0, false), $try(65, false), $try(600, true)],
            'queue.messages' => [$list('one', $refused, 600), $list('new', '', 0), $list('held', '', null)]]);
        $this->get('/admin/mail-queue')->assertSeeInOrder(['New emails are out in about 3m', 'Sending: next email', 'trying now', 'in 1 min 05 s', 'in 10 min 00 s',
            'About one email every 1 min 05 s', '1 waiting email was not taken at the first try.'])
            ->assertSee('Goes out about '.Format::local(now())->format('H:i'));

        // A report without these times (an older helper): one pace after the last try.
        $this->report(['pace' => 65, 'latest' => [['at' => $at - 5, 'kind' => 'sent', 'host' => 'mx.zoho.com']]]);
        $this->get('/admin/mail-queue')->assertSeeInOrder(['Sending: next email', 'in 1 min 00 s'])->assertDontSee('2nd');
    }

    public function test_the_bar_counts_down_to_the_next_test_while_the_port_is_closed(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->report(['line.port' => 'closed', 'line.paused' => true, 'line.paused_by' => 'agent', 'line.paused_since' => now()->subHour()->timestamp,
            'line.wait_from' => now()->subMinutes(3)->timestamp, 'line.next_test' => now()->addMinutes(12)->timestamp]);

        $this->admin()->get('/admin/mail-queue')->assertOk()
            ->assertSee('data-queue-run="test"', false)
            ->assertSeeInOrder(['Port 25 is closed: next test', 'in 12 min 00 s', 'width: 20%'], false)
            ->assertDontSee('Sending: next email');
    }

    public function test_no_bar_without_anything_to_wait_for(): void
    {
        $this->report(['queue.total' => 0, 'queue.messages' => [], 'queue.by_domain' => []]);
        $this->admin()->get('/admin/mail-queue')->assertOk()->assertSee('Nothing to send')->assertDontSee('data-queue-run', false);
    }

    public function test_a_line_paused_by_hand_has_no_bar(): void
    {
        $this->report(['line.paused' => true, 'line.paused_by' => 'hand']);
        $this->admin()->get('/admin/mail-queue')->assertOk()->assertSee('Not sending now')->assertDontSee('data-queue-run', false);
    }

    public function test_old_figures_are_marked_and_leave_the_menu(): void
    {
        $this->report(['at' => now()->subHour()->timestamp]);

        $this->admin()->get('/admin/mail-queue')->assertOk()->assertSee('no longer updates them')->assertDontSee('waiting to go out"', false);
    }

    public function test_the_admin_changes_the_speed(): void
    {
        $this->report();

        $this->admin()->put('/admin/mail-queue', ['per_minute' => 4])->assertRedirect('/admin/mail-queue')->assertSessionHas('success');
        $this->assertSame(['per_minute' => 4], json_decode(File::get($this->dir.'/wanted.json'), true));
        $this->get('/admin/mail-queue')->assertSee('The new speed starts within a minute.');

        foreach ([0, 6, 'fast', null] as $wrong) {
            $this->put('/admin/mail-queue', ['per_minute' => $wrong])->assertSessionHasErrors('per_minute');
        }
        $this->assertSame(['per_minute' => 4], json_decode(File::get($this->dir.'/wanted.json'), true));
    }

    public function test_list_can_be_limited_to_one_domain_and_has_pages(): void
    {
        Domain::factory()->create(['name' => 'second.test']);
        $messages = array_map(fn (int $i) => ['id' => sprintf('4e%012d', $i), 'name' => 'active', 'at' => now()->timestamp - 1000 + $i, 'size' => 1,
            'from' => $i <= 30 ? 'a@hunario.com' : 'b@second.test', 'to' => ["person{$i}@example.com"], 'recipients' => 1, 'reason' => ''], range(1, 31));
        $this->report(['queue.total' => 31, 'queue.by_domain' => ['hunario.com' => 30, 'second.test' => 1], 'queue.messages' => $messages]);

        $this->admin()->get('/admin/mail-queue')->assertSee('person25@example.com')->assertDontSee('person26@example.com');
        $this->get('/admin/mail-queue?page=2')->assertSee('person26@example.com')->assertDontSee('person25@example.com');
        $this->get('/admin/mail-queue/live?domain=second.test')->assertOk()
            ->assertSee('person31@example.com')->assertDontSee('person1@example.com')->assertDontSee('<html', false);
        $this->get('/admin/mail-queue?domain[]=x&page[]=2')->assertOk();
    }

    /** @param array<string, mixed> $changes */
    private function reportWithButtons(array $changes = []): void
    {
        $this->report(array_merge(['service' => ['running' => true], 'answer' => null, 'free' => ['check' => 0, 'restart' => 0]], $changes));
    }

    /** @return array{id: string, action: string, at: int} */
    private function lastAsk(): array
    {
        return json_decode(File::get($this->dir.'/ask.json'), true);
    }

    public function test_the_admin_checks_port_25_and_sees_the_answer(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->reportWithButtons();
        $this->admin()->get('/admin/mail-queue')->assertOk()
            ->assertSeeInOrder(['Mail server: Running', 'Port 25: Open', 'Check now', 'Restart mail server'])
            ->assertDontSee('data-queue-pending', false);

        $this->post('/admin/mail-queue/check')->assertRedirect('/admin/mail-queue')->assertSessionMissing('error');
        $ask = $this->lastAsk();
        $this->assertSame(['check', now()->timestamp], [$ask['action'], $ask['at']]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $ask['id']);
        $this->get('/admin/mail-queue/live')->assertSee('data-queue-pending', false)->assertSee('Testing port 25…');

        // One request at a time.
        $this->post('/admin/mail-queue/restart')->assertSessionHas('error');
        $this->assertSame($ask, $this->lastAsk());

        // The answer of another request does not count.
        $this->reportWithButtons(['answer' => ['id' => str_repeat('0', 16), 'action' => 'check', 'at' => now()->timestamp, 'result' => 'open']]);
        $this->get('/admin/mail-queue/live')->assertSee('Testing port 25…');

        $this->reportWithButtons(['answer' => ['id' => $ask['id'], 'action' => 'check', 'at' => now()->timestamp, 'result' => 'open'], 'free' => ['check' => now()->timestamp + 45, 'restart' => 0]]);
        $this->get('/admin/mail-queue/live')->assertSee('Port 25 is open.')->assertDontSee('data-queue-pending', false)
            ->assertSee('data-queue-from="'.(now()->timestamp + 45).'"', false)->assertSee('(45 s)');

        // Too early for another test: nothing is asked.
        $this->post('/admin/mail-queue/check')->assertSessionHas('error');
        $this->assertSame($ask, $this->lastAsk());
        $this->travel(46)->seconds();
        $this->post('/admin/mail-queue/check');
        $this->assertNotSame($ask['id'], $this->lastAsk()['id']);
    }

    public function test_the_admin_restarts_the_mail_server(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->reportWithButtons(['service.running' => false]);
        $this->admin()->get('/admin/mail-queue')->assertSee('Mail server: Stopped')->assertSee('No email goes out or comes in.')->assertSee('data-confirm="Restart the mail server?', false);

        $this->post('/admin/mail-queue/restart')->assertRedirect('/admin/mail-queue')->assertSessionMissing('error');
        $ask = $this->lastAsk();
        $this->assertSame('restart', $ask['action']);
        $this->get('/admin/mail-queue/live')->assertSee('Restarting the mail server…');

        foreach (['done' => 'was restarted and is running', 'bad_settings' => 'mistake in its settings', 'failed' => 'did not come back', 'too_soon' => 'Not restarted'] as $result => $text) {
            $this->reportWithButtons(['answer' => ['id' => $ask['id'], 'action' => 'restart', 'at' => now()->timestamp, 'result' => $result], 'free' => ['check' => 0, 'restart' => now()->timestamp + 290]]);
            $this->get('/admin/mail-queue/live')->assertSee($text)->assertSee('(4 min 50 s)');
        }
        $this->post('/admin/mail-queue/restart')->assertSessionHas('error', 'The mail server was restarted only some minutes ago. Possible again in 4m.');
        $this->assertSame($ask, $this->lastAsk());
    }

    public function test_a_request_without_an_answer_does_not_run_forever(): void
    {
        $this->reportWithButtons();
        $this->admin()->post('/admin/mail-queue/check');
        $this->travel(121)->seconds();
        $this->reportWithButtons();
        $this->get('/admin/mail-queue/live')->assertDontSee('data-queue-pending', false)->assertSee('did not answer the last request');
    }

    public function test_no_buttons_without_the_server_part_that_knows_them(): void
    {
        foreach ([fn () => null, fn () => $this->report(), fn () => $this->reportWithButtons(['at' => now()->subHour()->timestamp])] as $state) {
            $state();
            $this->admin()->get('/admin/mail-queue')->assertOk()->assertDontSee('Restart mail server');
            $this->post('/admin/mail-queue/restart')->assertSessionHas('error');
            $this->post('/admin/mail-queue/check')->assertSessionHas('error');
        }
        $this->assertFileDoesNotExist($this->dir.'/ask.json');
    }

    public function test_only_admins_use_the_buttons(): void
    {
        $this->reportWithButtons();
        $this->post('/admin/mail-queue/restart')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->post('/admin/mail-queue/check')->assertRedirect('/admin/login');
        $this->assertFileDoesNotExist($this->dir.'/ask.json');
    }

    public function test_a_failed_test_without_a_pause_shows_when_the_next_one_is(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->reportWithButtons(['line.port' => 'closed', 'line.checked_at' => now()->subMinutes(5)->timestamp,
            'line.wait_from' => now()->subMinutes(5)->timestamp, 'line.next_test' => now()->addMinutes(10)->timestamp]);

        $this->admin()->get('/admin/mail-queue')->assertOk()->assertSee('Port 25: Closed')
            ->assertSeeInOrder(['Port 25 is closed: next test', 'in 10 min 00 s'])->assertDontSee('Sending is paused');
    }
}
