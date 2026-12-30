<?php

namespace Tests\Feature\Webmail;

use App\Models\ActivityLog;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Webmail\MailStoreFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeMailStore;
use Tests\Support\FakeWebmail;
use Tests\TestCase;

/**
 * My Users > Emails: a teacher whose role allows it reads the emails of their
 * own users, and changes nothing by doing so.
 */
class TeacherReadsMailTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private User $student;

    private EmailAccount $account;

    private FakeWebmail $webmail;

    private FakeMailStore $box;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mailserver.connected' => true, 'mailserver.imap_master.password' => 'secret', 'mail.from.address' => 'noreply@hunario.test', 'app.name' => 'Hunario']);
        $this->webmail = new FakeWebmail;
        $this->app->instance(MailStoreFactory::class, $this->webmail);

        Role::where('key', Role::TEACHER)->sole()->update(['permissions' => ['team.messages']]);
        $this->teacher = User::factory()->create(['name' => 'Ali Teacher', 'role' => User::ROLE_REQUESTER]);
        $this->student = User::factory()->create(['name' => 'Sara Khan']);
        $this->student->forceFill(['requester_id' => $this->teacher->id])->save();
        $this->account = $this->mailbox($this->student, 'sara');
        $this->box = $this->webmail->store($this->account);
        $this->actingAs($this->teacher);
    }

    private function mailbox(User $user, string $name, bool $active = true): EmailAccount
    {
        $domain = Domain::firstWhere('name', 'shop.test') ?? Domain::factory()->create(['name' => 'shop.test']);

        return EmailAccount::factory()->create(['user_id' => $user->id, 'domain_id' => $domain->id, 'local_part' => $name, 'email' => "{$name}@shop.test", 'is_active' => $active]);
    }

    /** @param array<string, mixed> $query */
    private function list(array $query = [], ?EmailAccount $account = null): string
    {
        return route('my-users.emails', [$this->student, ($account ?? $this->account)->id] + $query);
    }

    private function open(int $uid, string $folder = 'INBOX'): string
    {
        return route('my-users.emails.show', [$this->student, $this->account->id, $uid, 'folder' => $folder]);
    }

    public function test_received_replies_and_sent_emails_are_listed(): void
    {
        $this->box->add('INBOX', ['fromName' => 'Editor', 'subject' => 'Re: Guest post', 'inReplyTo' => 'pitch@shop.test', 'text' => 'Price is 50']);
        $this->box->add('INBOX', ['fromName' => 'Newsletter', 'subject' => 'Weekly news', 'seen' => true, 'answered' => true]);
        $this->box->add('Sent', ['fromEmail' => 'sara@shop.test', 'to' => [['name' => '', 'email' => 'editor@blog.test']], 'subject' => 'Guest post', 'seen' => true]);

        $this->get(route('my-users.emails', $this->student))->assertOk()
            ->assertSeeInOrder(['Received', 'Replies', 'Sent', 'Archive', 'Spam'])->assertDontSee('Drafts <span', false)->assertDontSee('Trash <span', false)
            ->assertSee('sara@shop.test')->assertSee('Weekly news')->assertSee('Price is 50')->assertSee('Not opened yet')->assertSee('Answered')
            ->assertDontSee('To: editor@blog.test');
        $this->get($this->list(['replies' => 1]))->assertSee('Re: Guest post')->assertDontSee('Weekly news');
        $this->get($this->list(['folder' => 'Sent']))->assertSee('To: editor@blog.test')->assertSee('Guest post')->assertDontSee('Weekly news');
        $this->get($this->list(['q' => 'weekly']))->assertSee('Weekly news')->assertDontSee('Price is 50')->assertSee('1 found for', false);
    }

    public function test_an_email_opens_without_a_trace_for_its_owner(): void
    {
        $uid = $this->box->add('INBOX', ['fromName' => 'Editor', 'fromEmail' => 'editor@blog.test', 'subject' => 'Re: Guest post', 'inReplyTo' => 'pitch@shop.test',
            'html' => '<p onclick="x()">Price is <b>50</b></p><script>alert(1)</script>',
            'attachments' => [['filename' => 'rates.html', 'contentType' => 'text/html', 'contents' => '<script>x</script>']]]);
        $this->box->add('Sent', ['fromName' => 'Sara Khan', 'subject' => 'Guest post', 'messageId' => 'pitch@shop.test']);
        $before = $this->box->mail;

        $page = $this->get($this->open($uid))->assertOk()->assertSee('editor@blog.test')->assertSee('rates.html')->assertSee('Conversation (2 emails)')
            ->assertSee('Sara Khan has not opened this email yet')
            ->assertDontSee('Forward</a>', false)->assertDontSee('/mail/'.$this->account->id, false)->assertDontSee('name="action"', false);
        $frame = html_entity_decode((string) preg_replace('/.*srcdoc="([^"]*)".*/s', '$1', $page->getContent()));
        $this->assertStringContainsString('<b>50</b>', $frame);
        $this->assertStringNotContainsString('<script', $frame);

        $this->get(route('my-users.emails.attachment', [$this->student, $this->account->id, $uid, 0, 'folder' => 'INBOX', 'inline' => 1]))->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('Content-Disposition', 'attachment; filename=rates.html');

        $this->assertEquals($before, $this->box->mail, 'still unread, nothing moved');
    }

    public function test_a_sent_email_shows_whether_it_was_delivered(): void
    {
        $uid = $this->box->add('Sent', ['subject' => 'Guest post', 'messageId' => 'pitch@shop.test']);
        EmailLog::create(['email_account_id' => $this->account->id, 'direction' => 'out', 'message_id' => 'pitch@shop.test', 'from_email' => 'sara@shop.test',
            'to_email' => 'editor@blog.test', 'status' => EmailLog::STATUS_BOUNCED, 'smtp_response' => '550 No such user']);

        $this->get($this->open($uid, 'Sent'))->assertOk()->assertSee('Delivery')->assertSee('550 No such user');
    }

    public function test_emails_of_the_panel_itself_stay_closed(): void
    {
        // They carry new passwords and login links.
        $uid = $this->box->add('INBOX', ['fromName' => 'Hunario', 'fromEmail' => 'NoReply@hunario.test', 'subject' => 'Your new password', 'text' => 'Password: s3cret',
            'messageId' => 'panel@hunario.test', 'attachments' => [['filename' => 'login.txt', 'contentType' => 'text/plain', 'contents' => 's3cret']]]);
        $answer = $this->box->add('Sent', ['subject' => 'Question', 'inReplyTo' => 'panel@hunario.test']);

        $this->get($this->list())->assertOk()->assertSee('Not shown: emails from Hunario itself')->assertDontSee('s3cret')->assertDontSee('Your new password')->assertDontSee('/message/'.$uid, false);
        $this->get($this->list(['q' => 's3cret']))->assertOk()->assertSee('No emails match this search.');
        $this->get($this->open($uid))->assertRedirect($this->list())->assertSessionHas('error');
        $this->get(route('my-users.emails.attachment', [$this->student, $this->account->id, $uid, 0]))->assertNotFound();
        $this->get($this->open($answer, 'Sent'))->assertOk()->assertDontSee('Your new password');
    }

    public function test_drafts_and_trash_stay_closed(): void
    {
        foreach (['Drafts', 'Trash'] as $folder) {
            $uid = $this->box->add($folder, ['subject' => 'Private '.$folder, 'attachments' => [['filename' => 'a.txt', 'contentType' => 'text/plain', 'contents' => 'x']]]);
            $this->get($this->list(['folder' => $folder]))->assertOk()->assertSee('not shown here')->assertDontSee('Private '.$folder);
            $this->get($this->open($uid, $folder))->assertRedirect();
            $this->get(route('my-users.emails.attachment', [$this->student, $this->account->id, $uid, 0, 'folder' => $folder]))->assertNotFound();
        }
    }

    public function test_only_mailboxes_of_their_own_users_open(): void
    {
        $uid = $this->box->add('INBOX', []);
        $stranger = User::factory()->create();
        $theirs = $this->mailbox($stranger, 'stranger');
        $mine = $this->mailbox($this->teacher, 'teacher');

        foreach ([[$stranger, $theirs], [$this->student, $theirs], [$this->student, $mine], [$stranger, $this->account], [$this->teacher, $mine]] as [$user, $account]) {
            $this->get(route('my-users.emails', [$user, $account->id]))->assertNotFound();
            $this->get(route('my-users.emails.show', [$user, $account->id, $uid]))->assertNotFound();
            $this->get(route('my-users.emails.attachment', [$user, $account->id, $uid, 0]))->assertNotFound();
        }

        // Without the permission, and for the student.
        Role::where('key', Role::TEACHER)->sole()->update(['permissions' => array_values(array_diff(Role::permissionNames(), ['team.messages']))]);
        foreach ([$this->teacher->fresh(), $this->student] as $user) {
            foreach ([$this->list(), $this->open($uid), route('my-users.emails.attachment', [$this->student, $this->account->id, $uid, 0])] as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }
        $this->actingAs($this->teacher->fresh())->get(route('my-users.show', $this->student))->assertOk()->assertDontSee('/emails', false);
    }

    public function test_the_admin_sees_who_read_which_mailbox(): void
    {
        $uid = $this->box->add('INBOX', []);
        $this->get($this->list())->assertOk();
        $this->get($this->open($uid))->assertOk();
        $this->get($this->list(['folder' => 'Sent']))->assertOk();

        $log = ActivityLog::where('action', 'mailbox.read')->sole();
        $this->assertSame([$this->teacher->id, 'Read the mailbox sara@shop.test of Sara Khan'], [$log->user_id, $log->description]);
        $this->travel(61)->minutes();
        $this->get($this->list())->assertOk();
        $this->assertSame(2, ActivityLog::where('action', 'mailbox.read')->count());
    }

    public function test_several_none_disabled_and_unreachable_mailboxes(): void
    {
        $off = $this->mailbox($this->student, 'archive', false);
        $this->get(route('my-users.emails', $this->student))->assertOk()->assertSeeInOrder(['archive@shop.test (off)', 'sara@shop.test'])->assertSee('Received');
        $this->get($this->list([], $off))->assertOk()->assertSee('This mailbox is disabled by the administrator.');

        $this->box->failWith = 'The mail server (IMAP) did not answer.';
        $this->get($this->list())->assertOk()->assertSee('did not answer')->assertSee('Try again');
        $this->get($this->open(1))->assertRedirect($this->list());

        $this->student->emailAccounts()->delete();
        $this->get(route('my-users.emails', $this->student))->assertOk()->assertSee('has no mailbox yet');
    }
}
