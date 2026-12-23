<?php

namespace Tests\Feature;

use App\Models\AccountRequest;
use App\Models\Admin;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Notifications\AccountRequestApproved;
use App\Notifications\AccountRequestRejected;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Account requester role: a user asks for a new user with a mailbox, the
 * admin approves it, the system creates both with generated passwords and
 * emails the details to the requester and the new user.
 */
class AccountRequestTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private User $requester;

    private Domain $domain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::factory()->create();
        $this->requester = User::factory()->create(['name' => 'Ali Requester', 'role' => User::ROLE_REQUESTER]);
        $this->domain = Domain::factory()->create(['name' => 'hunario.com']);
    }

    /**
     * @return array<string, mixed>
     */
    private function requestData(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Sara Khan',
            'username' => 'sara',
            'email' => 'sara@example.org',
            'phone' => '',
            'domain_id' => $this->domain->id,
            'local_part' => 'sara',
            'note' => '',
        ];
    }

    private function pendingRequest(array $overrides = []): AccountRequest
    {
        return $this->requester->accountRequests()->create($overrides + [
            'name' => 'Sara Khan',
            'username' => 'sara',
            'email' => 'sara@example.org',
            'domain_id' => $this->domain->id,
            'local_part' => 'sara',
            'mailbox' => 'sara@hunario.com',
        ]);
    }

    public function test_ordinary_users_cannot_open_or_send_requests(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/account-requests')->assertForbidden();
        $this->actingAs($user)->get('/account-requests/create')->assertForbidden();
        $this->actingAs($user)->post('/account-requests', $this->requestData())->assertForbidden();
        $this->actingAs($user)->get('/')->assertDontSee('Account Requests');

        $this->assertSame(0, AccountRequest::count());
    }

    public function test_requester_sends_a_request_without_any_password(): void
    {
        $this->actingAs($this->requester)->get('/')->assertSee('Account Requests');
        $this->actingAs($this->requester)->get('/account-requests/create')->assertOk()->assertSee('You do not choose a password')->assertDontSee('name="password"', false);

        $this->actingAs($this->requester)->post('/account-requests', $this->requestData(['password' => 'chosen-by-me-123']))
            ->assertRedirect('/account-requests')->assertSessionHasNoErrors();

        $request = AccountRequest::sole();
        $this->assertSame($this->requester->id, $request->requested_by);
        $this->assertSame('sara@hunario.com', $request->mailbox);
        $this->assertSame(AccountRequest::PENDING, $request->status);
        $this->assertSame(0, User::where('username', 'sara')->count(), 'Nothing is created before approval.');

        $this->actingAs($this->requester)->get('/account-requests')->assertSee('sara@hunario.com')->assertSee('Pending');
    }

    public function test_taken_or_already_requested_names_are_refused(): void
    {
        User::factory()->create(['username' => 'taken', 'email' => 'taken@example.org']);
        EmailAccount::factory()->create(['domain_id' => $this->domain->id, 'local_part' => 'busy', 'email' => 'busy@hunario.com']);
        $this->pendingRequest();

        $this->actingAs($this->requester)->post('/account-requests', $this->requestData(['username' => 'taken', 'email' => 'new1@example.org', 'local_part' => 'new1']))
            ->assertSessionHasErrors('username');
        $this->actingAs($this->requester)->post('/account-requests', $this->requestData(['username' => 'new2', 'email' => 'taken@example.org', 'local_part' => 'new2']))
            ->assertSessionHasErrors('email');
        $this->actingAs($this->requester)->post('/account-requests', $this->requestData(['username' => 'new3', 'email' => 'new3@example.org', 'local_part' => 'busy']))
            ->assertSessionHasErrors('local_part');
        // Already waiting in another request.
        $this->actingAs($this->requester)->post('/account-requests', $this->requestData(['username' => 'sara', 'email' => 'new4@example.org', 'local_part' => 'new4']))
            ->assertSessionHasErrors('username');
        $this->actingAs($this->requester)->post('/account-requests', $this->requestData(['username' => 'new5', 'email' => 'new5@example.org', 'local_part' => 'sara']))
            ->assertSessionHasErrors('local_part');

        $this->assertSame(1, AccountRequest::count());
    }

    public function test_admin_gives_and_removes_the_requester_role(): void
    {
        $user = User::factory()->create(['name' => 'Bilal']);
        $this->assertFalse($user->isRequester());

        $this->actingAs($this->admin, 'admin')->get(route('admin.users.show', $user))->assertSee('Account requester')->assertSee('an account requester? They can ask for new users', false);
        $this->actingAs($this->admin, 'admin')->patch(route('admin.users.role', $user), ['role' => User::ROLE_REQUESTER])->assertSessionHas('success');
        $this->assertTrue($user->fresh()->isRequester());
        $this->actingAs($user->fresh())->get('/account-requests')->assertOk();

        $this->actingAs($this->admin, 'admin')->patch(route('admin.users.role', $user), ['role' => User::ROLE_USER]);
        $this->assertFalse($user->fresh()->isRequester());

        $this->actingAs($this->admin, 'admin')->patch(route('admin.users.role', $user), ['role' => 'admin'])->assertSessionHasErrors('role');
    }

    public function test_users_cannot_review_requests(): void
    {
        $request = $this->pendingRequest();

        $this->actingAs($this->requester)->post(route('admin.account-requests.approve', $request))->assertRedirect(route('admin.login'));
        $this->assertTrue($request->fresh()->isPending());
    }

    public function test_approval_creates_the_user_and_mailbox_and_emails_both(): void
    {
        Notification::fake();
        $request = $this->pendingRequest();

        $this->actingAs($this->admin, 'admin')->get(route('admin.account-requests.index'))->assertSee('Sara Khan');
        $this->actingAs($this->admin, 'admin')->get(route('admin.account-requests.show', $request))->assertSee('Approve and create');

        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.approve', $request), ['plan_id' => ''])
            ->assertRedirect(route('admin.account-requests.show', $request))
            ->assertSessionHas('success');

        $user = User::where('username', 'sara')->firstOrFail();
        $account = EmailAccount::where('email', 'sara@hunario.com')->firstOrFail();
        $this->assertSame('sara@example.org', $user->email);
        $this->assertSame($user->id, $account->user_id);
        $this->assertTrue($account->is_active);
        $this->assertFalse($user->isRequester());

        $request->refresh();
        $this->assertSame(AccountRequest::APPROVED, $request->status);
        $this->assertSame($user->id, $request->user_id);
        $this->assertSame($this->admin->id, $request->reviewed_by);

        // The passwords in the emails are the ones that work.
        $loginPassword = null;
        $mailboxPassword = null;
        Notification::assertSentTo($user, AccountCreated::class, function (AccountCreated $notification) use ($user, &$loginPassword, &$mailboxPassword) {
            $text = implode("\n", $notification->toMail($user)->introLines);
            preg_match('/\*\*Password:\*\* `([^`]+)`/', $text, $login);
            preg_match('/\*\*Mailbox password:\*\* `([^`]+)`/', $text, $mailbox);
            $loginPassword = $login[1] ?? null;
            $mailboxPassword = $mailbox[1] ?? null;

            return $loginPassword !== null && $mailboxPassword !== null && str_contains($text, 'hunario\.com');
        });
        $this->assertNotNull($loginPassword);
        $this->assertTrue(Hash::check($loginPassword, $user->password));
        $this->assertTrue($account->checkPassword($mailboxPassword));

        Notification::assertSentTo($this->requester, AccountRequestApproved::class, function (AccountRequestApproved $notification) use ($loginPassword, $mailboxPassword) {
            $text = implode("\n", $notification->toMail($this->requester)->introLines);

            return str_contains($text, $loginPassword) && str_contains($text, $mailboxPassword) && str_contains($text, 'example\.org');
        });

        // The new user can log in with the emailed password (as a visitor, not as the admin).
        $this->app['auth']->forgetGuards();
        config(['auth.defaults.guard' => 'web']);
        $this->post('/login', ['email' => 'sara@example.org', 'password' => $loginPassword])->assertRedirect();
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_a_request_is_approved_only_once(): void
    {
        Notification::fake();
        $request = $this->pendingRequest();

        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.approve', $request));
        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.approve', $request))->assertSessionHasErrors('request');

        $this->assertSame(1, User::where('username', 'sara')->count());
        $this->assertSame(1, EmailAccount::where('email', 'sara@hunario.com')->count());
    }

    public function test_approval_stops_when_the_name_was_taken_meanwhile(): void
    {
        Notification::fake();
        $request = $this->pendingRequest();
        User::factory()->create(['username' => 'sara']);

        $this->actingAs($this->admin, 'admin')->get(route('admin.account-requests.show', $request))->assertSee('cannot be approved now');
        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.approve', $request))->assertSessionHasErrors('request');

        $this->assertTrue($request->fresh()->isPending());
        $this->assertSame(0, EmailAccount::where('email', 'sara@hunario.com')->count());
        Notification::assertNothingSent();
    }

    public function test_rejection_tells_the_requester(): void
    {
        Notification::fake();
        $request = $this->pendingRequest();

        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.reject', $request), ['reject_reason' => 'Use a different username.'])
            ->assertSessionHas('success');

        $request->refresh();
        $this->assertSame(AccountRequest::REJECTED, $request->status);
        $this->assertSame('Use a different username.', $request->reject_reason);
        $this->assertSame(0, User::where('username', 'sara')->count());
        Notification::assertSentTo($this->requester, AccountRequestRejected::class);

        $this->actingAs($this->requester)->get('/account-requests')->assertSee('Rejected')->assertSee('Use a different username.');
    }
}
