<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\EmailAccount;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\EmailChanged;
use App\Notifications\NewMailWhileAway;
use App\Notifications\NewSignIn;
use App\Notifications\PasswordChanged;
use App\Notifications\PlanChanged;
use App\Notifications\PlanEnded;
use App\Notifications\PlanEnding;
use App\Notifications\ResetPassword;
use App\Notifications\StorageAlmostFull;
use App\Notifications\VerifyEmail;
use App\Notifications\WelcomeUser;
use App\Services\Webmail\MailStoreFactory;
use App\Support\SystemMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\Support\FakeWebmail;
use Tests\TestCase;

class EmailNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function actionUrl(object $notifiable, string $class): string
    {
        return Notification::sent($notifiable, $class)->last()->toMail($notifiable)->actionUrl;
    }

    // ---------- Forgot password ----------

    public function test_forgot_password_emails_a_link_without_telling_who_has_an_account(): void
    {
        $user = User::factory()->create(['email' => 'sana@gmail.test']);

        $this->get(route('login'))->assertSee(route('password.request'), false);
        $this->get(route('password.request'))->assertOk()->assertSee('Send me a link');

        $known = $this->post(route('password.email'), ['email' => ' Sana@Gmail.test '])->assertSessionHasNoErrors();
        $unknown = $this->post(route('password.email'), ['email' => 'nobody@gmail.test']);
        $this->assertSame(session('status'), $known->getSession()->get('status'));
        $this->assertStringContainsString('If an account uses this email', session('status'));

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        $this->assertSame(1, Notification::sent($user, ResetPassword::class)->count());

        // Suspended accounts get nothing.
        $suspended = User::factory()->create(['email' => 'gone@gmail.test', 'is_active' => false]);
        $this->post(route('password.email'), ['email' => 'gone@gmail.test']);
        Notification::assertNotSentTo($suspended, ResetPassword::class);
    }

    public function test_the_reset_link_sets_a_new_password_once(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'sana@gmail.test']);
        $this->post(route('password.email'), ['email' => 'sana@gmail.test']);
        $url = $this->actionUrl($user, ResetPassword::class);
        $token = basename(parse_url($url, PHP_URL_PATH));

        $this->get($url)->assertOk()->assertSee('Choose a new password')->assertSee('sana@gmail.test');

        $this->post(route('password.store'), [
            'token' => $token, 'email' => 'sana@gmail.test', 'password' => 'new-secret-123', 'password_confirmation' => 'new-secret-123',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $user->refresh();
        $this->assertTrue(Hash::check('new-secret-123', $user->password));
        $this->assertNotNull($user->email_verified_at, 'the link came to this address');
        Notification::assertSentTo($user, PasswordChanged::class);

        // Used once.
        $this->post(route('password.store'), [
            'token' => $token, 'email' => 'sana@gmail.test', 'password' => 'other-secret-1', 'password_confirmation' => 'other-secret-1',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('new-secret-123', $user->fresh()->password));
    }

    // ---------- New user: welcome email ----------

    public function test_a_new_user_gets_a_welcome_email_to_set_their_own_password(): void
    {
        $plan = Plan::create(['name' => 'Starter', 'storage_limit_mb' => 2048, 'daily_send_limit' => 100, 'duration_days' => 30, 'price' => 1500]);
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')->post('/admin/users', [
            'name' => 'Sana Khan', 'username' => 'sana', 'email' => 'sana@gmail.test', 'phone' => '',
            'password' => '', 'password_confirmation' => '', 'is_active' => '1', 'plan_id' => $plan->id,
            'storage_limit_mb' => '2048', 'daily_send_limit' => '100', 'expires_at' => '', 'send_welcome' => '1',
        ])->assertSessionHasNoErrors()->assertSessionMissing('generated_password');
        $this->assertStringContainsString('emailed to sana@gmail.test', session('success'));

        $user = User::where('username', 'sana')->sole();
        Notification::assertSentTo($user, WelcomeUser::class);
        $mail = Notification::sent($user, WelcomeUser::class)->first()->toMail($user);
        $this->assertSame('Your '.config('app.name').' account is ready', $mail->subject);
        $this->assertContains('**Username:** sana', $mail->introLines);
        $this->assertStringContainsString('**Plan:** Starter until', implode("\n", $mail->introLines));
        $this->assertStringNotContainsString('password:', strtolower(implode("\n", $mail->introLines)), 'no password in the email');

        // Still works after two days (a reset link would not).
        $this->travel(2)->days();
        $this->app['auth']->forgetGuards();
        $url = $mail->actionUrl;
        $this->get($url)->assertOk()->assertSee('Welcome! Choose the password for your account');
        $this->post(route('password.store'), [
            'token' => basename(parse_url($url, PHP_URL_PATH)), 'email' => 'sana@gmail.test', 'welcome' => '1',
            'password' => 'my-own-pass-1', 'password_confirmation' => 'my-own-pass-1',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('my-own-pass-1', $user->fresh()->password));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_admin_can_email_a_password_link_and_mark_the_email_confirmed(): void
    {
        $admin = Admin::factory()->create();
        $new = User::factory()->unverified()->create();
        $old = User::factory()->create(['last_login_at' => now()->subDay()]);

        $this->actingAs($admin, 'admin')->get(route('admin.users.show', $new))
            ->assertSee('Not confirmed')->assertSee('Resend welcome email');
        $this->post(route('admin.users.password-link', $new))->assertSessionHas('success');
        $this->post(route('admin.users.password-link', $old))->assertSessionHas('success');
        Notification::assertSentTo($new, WelcomeUser::class);
        Notification::assertSentTo($old, ResetPassword::class);

        $this->post(route('admin.users.confirm-email', $new))->assertSessionHas('success');
        $this->assertTrue($new->fresh()->hasVerifiedEmail());

        // A new plan is announced too.
        $plan = Plan::create(['name' => 'Pro', 'storage_limit_mb' => 5120, 'daily_send_limit' => 300, 'duration_days' => 30, 'price' => 3500]);
        $this->post(route('admin.users.plan', $old), ['plan_id' => $plan->id])->assertSessionHas('success');
        Notification::assertSentTo($old, PlanChanged::class);

        // Changing the email by the admin asks the user to confirm the new one.
        $this->put(route('admin.users.update', $new), [
            'name' => $new->name, 'username' => $new->username, 'email' => 'changed@gmail.test', 'phone' => '',
            'password' => '', 'password_confirmation' => '', 'is_active' => '1',
            'storage_limit_mb' => '1024', 'daily_send_limit' => '50', 'expires_at' => '',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($new->fresh()->hasVerifiedEmail());
    }

    // ---------- Confirming the login email ----------

    public function test_the_panel_waits_until_the_login_email_is_confirmed(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'sana@gmail.test']);

        $this->actingAs($user)->get('/')->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('sana@gmail.test');
        $this->get(route('verification.notice'));
        Notification::assertSentToTimes($user, VerifyEmail::class, 1); // once per session by itself

        $this->post(route('verification.send'))->assertSessionHas('status');
        Notification::assertSentToTimes($user, VerifyEmail::class, 2);

        // The link works without being logged in (opened on a phone).
        $url = $this->actionUrl($user, VerifyEmail::class);
        $this->app['auth']->forgetGuards();
        $this->get(str_replace('/verify-email/'.$user->id.'/', '/verify-email/'.$user->id.'/x', $url))->assertForbidden(); // tampered
        $this->post(route('logout'));
        $this->get($url)->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $this->actingAs($user->fresh())->get('/')->assertOk();
    }

    public function test_an_own_mailbox_counts_as_confirmed_and_login_as_user_is_not_stopped(): void
    {
        $account = EmailAccount::factory()->create();
        $owner = $account->user;
        $owner->forceFill(['email' => $account->email, 'email_verified_at' => null])->save();

        $this->actingAs($owner)->get('/')->assertOk();
        $this->assertTrue($owner->fresh()->hasVerifiedEmail());

        $other = User::factory()->unverified()->create();
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::factory()->create(), 'admin')->post(route('admin.users.login-as', $other));
        $this->app['auth']->shouldUse('web');
        $this->get('/')->assertOk();
        Notification::assertNotSentTo($other, VerifyEmail::class);
    }

    public function test_changing_the_login_email_warns_the_old_address_and_asks_to_confirm_the_new_one(): void
    {
        $user = User::factory()->create(['email' => 'old@gmail.test', 'password' => 'secret-pass-1']);

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name, 'email' => 'new@gmail.test', 'phone' => '', 'current_password' => 'secret-pass-1',
        ])->assertRedirect(route('verification.notice'));

        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentOnDemand(EmailChanged::class, fn ($n, $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'old@gmail.test');

        // A link for the old address no longer works.
        $oldLink = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('old@gmail.test')]);
        $this->get($oldLink)->assertForbidden();
    }

    // ---------- Security emails ----------

    public function test_a_login_from_a_new_browser_and_place_sends_an_alert(): void
    {
        $user = User::factory()->create(['email' => 'sana@gmail.test', 'password' => 'secret-pass-1']);
        $login = ['email' => 'sana@gmail.test', 'password' => 'secret-pass-1'];

        // First login ever: no alert.
        $first = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->post(route('login'), $login)->assertRedirect(route('dashboard'));
        $first->assertCookie('known_device', (string) $user->id);
        $this->post(route('logout'));
        Notification::assertNothingSentTo($user);

        // Same IP: no alert.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->post(route('login'), $login);
        $this->post(route('logout'));
        Notification::assertNotSentTo($user, NewSignIn::class);

        // Another IP in the same browser (cookie): no alert.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->withCookie('known_device', (string) $user->id)->post(route('login'), $login);
        $this->post(route('logout'));
        Notification::assertNotSentTo($user, NewSignIn::class);

        // Another IP and another browser: alert.
        $this->defaultCookies = [];
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) Chrome/131.0 Mobile Safari/537.36'])
            ->post(route('login'), $login);
        Notification::assertSentTo($user, NewSignIn::class, function (NewSignIn $n) use ($user) {
            $lines = implode("\n", $n->toMail($user)->introLines);

            return str_contains($lines, 'Chrome on Android') && str_contains($lines, '10\.0\.0\.3');
        });
    }

    public function test_changing_the_password_in_the_panel_sends_a_security_email(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-1']);

        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'secret-pass-1', 'password' => 'secret-pass-2', 'password_confirmation' => 'secret-pass-2',
        ])->assertRedirect();

        Notification::assertSentTo($user, PasswordChanged::class);
    }

    // ---------- Choices ----------

    public function test_users_choose_which_emails_they_get(): void
    {
        $user = User::factory()->create();
        $this->assertTrue($user->wantsEmail('new_mail'));

        $this->actingAs($user)->get(route('profile.edit'))->assertSee('Email notifications')->assertSee('New emails in my mailboxes')->assertSee('Every new email, right away');
        $this->put(route('profile.notifications'), ['notify_new_mail' => '0', 'notify_campaigns' => '1', 'notify_account' => '0'])
            ->assertRedirect(route('profile.edit').'#email-notifications');

        $user = $user->fresh();
        $this->assertFalse($user->wantsEmail('new_mail'));
        $this->assertSame('off', $user->newMailMode());
        $this->assertTrue($user->wantsEmail('campaigns'));
        $this->assertFalse($user->wantsEmail('account'));

        $this->put(route('profile.notifications'), ['new_mail_mode' => 'instant', 'notify_campaigns' => '1', 'notify_account' => '1']);
        $this->assertSame('instant', $user->fresh()->newMailMode());
        $this->put(route('profile.notifications'), ['new_mail_mode' => 'sometimes'])->assertSessionHasErrors('new_mail_mode');
    }

    public function test_the_bell_menu_shows_and_saves_the_new_mail_choice(): void
    {
        $user = User::factory()->create(['email' => 'sana@gmail.test']);
        $account = EmailAccount::factory()->for($user)->create(['notified_uidnext' => 40]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('aria-label="Notifications"', false)
            ->assertSee('Email me about new mail')
            ->assertSee('To sana@gmail.test');

        $this->patchJson(route('profile.new-mail-mode'), ['new_mail_mode' => 'off'])->assertOk()->assertJson(['saved' => true]);
        $this->assertSame('off', $user->fresh()->newMailMode());
        $this->assertSame(40, $account->fresh()->notified_uidnext);

        // On again: mail that came while it was off is not announced.
        $this->patchJson(route('profile.new-mail-mode'), ['new_mail_mode' => 'instant'])->assertOk();
        $this->assertSame('instant', $user->fresh()->newMailMode());
        $this->assertNull($account->fresh()->notified_uidnext);

        $this->patchJson(route('profile.new-mail-mode'), ['new_mail_mode' => 'loud'])->assertUnprocessable();
        $this->patch(route('profile.new-mail-mode'), ['new_mail_mode' => 'away'])->assertRedirect();
        $this->assertSame('away', $user->fresh()->newMailMode());
    }

    // ---------- Reminders ----------

    public function test_plan_and_storage_reminders_go_out_once(): void
    {
        $ending = User::factory()->create(['expires_at' => now()->addDays(2)]);
        $ended = User::factory()->create(['expires_at' => now()->subDay()]);
        $longAgo = User::factory()->create(['expires_at' => now()->subDays(20)]);
        $optedOut = User::factory()->create(['expires_at' => now()->addDay()]);
        $optedOut->settings()->create(['notify_account' => false]);
        $full = EmailAccount::factory()->create(['quota_mb' => 100, 'used_bytes' => 95 * 1024 * 1024]);
        EmailAccount::factory()->create(['quota_mb' => 100, 'used_bytes' => 50 * 1024 * 1024]);

        $this->artisan('notify:account')->expectsOutput('3 reminder email(s) sent.')->assertSuccessful();
        $this->artisan('notify:account')->expectsOutput('0 reminder email(s) sent.')->assertSuccessful();

        Notification::assertSentToTimes($ending, PlanEnding::class, 1);
        Notification::assertSentToTimes($ended, PlanEnded::class, 1);
        Notification::assertNothingSentTo($longAgo);
        Notification::assertNothingSentTo($optedOut);
        Notification::assertSentTo($full->user, StorageAlmostFull::class, fn ($n) => str_contains($n->toMail($full->user)->subject, '95% full'));
    }

    // ---------- New email while away ----------

    public function test_new_mail_while_away_is_announced_by_email(): void
    {
        config(['mailserver.connected' => true, 'mailserver.imap_master.password' => 'secret']);
        $webmail = new FakeWebmail;
        $this->app->instance(MailStoreFactory::class, $webmail);

        $user = User::factory()->create(['email' => 'sana@gmail.test']);
        $account = EmailAccount::factory()->for($user)->create();
        $inbox = $webmail->store($account);

        // First run: only remembers where the Inbox is.
        $inbox->add('INBOX', ['subject' => 'Old email']);
        $this->artisan('notify:new-mail')->assertSuccessful();
        Notification::assertNothingSent();

        $inbox->add('INBOX', ['fromEmail' => 'editor@news.test', 'subject' => 'Your [guest post](http://evil.test) is live']);
        $inbox->add('INBOX', ['fromEmail' => strtolower(config('mail.from.address')), 'subject' => 'Our own alert']);
        $this->artisan('notify:new-mail')->expectsOutput('1 new-mail email(s) sent.');

        Notification::assertSentToTimes($user, NewMailWhileAway::class, 1);
        $mail = Notification::sent($user, NewMailWhileAway::class)->first()->toMail($user);
        $this->assertStringStartsWith('New email from editor@news.test: Your [guest post]', $mail->subject);
        $html = (string) $mail->render();
        $this->assertStringContainsString('editor@news.test', $html);
        $this->assertStringNotContainsString('href="http://evil.test"', $html, 'an email subject cannot become a link');

        // Nothing new: nothing sent. New mail within 30 minutes waits for the next email.
        $this->artisan('notify:new-mail')->expectsOutput('0 new-mail email(s) sent.');
        $inbox->add('INBOX', ['subject' => 'Second']);
        $inbox->add('INBOX', ['subject' => 'Third']);
        $this->artisan('notify:new-mail')->expectsOutput('0 new-mail email(s) sent.');
        $this->travel(31)->minutes();
        $this->artisan('notify:new-mail')->expectsOutput('1 new-mail email(s) sent.');
        $this->assertSame('2 new emails in your '.config('app.name').' inbox', Notification::sent($user, NewMailWhileAway::class)->last()->toMail($user)->subject);

        // In the panel just now: no email, and those emails count as seen.
        $this->travel(31)->minutes();
        $user->pageViews()->forceCreate(['user_id' => $user->id, 'path' => '/', 'started_at' => now(), 'last_seen_at' => now()]);
        $inbox->add('INBOX', ['subject' => 'Fourth']);
        $this->artisan('notify:new-mail')->expectsOutput('0 new-mail email(s) sent.');
        $this->travel(20)->minutes();
        $this->artisan('notify:new-mail')->expectsOutput('0 new-mail email(s) sent.');

        // Not confirmed, or turned off: never.
        $user->forceFill(['email_verified_at' => null])->save();
        $inbox->add('INBOX', ['subject' => 'Fifth']);
        $this->artisan('notify:new-mail')->expectsOutput('0 new-mail email(s) sent.');
        Notification::assertSentToTimes($user, NewMailWhileAway::class, 2);
    }

    public function test_every_new_email_goes_out_right_away_when_chosen(): void
    {
        config(['mailserver.connected' => true, 'mailserver.imap_master.password' => 'secret']);
        $webmail = new FakeWebmail;
        $this->app->instance(MailStoreFactory::class, $webmail);

        $user = User::factory()->create(['email' => 'sana@gmail.test']);
        $user->settings()->create(['new_mail_mode' => 'instant']);
        $account = EmailAccount::factory()->for($user)->create();
        $inbox = $webmail->store($account);
        $away = User::factory()->create(['email' => 'ali@gmail.test']);
        $awayInbox = $webmail->store(EmailAccount::factory()->for($away)->create());

        $this->artisan('notify:new-mail --instant')->assertSuccessful();
        $this->artisan('notify:new-mail')->assertSuccessful();

        // In the panel right now, and twice within a minute: still an email each time.
        $user->pageViews()->forceCreate(['user_id' => $user->id, 'path' => '/', 'started_at' => now(), 'last_seen_at' => now()]);
        $uid = $inbox->add('INBOX', ['fromEmail' => 'client@shop.test', 'subject' => 'Order #12 (paid)']);
        $awayInbox->add('INBOX', ['subject' => 'For Ali']);
        $this->artisan('notify:new-mail --instant')->expectsOutput('1 new-mail email(s) sent.');
        $inbox->add('INBOX', ['subject' => 'Another one']);
        $this->artisan('notify:new-mail --instant')->expectsOutput('1 new-mail email(s) sent.');
        Notification::assertSentToTimes($user, NewMailWhileAway::class, 2);
        Notification::assertNothingSentTo($away);

        // The five-minute run leaves the "every email" users to the instant run, and the other way round.
        $this->artisan('notify:new-mail')->expectsOutput('1 new-mail email(s) sent.');
        Notification::assertSentToTimes($user, NewMailWhileAway::class, 2);
        Notification::assertSentToTimes($away, NewMailWhileAway::class, 1);

        $mail = Notification::sent($user, NewMailWhileAway::class)->first()->toMail($user);
        $this->assertSame('New email from client@shop.test: Order #12 (paid)', $mail->subject);
        $html = (string) $mail->render();
        $this->assertStringContainsString('A new email just arrived in your mailbox', $html);
        $this->assertStringContainsString('Order #12 (paid)', $html);
        $this->assertStringContainsString(route('mail.show', [$account->id, $uid, 'folder' => 'INBOX']), $html);
        $this->assertStringContainsString('You chose to get an email for every new email', $html);
    }

    // ---------- Sending never breaks a page ----------

    public function test_a_mail_server_problem_is_logged_not_shown(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);
        $this->app->forgetInstance('mail.manager');
        Notification::swap(new ChannelManager($this->app)); // real sending, not the fake

        $user = User::factory()->create();
        $this->assertFalse(SystemMail::send($user, new PasswordChanged));
    }
}
