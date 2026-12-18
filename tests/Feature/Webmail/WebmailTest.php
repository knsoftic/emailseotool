<?php

namespace Tests\Feature\Webmail;

use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\SmtpTransportFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\Support\FakeMailStore;
use Tests\Support\FakeWebmail;
use Tests\TestCase;

class WebmailTest extends TestCase
{
    use RefreshDatabase;

    private FakeWebmail $webmail;

    private User $user;

    private EmailAccount $account;

    private FakeMailStore $box;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mailserver.connected' => true, 'mailserver.imap_master.password' => 'secret']);

        $this->webmail = new FakeWebmail;
        $this->app->instance(MailStoreFactory::class, $this->webmail);
        $this->app->instance(SmtpTransportFactory::class, $this->webmail->transports());

        $this->user = User::factory()->create(['name' => 'Usman Ali', 'daily_send_limit' => 100]);
        $domain = Domain::factory()->create(['name' => 'shop.test']);
        $this->account = EmailAccount::factory()->create([
            'user_id' => $this->user->id, 'domain_id' => $domain->id, 'local_part' => 'usman', 'email' => 'usman@shop.test',
        ]);
        $this->box = $this->webmail->store($this->account);
    }

    private function url(string $path = ''): string
    {
        return '/mail/'.$this->account->id.$path;
    }

    public function test_guests_go_to_the_login(): void
    {
        $this->get('/mail')->assertRedirect(route('login'));
        $this->get($this->url())->assertRedirect(route('login'));
    }

    public function test_mail_opens_the_first_mailbox_or_says_there_is_none(): void
    {
        $this->actingAs($this->user)->get('/mail')->assertRedirect(route('mail.index', $this->account->id));

        $other = User::factory()->create();
        $this->actingAs($other)->get('/mail')->assertOk()->assertSee('You have no mailbox yet');
    }

    public function test_other_users_mailboxes_are_not_found(): void
    {
        $other = User::factory()->create();
        $this->actingAs($other);

        $this->get($this->url())->assertNotFound();
        $this->get($this->url('/message/1'))->assertNotFound();
        $this->get($this->url('/message/1/attachment/0'))->assertNotFound();
        $this->get($this->url('/compose'))->assertNotFound();
        $this->post($this->url('/messages'), ['folder' => 'INBOX', 'uids' => [1], 'action' => 'delete'])->assertNotFound();
        $this->post($this->url('/folders'), ['name' => 'X'])->assertNotFound();
    }

    public function test_without_a_connected_mail_server_the_page_says_so(): void
    {
        config(['mailserver.connected' => false]);

        $this->actingAs($this->user)->get($this->url())
            ->assertOk()
            ->assertSee('The webmail opens once the mail server is connected');
    }

    public function test_inbox_lists_messages_with_sender_subject_preview_and_attachment(): void
    {
        $this->box->add('INBOX', ['fromName' => 'Ayesha Khan', 'subject' => 'Q4 report', 'text' => 'Numbers inside',
            'attachments' => [['filename' => 'q4.csv', 'contentType' => 'text/csv', 'contents' => 'a,b']]]);
        $this->box->add('INBOX', ['fromName' => 'Shop', 'subject' => 'Order shipped', 'seen' => true]);

        $this->actingAs($this->user)->get($this->url())
            ->assertOk()
            ->assertSeeInOrder(['Shop', 'Order shipped', 'Ayesha Khan', 'Q4 report', 'Numbers inside'])
            ->assertSee('Has attachments')
            ->assertSee('1–2 of 2');
    }

    public function test_reading_shows_the_cleaned_email_and_marks_it_read(): void
    {
        $uid = $this->box->add('INBOX', [
            'fromName' => 'Ayesha', 'subject' => 'Hi',
            'html' => '<p onclick="steal()">Hello <b>team</b></p><script>alert(1)</script><img src="https://track.test/p.png">',
            'attachments' => [['filename' => 'q4.csv', 'contentType' => 'text/csv', 'contents' => 'a,b']],
        ]);

        $response = $this->actingAs($this->user)->get($this->url('/message/'.$uid.'?folder=INBOX'))->assertOk();

        $frame = html_entity_decode((string) preg_replace('/.*srcdoc="([^"]*)".*/s', '$1', $response->getContent()));
        $this->assertStringContainsString('<b>team</b>', $frame);
        $this->assertStringNotContainsString('<script', $frame);
        $this->assertStringNotContainsString('onclick', $frame);
        $this->assertStringContainsString('img-src data:;', $frame, 'pictures from the internet are blocked');
        $response->assertSee('Show pictures')->assertSee('q4.csv')->assertSee('Reply')->assertSee('Forward');
        $this->assertTrue($this->box->find('INBOX', $uid)['seen']);

        $withImages = $this->get($this->url('/message/'.$uid.'?folder=INBOX&images=1'))->getContent();
        $this->assertStringContainsString('img-src data: https: http:', html_entity_decode($withImages));
    }

    public function test_attachments_download_safely(): void
    {
        $uid = $this->box->add('INBOX', ['attachments' => [
            ['filename' => 'page.html', 'contentType' => 'text/html', 'contents' => '<script>x</script>'],
            ['filename' => 'photo.png', 'contentType' => 'image/png', 'contents' => 'PNGDATA'],
        ]]);

        $this->actingAs($this->user)->get($this->url("/message/{$uid}/attachment/0?folder=INBOX"))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'attachment; filename=page.html');

        $this->get($this->url("/message/{$uid}/attachment/1?folder=INBOX&inline=1"))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename=photo.png');

        $this->get($this->url("/message/{$uid}/attachment/5?folder=INBOX"))->assertNotFound();
    }

    public function test_sent_emails_show_their_delivery_from_the_mail_log(): void
    {
        $uid = $this->box->add('Sent', ['fromEmail' => 'usman@shop.test', 'messageId' => 'abc@shop.test', 'seen' => true]);
        EmailLog::create([
            'email_account_id' => $this->account->id, 'queue_id' => 'Q1', 'direction' => EmailLog::DIRECTION_OUT,
            'message_id' => 'abc@shop.test', 'from_email' => 'usman@shop.test', 'to_email' => 'friend@example.test',
            'subject' => 'Hello', 'status' => EmailLog::STATUS_BOUNCED, 'smtp_response' => '550 5.1.1 User unknown',
        ]);

        $this->actingAs($this->user)->get($this->url("/message/{$uid}?folder=Sent"))
            ->assertOk()
            ->assertSee('friend@example.test')
            ->assertSee('Bounced')
            ->assertSee('550 5.1.1 User unknown');
    }

    public function test_message_actions(): void
    {
        $a = $this->box->add('INBOX', ['subject' => 'One']);
        $b = $this->box->add('INBOX', ['subject' => 'Two']);
        $this->actingAs($this->user);

        $this->post($this->url('/messages'), ['folder' => 'INBOX', 'uids' => [$a], 'action' => 'star'])
            ->assertSessionHas('success', 'Starred.');
        $this->assertTrue($this->box->find('INBOX', $a)['flagged']);

        $this->post($this->url('/messages'), ['folder' => 'INBOX', 'uids' => [$a, $b], 'action' => 'read'])
            ->assertSessionHas('success', '2 emails marked as read.');

        $this->post($this->url('/messages'), ['folder' => 'INBOX', 'uids' => [$a], 'action' => 'archive'])
            ->assertSessionHas('success', '1 email archived.');
        $this->assertCount(1, $this->box->mail['Archive']);

        $this->post($this->url('/messages'), ['folder' => 'INBOX', 'uids' => [$b], 'action' => 'delete'])
            ->assertSessionHas('success', '1 email moved to Trash.');
        $trashUid = array_key_first($this->box->mail['Trash']);

        $this->post($this->url('/messages'), ['folder' => 'Trash', 'uids' => [$trashUid], 'action' => 'delete'])
            ->assertSessionHas('success', '1 email deleted for good.');
        $this->assertSame([], $this->box->mail['Trash']);

        // Starred view: emails of several folders at once.
        $archived = array_key_first($this->box->mail['Archive']);
        $this->post($this->url('/messages'), ['folder' => '@starred', 'items' => [$archived.':Archive'], 'action' => 'unstar'])
            ->assertSessionHas('success', 'Star removed.');
        $this->assertFalse($this->box->find('Archive', $archived)['flagged']);

        $this->post($this->url('/messages'), ['folder' => 'INBOX', 'action' => 'delete'])
            ->assertSessionHasErrors('uids');
    }

    public function test_mail_server_errors_are_shown_not_hidden(): void
    {
        $uid = $this->box->add('INBOX', []);
        $this->box->failWith = 'The mail server (IMAP) did not answer. Please try again in a minute.';

        $this->actingAs($this->user)->get($this->url())
            ->assertOk()->assertSee('The mail server (IMAP) did not answer.');

        $this->post($this->url('/messages'), ['folder' => 'INBOX', 'uids' => [$uid], 'action' => 'archive'])
            ->assertSessionHas('error', 'The mail server (IMAP) did not answer. Please try again in a minute.');
    }

    public function test_starred_and_search(): void
    {
        $this->box->add('INBOX', ['fromName' => 'Bilal', 'subject' => 'Meeting Monday', 'flagged' => true]);
        $this->box->add('Archive', ['fromName' => 'Sara', 'subject' => 'Invoice 7781', 'date' => Carbon::parse('2026-03-02')]);
        $this->box->add('Spam', ['fromName' => 'Spammer', 'subject' => 'Invoice prize', 'flagged' => true]);
        $this->actingAs($this->user);

        $this->get($this->url('?folder=@starred'))->assertOk()->assertSee('Meeting Monday')->assertDontSee('Invoice prize');
        $this->get($this->url('?folder=INBOX&q=invoice'))->assertOk()->assertSee('No emails match this search.');
        $this->get($this->url('?folder=INBOX&q=invoice&in=all'))->assertOk()->assertSee('Invoice 7781')->assertDontSee('Invoice prize');
        $this->get($this->url('?folder=Archive&from=sara&since=2026-03-01&until=2026-03-02'))->assertOk()->assertSee('Invoice 7781');
        $this->get($this->url('?folder=Archive&from=sara&since=2026-03-03'))->assertOk()->assertDontSee('Invoice 7781');
    }

    public function test_folders_can_be_created_renamed_and_deleted(): void
    {
        $this->actingAs($this->user);

        $this->post($this->url('/folders'), ['name' => 'Clients'])
            ->assertRedirect(route('mail.index', [$this->account->id, 'folder' => 'Clients']))
            ->assertSessionHas('success', 'Folder "Clients" created.');
        $this->put($this->url('/folders'), ['path' => 'Clients', 'name' => 'Partners'])
            ->assertSessionHas('success', 'Folder renamed to "Partners".');
        $this->post($this->url('/folders'), ['name' => 'Partners'])
            ->assertSessionHas('error', 'A folder with this name already exists.');
        $this->delete($this->url('/folders'), ['path' => 'Sent'])
            ->assertSessionHas('error', 'Inbox, Sent, Drafts, Archive, Spam and Trash cannot be renamed or deleted.');
        $this->delete($this->url('/folders'), ['path' => 'Partners'])
            ->assertSessionHas('success', 'Folder deleted with its emails.');
        $this->assertArrayNotHasKey('Partners', $this->box->mail);
    }

    public function test_reply_reply_all_and_forward_are_filled_in(): void
    {
        $uid = $this->box->add('INBOX', [
            'fromName' => 'Bilal', 'fromEmail' => 'bilal@partner.test', 'subject' => 'Contract',
            'to' => [['name' => '', 'email' => 'usman@shop.test'], ['name' => 'Ops', 'email' => 'ops@partner.test']],
            'cc' => [['name' => '', 'email' => 'boss@partner.test']],
            'text' => 'Can we sign on Monday?',
            'attachments' => [['filename' => 'contract.pdf', 'contentType' => 'application/pdf', 'contents' => '%PDF']],
        ]);
        $this->actingAs($this->user);

        $reply = $this->get($this->url("/compose?mode=reply&folder=INBOX&uid={$uid}"))->assertOk();
        $reply->assertSee('value="&quot;Bilal&quot; &lt;bilal@partner.test&gt;"', false)
            ->assertSee('value="Re: Contract"', false)
            ->assertSee('Can we sign on Monday?', false);
        $this->assertFalse($this->box->find('INBOX', $uid)['seen'], 'opening the editor does not mark it read');

        $all = $this->get($this->url("/compose?mode=replyall&folder=INBOX&uid={$uid}"))->getContent();
        $this->assertStringContainsString('&quot;Bilal&quot; &lt;bilal@partner.test&gt;, &quot;Ops&quot; &lt;ops@partner.test&gt;', $all);
        $this->assertStringContainsString('value="boss@partner.test"', $all);
        $this->assertStringNotContainsString('usman@shop.test&gt;, ', $all);

        $this->get($this->url("/compose?mode=forward&folder=INBOX&uid={$uid}"))
            ->assertOk()
            ->assertSee('value="Fwd: Contract"', false)
            ->assertSee('contract.pdf')
            ->assertSee('Forwarded message');
    }

    public function test_sending_goes_through_smtp_and_keeps_a_copy_in_sent(): void
    {
        $original = $this->box->add('INBOX', ['fromName' => 'Bilal', 'fromEmail' => 'bilal@partner.test', 'subject' => 'Contract', 'messageId' => 'orig@partner.test']);
        $this->actingAs($this->user);

        $this->post($this->url('/compose'), [
            'action' => 'send',
            'from' => $this->account->id,
            'to' => 'Bilal <bilal@partner.test>',
            'cc' => 'ops@partner.test',
            'bcc' => 'boss@shop.test',
            'subject' => 'Re: Contract',
            'body' => '<p>Yes, <b>Monday</b> works.</p><script>x</script>',
            'mode' => 'reply',
            'source_folder' => 'INBOX',
            'source_uid' => $original,
            'attachments' => [UploadedFile::fake()->createWithContent('notes.txt', 'hello')],
        ])->assertRedirect(route('mail.index', $this->account->id))
            ->assertSessionHas('success', 'Email sent. The mail server answered: 250 2.0.0 Ok: queued as 4ABC12');

        $this->assertCount(1, $this->webmail->transport->sent);
        $raw = $this->webmail->transport->sent[0]->toString();
        $this->assertStringContainsString('From: Usman Ali <usman@shop.test>', $raw);
        $this->assertStringContainsString('To: Bilal <bilal@partner.test>', $raw);
        $this->assertStringContainsString('Cc: ops@partner.test', $raw);
        $this->assertStringNotContainsString('boss@shop.test', $raw, 'Bcc is not in the sent email');
        $this->assertStringContainsString('In-Reply-To: <orig@partner.test>', $raw);
        $this->assertStringContainsString('notes.txt', $raw);
        $this->assertStringNotContainsString('<script', $raw);

        $sent = array_values($this->box->mail['Sent']);
        $this->assertCount(1, $sent);
        $this->assertSame('boss@shop.test', $sent[0]['bcc'][0]['email'], 'the Sent copy keeps the Bcc');
        $this->assertTrue($sent[0]['seen']);
        $this->assertTrue($this->box->find('INBOX', $original)['answered']);
    }

    public function test_a_refused_email_is_kept_in_drafts_with_the_server_answer(): void
    {
        $this->webmail->transport->refuse = '5.7.1 Daily sending limit reached for usman@shop.test';
        $this->actingAs($this->user);

        $response = $this->post($this->url('/compose'), [
            'action' => 'send', 'from' => $this->account->id, 'to' => 'friend@example.test',
            'subject' => 'Hello', 'body' => '<p>Hi</p>',
        ]);

        $draftUid = array_key_first($this->box->mail['Drafts']);
        $this->assertNotNull($draftUid);
        $response->assertRedirect(route('mail.compose', [$this->account->id, 'mode' => 'draft', 'folder' => 'Drafts', 'uid' => $draftUid]))
            ->assertSessionHas('error', 'The mail server refused the email, it was not sent: 5.7.1 Daily sending limit reached for usman@shop.test Your email is kept in Drafts.')
            ->assertSessionMissing('success');
        $this->assertSame([], $this->box->mail['Sent']);
    }

    public function test_drafts_are_saved_reopened_and_replaced(): void
    {
        $this->actingAs($this->user);

        $this->post($this->url('/compose'), [
            'action' => 'draft', 'from' => $this->account->id, 'to' => 'friend@example.test',
            'bcc' => 'hidden@example.test', 'subject' => 'Plan', 'body' => '<p>First idea</p>',
        ])->assertSessionHas('success', 'Draft saved.');
        $first = array_key_first($this->box->mail['Drafts']);
        $this->assertTrue($this->box->find('Drafts', $first)['draft']);

        $this->get($this->url("/compose?mode=draft&folder=Drafts&uid={$first}"))
            ->assertOk()
            ->assertSee('value="friend@example.test"', false)
            ->assertSee('value="hidden@example.test"', false)
            ->assertSee('value="Plan"', false)
            ->assertSee('First idea');

        // Opening a draft from the list goes to the editor.
        $this->get($this->url("/message/{$first}?folder=Drafts"))
            ->assertRedirect(route('mail.compose', [$this->account->id, 'mode' => 'draft', 'folder' => 'Drafts', 'uid' => $first]));

        $this->post($this->url('/compose'), [
            'action' => 'draft', 'from' => $this->account->id, 'to' => 'friend@example.test',
            'subject' => 'Plan v2', 'body' => '<p>Better idea</p>', 'draft_uid' => $first,
        ]);
        $this->assertCount(1, $this->box->mail['Drafts']);
        $this->assertSame('Plan v2', array_values($this->box->mail['Drafts'])[0]['subject']);

        // Sending the draft removes it from Drafts.
        $second = array_key_first($this->box->mail['Drafts']);
        $this->post($this->url('/compose'), [
            'action' => 'send', 'from' => $this->account->id, 'to' => 'friend@example.test',
            'subject' => 'Plan v2', 'body' => '<p>Better idea</p>', 'draft_uid' => $second,
        ])->assertSessionHas('success');
        $this->assertSame([], $this->box->mail['Drafts']);
    }

    public function test_compose_checks_addresses_files_and_limits(): void
    {
        $this->actingAs($this->user);
        $send = fn (array $data) => $this->post($this->url('/compose'), array_merge([
            'action' => 'send', 'from' => $this->account->id, 'to' => 'friend@example.test', 'subject' => 'S', 'body' => '<p>x</p>',
        ], $data));

        $send(['to' => 'friend@example.test, not-an-address'])->assertSessionHasErrors(['to' => 'Not a valid email address: not-an-address']);
        $send(['to' => ''])->assertSessionHasErrors(['to' => 'Add at least one recipient.']);
        $send(['attachments' => [UploadedFile::fake()->create('setup.exe', 10)]])->assertSessionHasErrors('attachments');

        $other = EmailAccount::factory()->create();
        $send(['from' => $other->id])->assertSessionHasErrors('from');

        $this->account->update(['smtp_enabled' => false]);
        $send([])->assertSessionHas('error', 'Sending is turned off for this mailbox (SMTP access). Please ask the administrator. Your email is kept in Drafts.');

        $this->account->update(['smtp_enabled' => true]);
        $this->user->update(['daily_send_limit' => 0]);
        $send([])->assertSessionHas('error', 'Sending email is turned off for this account. Your email is kept in Drafts.');

        $this->assertSame([], $this->webmail->transport->sent, 'nothing reached the mail server');
    }

    public function test_new_mail_check_returns_unread_counts(): void
    {
        $this->box->add('INBOX', ['fromName' => 'Sara', 'subject' => 'Invoice ready']);
        $this->box->add('INBOX', ['subject' => 'Old', 'seen' => true]);

        $this->actingAs($this->user)->getJson('/mail/unread')
            ->assertOk()
            ->assertJson([
                'available' => true,
                'total' => 1,
                'accounts' => [[
                    'id' => $this->account->id,
                    'email' => 'usman@shop.test',
                    'unseen' => 1,
                    'latest' => ['from' => 'Sara', 'subject' => 'Invoice ready'],
                ]],
            ]);

        config(['mailserver.connected' => false]);
        $this->getJson('/mail/unread')->assertOk()->assertJson(['available' => false, 'total' => 0]);
    }

    public function test_the_panel_links_to_the_webmail(): void
    {
        $this->actingAs($this->user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('mail.start'))
            ->assertSee(route('mail.index', $this->account->id))
            ->assertSee('data-unread-url="'.route('mail.unread').'"', false);
    }
}
