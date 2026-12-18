<?php

namespace Tests\Feature\Mail;

use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\User;
use App\Services\Mail\PolicyServer;
use App\Services\Mail\SendLimiter;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 4: the daily sending limit, enforced by Postfix through the policy service.
 */
class SendLimitPolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private EmailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['daily_send_limit' => 5]);
        $domain = Domain::factory()->create(['name' => 'hunario.com']);
        $this->account = EmailAccount::factory()->for($this->user)->for($domain)->create(['local_part' => 'usman', 'email' => 'usman@hunario.com']);
    }

    private function request(string $login, int $recipients, string $state = 'END-OF-MESSAGE'): string
    {
        return "request=smtpd_access_policy\nprotocol_state={$state}\nprotocol_name=ESMTP\nsasl_method=PLAIN\nsasl_username={$login}\nsender={$login}\nrecipient_count={$recipients}\nclient_address=203.0.113.50\n\n";
    }

    /**
     * Feeds Postfix-style requests to the policy service and returns its answers.
     */
    private function talk(string $input, ?PolicyServer $server = null): string
    {
        $in = fopen('php://memory', 'r+');
        fwrite($in, $input);
        rewind($in);
        $out = fopen('php://memory', 'r+');

        ($server ?? app(PolicyServer::class))->run($in, $out);

        rewind($out);

        return stream_get_contents($out);
    }

    public function test_limit_counts_recipients_and_refuses_once_reached(): void
    {
        $limiter = app(SendLimiter::class);

        $this->assertTrue($limiter->attempt('usman@hunario.com', 3)['allowed']);

        $tooMany = $limiter->attempt('USMAN@hunario.com', 4);
        $this->assertFalse($tooMany['allowed']);
        $this->assertSame("This email has 4 recipients but only 2 of today's 5 emails are left.", $tooMany['message']);

        $this->assertTrue($limiter->attempt('usman@hunario.com', 2)['allowed']);
        $this->assertSame(5, $limiter->usedToday($this->user));

        $full = $limiter->attempt('usman@hunario.com', 1);
        $this->assertFalse($full['allowed']);
        $this->assertStringContainsString('Daily sending limit of 5 emails reached', $full['message']);

        // A refused email is not counted, and the counter starts again tomorrow.
        $this->assertSame(5, $limiter->usedToday($this->user));
        $this->travel(1)->days();
        $this->assertTrue($limiter->attempt('usman@hunario.com', 5)['allowed']);
    }

    public function test_webmail_master_logins_count_for_the_mailbox(): void
    {
        $limiter = app(SendLimiter::class);

        $this->assertTrue($limiter->attempt('usman@hunario.com*webmail', 5)['allowed']);
        $this->assertFalse($limiter->attempt('usman@hunario.com*webmail', 1)['allowed']);
        $this->assertFalse($limiter->attempt('usman@hunario.com', 1)['allowed']);
    }

    public function test_limit_is_shared_by_all_mailboxes_of_the_user(): void
    {
        $second = EmailAccount::factory()->for($this->user)->for($this->account->domain)->create(['local_part' => 'info', 'email' => 'info@hunario.com']);
        $limiter = app(SendLimiter::class);

        $this->assertTrue($limiter->attempt('usman@hunario.com', 4)['allowed']);
        $this->assertFalse($limiter->attempt($second->email, 2)['allowed']);
        $this->assertTrue($limiter->attempt($second->email, 1)['allowed']);
    }

    public function test_blocked_accounts_cannot_send(): void
    {
        $limiter = app(SendLimiter::class);

        $this->account->update(['smtp_enabled' => false]);
        $this->assertSame('This account is not allowed to send email.', $limiter->attempt('usman@hunario.com', 1)['message']);

        $this->account->update(['smtp_enabled' => true]);
        $this->user->update(['is_active' => false]);
        $this->assertFalse($limiter->attempt('usman@hunario.com', 1)['allowed']);

        $this->user->update(['is_active' => true, 'expires_at' => now()->subDay()]);
        $this->assertFalse($limiter->attempt('usman@hunario.com', 1)['allowed']);

        $this->user->update(['expires_at' => null, 'daily_send_limit' => 0]);
        $this->assertSame('Sending email is turned off for this account.', $limiter->attempt('usman@hunario.com', 1)['message']);

        // Not one of our mailboxes: Postfix decides.
        $this->assertTrue($limiter->attempt('someone@else.example', 1)['allowed']);
    }

    public function test_policy_service_speaks_the_postfix_protocol(): void
    {
        $answers = $this->talk(
            $this->request('usman@hunario.com', 5)
            .$this->request('usman@hunario.com', 1, 'RCPT')
            .$this->request('usman@hunario.com', 1)
            ."request=smtpd_access_policy\nprotocol_state=END-OF-MESSAGE\nsasl_username=\nrecipient_count=1\n\n"
        );

        $this->assertSame(
            "action=DUNNO\n\n"
            ."action=DUNNO\n\n"
            ."action=550 5.7.1 Daily sending limit of 5 emails reached. Sending is possible again tomorrow.\n\n"
            ."action=DUNNO\n\n",
            $answers,
        );
        $this->assertSame(5, app(SendLimiter::class)->usedToday($this->user));
    }

    public function test_policy_service_asks_to_retry_when_the_check_fails(): void
    {
        $limiter = $this->createMock(SendLimiter::class);
        $limiter->method('attempt')->willThrowException(new RuntimeException('database down'));

        $answer = $this->talk($this->request('usman@hunario.com', 1), new PolicyServer($limiter));

        $this->assertStringStartsWith('action=451 4.3.0 ', $answer);
    }

    public function test_policy_service_still_answers_when_the_error_cannot_be_logged(): void
    {
        $limiter = $this->createMock(SendLimiter::class);
        $limiter->method('attempt')->willThrowException(new RuntimeException('database down'));
        $this->mock(ExceptionHandler::class)
            ->shouldReceive('report')
            ->andThrow(new RuntimeException('laravel.log could not be opened'));

        $answer = $this->talk($this->request('usman@hunario.com', 1), new PolicyServer($limiter));

        $this->assertSame("action=451 4.3.0 Could not check the sending limit. Please try again in a few minutes.\n\n", $answer);
    }

    public function test_panels_show_the_counted_emails(): void
    {
        app(SendLimiter::class)->attempt('usman@hunario.com', 4);

        $this->actingAs($this->user)->get('/')->assertOk()->assertSee('Today: 4 of 5');
    }
}
