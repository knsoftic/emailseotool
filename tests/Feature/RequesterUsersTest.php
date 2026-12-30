<?php

namespace Tests\Feature;

use App\Models\AccountRequest;
use App\Models\Admin;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Notifications\AccountRequestRejected;
use App\Notifications\MailboxCreated;
use App\Notifications\MailboxRequestApproved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * An account requester and their users: My Users, sharing templates with
 * them, asking for more mailboxes for them, and the admin moving a user to
 * another requester.
 */
class RequesterUsersTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private User $requester;

    private User $member;

    private Domain $domain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::factory()->create();
        $this->requester = User::factory()->create(['name' => 'Ali Requester', 'role' => User::ROLE_REQUESTER]);
        $this->member = User::factory()->create(['name' => 'Sara Khan', 'username' => 'sara', 'email' => 'sara@example.org', 'mailbox_limit' => 5, 'storage_limit_mb' => 5120]);
        $this->member->forceFill(['requester_id' => $this->requester->id])->save();
        $this->domain = Domain::factory()->create(['name' => 'hunario.com']);
    }

    public function test_an_approved_new_user_belongs_to_the_requester(): void
    {
        Notification::fake();
        $request = $this->requester->accountRequests()->create([
            'name' => 'Bilal Ahmad', 'username' => 'bilal', 'email' => 'bilal@example.org',
            'domain_id' => $this->domain->id, 'local_part' => 'bilal', 'mailbox' => 'bilal@hunario.com',
        ]);

        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.approve', $request), ['plan_id' => ''])->assertSessionHasNoErrors();

        $this->assertSame($this->requester->id, User::where('username', 'bilal')->sole()->requester_id);
    }

    public function test_requester_sees_only_their_own_users(): void
    {
        $stranger = User::factory()->create(['name' => 'Other Person']);
        $otherRequester = User::factory()->create(['role' => User::ROLE_REQUESTER]);
        $theirs = User::factory()->create(['name' => 'Someone Else']);
        $theirs->forceFill(['requester_id' => $otherRequester->id])->save();
        EmailAccount::factory()->create(['user_id' => $this->member->id, 'domain_id' => $this->domain->id, 'local_part' => 'sara']);

        $this->actingAs($this->requester)->get('/')->assertSee('My Users')->assertSee('>Teacher</span>', false);
        $this->actingAs($this->requester)->get(route('my-users.index'))->assertOk()
            ->assertSee('Sara Khan')->assertSee('sara@hunario.com')
            ->assertDontSee('Other Person')->assertDontSee('Someone Else');

        // Not their user: not found. Ordinary users: no access at all.
        $this->actingAs($this->requester)->get(route('my-users.mailbox.create', $theirs))->assertNotFound();
        $this->actingAs($this->member)->get(route('my-users.index'))->assertForbidden();
        $this->actingAs($this->member)->get('/')->assertDontSee('My Users')->assertDontSee('>Teacher</span>', false);
        $this->actingAs($stranger)->post(route('my-users.templates.share'), [])->assertForbidden();
    }

    public function test_requester_shares_a_template_as_a_copy_and_sharing_again_updates_it(): void
    {
        $other = User::factory()->create(['name' => 'Omar Farooq']);
        $other->forceFill(['requester_id' => $this->requester->id])->save();
        $template = EmailTemplate::factory()->create(['user_id' => $this->requester->id, 'name' => 'Guest post pitch', 'subject' => 'Hello {{name}}', 'body' => '<p>First</p>']);
        // Omar already has a template with that name: his copy gets another name.
        EmailTemplate::factory()->create(['user_id' => $other->id, 'name' => 'Guest post pitch', 'subject' => 'Mine', 'body' => '<p>Mine</p>']);

        $this->actingAs($this->requester)->post(route('my-users.templates.share'), [
            'template_id' => $template->id,
            'user_ids' => [$this->member->id, $other->id],
        ])->assertRedirect(route('my-users.index'))->assertSessionHas('success', fn ($m) => str_contains($m, '2 users got a copy'));

        $copy = $this->member->emailTemplates()->sole();
        $this->assertSame(['Guest post pitch', 'Hello {{name}}', '<p>First</p>', $template->id, $this->requester->id],
            [$copy->name, $copy->subject, $copy->body, $copy->shared_from_id, $copy->shared_by]);
        $this->assertSame(['Guest post pitch', 'Guest post pitch (from Ali)'], $other->emailTemplates()->orderBy('id')->pluck('name')->all());
        $this->assertSame('Mine', $other->emailTemplates()->where('name', 'Guest post pitch')->value('subject'));

        $this->actingAs($this->member)->get(route('marketing.templates.index'))->assertSee('Shared by Ali Requester');

        // The requester changes it and shares again: the copy is updated, not doubled.
        $template->update(['body' => '<p>Second</p>']);
        $this->actingAs($this->requester)->post(route('my-users.templates.share'), ['template_id' => $template->id, 'user_ids' => [$this->member->id]])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 earlier copy updated'));
        $this->assertSame('<p>Second</p>', $this->member->emailTemplates()->sole()->body);
    }

    public function test_requester_cannot_share_with_strangers_or_share_others_templates(): void
    {
        $stranger = User::factory()->create();
        $mine = EmailTemplate::factory()->create(['user_id' => $this->requester->id]);
        $notMine = EmailTemplate::factory()->create(['user_id' => $stranger->id]);

        $this->actingAs($this->requester)->post(route('my-users.templates.share'), ['template_id' => $mine->id, 'user_ids' => [$stranger->id]])
            ->assertSessionHasErrors('user_ids.0', null, 'share');
        $this->actingAs($this->requester)->post(route('my-users.templates.share'), ['template_id' => $notMine->id, 'user_ids' => [$this->member->id]])
            ->assertSessionHasErrors('template_id', null, 'share');
        $this->actingAs($this->requester)->post(route('my-users.templates.share'), ['template_id' => $mine->id])
            ->assertSessionHasErrors('user_ids', null, 'share');

        $this->assertSame(0, EmailTemplate::whereNotNull('shared_from_id')->count());
    }

    public function test_requester_asks_for_a_mailbox_and_the_admin_approves_it(): void
    {
        Notification::fake();

        $this->actingAs($this->requester)->get(route('my-users.mailbox.create', $this->member))->assertOk()->assertSee('You do not choose a password');
        $this->actingAs($this->requester)->post(route('my-users.mailbox.store', $this->member), [
            'domain_id' => $this->domain->id, 'local_part' => ' Sales.Team ', 'note' => 'For the sales work',
        ])->assertRedirect(route('my-users.index'))->assertSessionHasNoErrors();

        $request = AccountRequest::sole();
        $this->assertSame([AccountRequest::KIND_MAILBOX, $this->member->id, 'sales.team@hunario.com', 'Sara Khan'],
            [$request->kind, $request->user_id, $request->mailbox, $request->name]);
        $this->actingAs($this->requester)->get(route('my-users.index'))->assertSee('sales.team@hunario.com')->assertSee('(waiting)', false);
        $this->actingAs($this->requester)->get(route('account-requests.index'))->assertSee('Mailbox for');

        // The same address cannot be asked for twice.
        $this->actingAs($this->requester)->post(route('my-users.mailbox.store', $this->member), ['domain_id' => $this->domain->id, 'local_part' => 'sales.team'])
            ->assertSessionHasErrors('local_part');

        $this->actingAs($this->admin, 'admin')->get(route('admin.account-requests.show', $request))->assertOk()
            ->assertSee('Mailbox for Sara Khan')->assertSee('Approve and create mailbox')->assertDontSee('name="plan_id"', false);
        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.approve', $request))
            ->assertRedirect(route('admin.account-requests.show', $request))->assertSessionHasNoErrors();

        $account = EmailAccount::where('email', 'sales.team@hunario.com')->sole();
        $this->assertSame($this->member->id, $account->user_id);
        $this->assertSame([AccountRequest::APPROVED, $account->id], [$request->fresh()->status, $request->fresh()->email_account_id]);
        $this->assertSame(2, User::count(), 'no new user is created');

        Notification::assertSentTo($this->member, MailboxCreated::class, function (MailboxCreated $notification) use ($account) {
            $mail = $notification->toMail($this->member);
            preg_match('/`([^`]+)`/', implode("\n", $mail->introLines), $m);

            return $account->checkPassword($m[1] ?? '') && str_contains(implode("\n", $mail->introLines), 'Ali Requester');
        });
        // The requester is told, without the password.
        Notification::assertSentTo($this->requester, MailboxRequestApproved::class, function (MailboxRequestApproved $notification) {
            $lines = implode("\n", $notification->toMail($this->requester)->introLines);

            return str_contains($lines, 'sales\.team@hunario\.com') && ! str_contains($lines, '`'); // SystemMail::plain() escapes the dots
        });

        // Approved once only.
        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.approve', $request))->assertSessionHasErrors('request');
    }

    public function test_a_mailbox_request_waits_while_the_plan_has_no_room_and_can_be_rejected(): void
    {
        Notification::fake();
        $this->member->forceFill(['mailbox_limit' => 1])->save();
        EmailAccount::factory()->create(['user_id' => $this->member->id, 'domain_id' => $this->domain->id, 'local_part' => 'sara']);

        $this->actingAs($this->requester)->get(route('my-users.mailbox.create', $this->member))->assertSee('already has all the mailboxes');
        $this->actingAs($this->requester)->post(route('my-users.mailbox.store', $this->member), ['domain_id' => $this->domain->id, 'local_part' => 'extra'])
            ->assertSessionHasNoErrors();
        $request = AccountRequest::sole();

        $this->actingAs($this->admin, 'admin')->get(route('admin.account-requests.show', $request))->assertSee('cannot be approved now')->assertSee('bigger plan');
        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.approve', $request))->assertSessionHasErrors('request');
        $this->assertFalse(EmailAccount::where('email', 'extra@hunario.com')->exists());

        $this->actingAs($this->admin, 'admin')->post(route('admin.account-requests.reject', $request), ['reject_reason' => 'Plan is full'])->assertSessionHas('success');
        $this->assertSame(AccountRequest::REJECTED, $request->fresh()->status);
        Notification::assertSentTo($this->requester, AccountRequestRejected::class, fn (AccountRequestRejected $n) => str_contains($n->toMail($this->requester)->subject, 'Mailbox request not approved'));
    }

    public function test_requester_cannot_ask_for_a_mailbox_for_someone_elses_user(): void
    {
        $stranger = User::factory()->create();

        $this->actingAs($this->requester)->post(route('my-users.mailbox.store', $stranger), ['domain_id' => $this->domain->id, 'local_part' => 'x'])->assertNotFound();
        $this->actingAs($this->member)->post(route('my-users.mailbox.store', $this->member), ['domain_id' => $this->domain->id, 'local_part' => 'x'])->assertForbidden();

        $this->assertSame(0, AccountRequest::count());
    }

    public function test_admin_moves_a_user_to_another_requester(): void
    {
        $newRequester = User::factory()->create(['name' => 'Hina Lead', 'role' => User::ROLE_REQUESTER]);
        $ordinary = User::factory()->create();

        $this->actingAs($this->admin, 'admin')->get(route('admin.users.show', $this->member))->assertOk()
            ->assertSee('Belongs to teacher')->assertSee('Hina Lead');
        $this->actingAs($this->admin, 'admin')->get(route('admin.users.show', $this->requester))->assertSee('1 user');
        $this->actingAs($this->admin, 'admin')->get(route('admin.users.index', ['requester' => $this->requester->id]))
            ->assertSee('Sara Khan')->assertDontSee('Hina Lead');

        $this->actingAs($this->admin, 'admin')->patch(route('admin.users.requester', $this->member), ['requester_id' => $newRequester->id])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'moved from Ali Requester'));
        $this->assertSame($newRequester->id, $this->member->fresh()->requester_id);

        // (the flashed message also names her, so look for her login email)
        $this->actingAs($this->requester)->get(route('my-users.index'))->assertDontSee('sara@example.org');
        $this->actingAs($newRequester)->get(route('my-users.index'))->assertSee('sara@example.org');

        // Only account requesters, never the user themselves.
        $this->actingAs($this->admin, 'admin')->patch(route('admin.users.requester', $this->member), ['requester_id' => $ordinary->id])->assertSessionHasErrors('requester_id');
        $this->actingAs($this->admin, 'admin')->patch(route('admin.users.requester', $newRequester), ['requester_id' => $newRequester->id])->assertSessionHasErrors('requester_id');

        $this->actingAs($this->admin, 'admin')->patch(route('admin.users.requester', $this->member), ['requester_id' => ''])->assertSessionHas('success');
        $this->assertNull($this->member->fresh()->requester_id);
    }

    public function test_admin_limits_the_domains_a_requester_may_use(): void
    {
        $other = Domain::factory()->create(['name' => 'second.com']);
        $off = Domain::factory()->create(['name' => 'off.com', 'is_active' => false]);

        // By default: every active domain.
        $this->actingAs($this->requester)->get(route('account-requests.create'))->assertSee('hunario.com')->assertSee('second.com')->assertDontSee('off.com');

        $this->actingAs($this->admin, 'admin')->get(route('admin.users.show', $this->requester))->assertSee('may ask for mailboxes on')->assertSee('off.com');
        $this->actingAs($this->admin, 'admin')->get(route('admin.users.show', $this->member))->assertDontSee('may ask for mailboxes on');

        $this->actingAs($this->admin, 'admin')->put(route('admin.users.requester-domains', $this->requester), ['scope' => 'some', 'domain_ids' => [$other->id, $off->id]])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'only on off.com, second.com'));
        $this->assertFalse($this->requester->refresh()->requester_all_domains);
        $this->flushSession(); // the flashed message names the domains too

        // Only the ticked, active domains are offered and accepted.
        $this->actingAs($this->requester)->get(route('my-users.mailbox.create', $this->member))->assertSee('second.com')->assertDontSee('>hunario.com<', false)->assertDontSee('off.com');
        $this->actingAs($this->requester)->post(route('my-users.mailbox.store', $this->member), ['domain_id' => $this->domain->id, 'local_part' => 'blocked'])
            ->assertSessionHasErrors(['domain_id' => 'Choose one of the domains you may use.']);
        $this->actingAs($this->requester)->post(route('my-users.mailbox.store', $this->member), ['domain_id' => $off->id, 'local_part' => 'blocked'])
            ->assertSessionHasErrors('domain_id');
        $this->actingAs($this->requester)->post(route('account-requests.store'), [
            'name' => 'Bilal Ahmad', 'username' => 'bilal', 'email' => 'bilal@example.org', 'domain_id' => $this->domain->id, 'local_part' => 'bilal',
        ])->assertSessionHasErrors('domain_id');
        $this->actingAs($this->requester)->post(route('my-users.mailbox.store', $this->member), ['domain_id' => $other->id, 'local_part' => 'allowed'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['allowed@second.com'], AccountRequest::pluck('mailbox')->all());

        // "Only these" needs at least one domain; "All domains" opens them all again.
        $this->actingAs($this->admin, 'admin')->put(route('admin.users.requester-domains', $this->requester), ['scope' => 'some'])->assertSessionHasErrors('domain_ids');
        $this->actingAs($this->admin, 'admin')->put(route('admin.users.requester-domains', $this->requester), ['scope' => 'all', 'domain_ids' => [$other->id]])->assertSessionHas('success');
        $this->assertTrue($this->requester->refresh()->requester_all_domains);
        $this->assertSame(0, $this->requester->requesterDomains()->count());
        $this->actingAs($this->requester)->get(route('account-requests.create'))->assertSee('hunario.com')->assertSee('second.com');
    }

    public function test_users_cannot_move_users_or_change_their_domains(): void
    {
        $this->actingAs($this->requester)->patch(route('admin.users.requester', $this->member), ['requester_id' => ''])->assertRedirect(route('admin.login'));
        $this->actingAs($this->requester)->put(route('admin.users.requester-domains', $this->requester), ['scope' => 'some', 'domain_ids' => [$this->domain->id]])->assertRedirect(route('admin.login'));
        $this->assertTrue($this->requester->fresh()->requester_all_domains);

        $this->assertSame($this->requester->id, $this->member->fresh()->requester_id);
    }
}
