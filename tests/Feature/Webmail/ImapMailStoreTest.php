<?php

namespace Tests\Feature\Webmail;

use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\User;
use App\Services\Webmail\ComposedMail;
use App\Services\Webmail\FolderInfo;
use App\Services\Webmail\MailSender;
use App\Services\Webmail\MailStore;
use App\Services\Webmail\MailStoreFactory;
use App\Services\Webmail\SearchCriteria;
use App\Services\Webmail\WebmailException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Tests\TestCase;

/**
 * The real IMAP and SMTP code against a running test mail server (GreenMail:
 * IMAP over SSL on 127.0.0.1:3993, SMTP with STARTTLS on 127.0.0.1:3025, any
 * password accepted). Skipped when that server is not running.
 *
 *   java -Dgreenmail.setup.test.smtp -Dgreenmail.setup.test.imaps -Dgreenmail.auth.disabled \
 *        -Dgreenmail.hostname=127.0.0.1 -jar greenmail-standalone-2.1.18.jar
 */
class ImapMailStoreTest extends TestCase
{
    use RefreshDatabase;

    private EmailAccount $account;

    private MailStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $socket = @fsockopen('127.0.0.1', 3993, $errno, $errstr, 0.5);
        if ($socket === false || @fsockopen('127.0.0.1', 3025, $errno, $errstr, 0.5) === false) {
            $this->markTestSkipped('No test mail server (GreenMail) on 127.0.0.1:3993 and :3025.');
        }
        fclose($socket);

        config([
            'mailserver.connected' => true,
            'mailserver.imap_master.user' => '',
            'mailserver.imap_master.password' => 'test',
            'webmail.imap.host' => '127.0.0.1',
            'webmail.imap.port' => 3993,
            'webmail.imap.encryption' => 'ssl',
            'webmail.smtp.host' => '127.0.0.1',
            'webmail.smtp.port' => 3025,
        ]);

        // A new mailbox name on every run: the test server keeps mail while it runs.
        $domain = Domain::factory()->create(['name' => 'example.test']);
        $this->account = EmailAccount::factory()->create([
            'user_id' => User::factory()->create(['name' => 'Usman Test', 'daily_send_limit' => 100])->id,
            'domain_id' => $domain->id,
            'local_part' => 'it'.Str::lower(Str::random(10)),
        ]);
        $this->store = app(MailStoreFactory::class)->open($this->account);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $this->store->close();
        }

        parent::tearDown();
    }

    private function send(array $to, string $subject, string $html, array $extra = []): void
    {
        app(MailSender::class)->send(new ComposedMail(
            from: $this->account,
            to: array_map(fn ($a) => new Address($a), $to),
            cc: [],
            bcc: array_map(fn ($a) => new Address($a), $extra['bcc'] ?? []),
            subject: $subject,
            html: $html,
            uploads: $extra['uploads'] ?? [],
            inReplyTo: $extra['inReplyTo'] ?? null,
            references: $extra['references'] ?? [],
            quoteHtml: $extra['quote'] ?? null,
        ), $this->store);
    }

    public function test_standard_folders_exist(): void
    {
        $roles = array_map(fn (FolderInfo $f) => $f->role, $this->store->folders());

        $this->assertSame(FolderInfo::ROLES, array_values(array_filter($roles)));
    }

    public function test_send_receive_read_and_attachments(): void
    {
        $pixel = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';
        $this->send([$this->account->email], 'Report ünïcode', '<p>Hello <b>team</b></p><p><img src="data:image/png;base64,'.$pixel.'"></p>', [
            'bcc' => ['hidden@example.test'],
            'uploads' => [UploadedFile::fake()->createWithContent('notes.txt', 'line one')],
        ]);

        $inbox = $this->store->messages('INBOX', 1, 25);
        $this->assertSame(1, $inbox->total);
        $row = $inbox->messages[0];
        $this->assertSame('Report ünïcode', $row->subject);
        $this->assertSame('Usman Test', $row->fromName);
        $this->assertStringContainsString('Hello team', $row->preview);
        $this->assertTrue($row->hasAttachments);
        $this->assertFalse($row->seen);

        $message = $this->store->message('INBOX', $row->uid);
        $this->assertTrue($message->seen);
        $this->assertStringContainsString('<b>team</b>', (string) $message->html);
        $this->assertCount(1, $message->inlineImages, 'the pasted picture arrives as an inline image');
        $this->assertSame(['notes.txt'], array_map(fn ($a) => $a->filename, $message->fileAttachments()));
        $file = $message->fileAttachments()[0];
        $this->assertSame('line one', $this->store->attachment('INBOX', $row->uid, $file->index)['contents']);
        $this->assertSame([], $message->bcc, 'Bcc is not in the delivered message');

        // Copy in Sent, with the Bcc recipient.
        $sent = $this->store->messages($this->store->rolePath(FolderInfo::ROLE_SENT), 1, 25);
        $this->assertSame(1, $sent->total);
        $copy = $this->store->message($sent->messages[0]->folder, $sent->messages[0]->uid);
        $this->assertSame('hidden@example.test', $copy->bcc[0]['email'] ?? null);
        $this->assertSame($message->messageId, $copy->messageId);
    }

    public function test_flags_moves_search_and_delete(): void
    {
        $this->send([$this->account->email], 'Invoice March', '<p>Amount due: 500</p>');
        $this->send([$this->account->email], 'Lunch plans', '<p>Biryani today?</p>');

        $uids = array_map(fn ($m) => $m->uid, $this->store->messages('INBOX', 1, 25)->messages);
        $this->assertCount(2, $uids);

        $this->assertSame(['Invoice March'], array_map(
            fn ($m) => $m->subject,
            $this->store->messages('INBOX', 1, 25, new SearchCriteria(text: 'Amount due'))->messages
        ));
        $this->assertSame(2, $this->store->messages('INBOX', 1, 25, new SearchCriteria(from: 'Usman', since: now()->subDay(), until: now()))->total);

        $invoice = $this->store->messages('INBOX', 1, 25, new SearchCriteria(subject: 'Invoice'))->messages[0];
        $this->store->setFlagged('INBOX', [$invoice->uid], true);
        $starred = $this->store->messagesAcross(['INBOX'], new SearchCriteria(flaggedOnly: true), 1, 25);
        $this->assertSame(['Invoice March'], array_map(fn ($m) => $m->subject, $starred->messages));

        $archive = $this->store->rolePath(FolderInfo::ROLE_ARCHIVE);
        $this->store->move('INBOX', [$invoice->uid], $archive);
        $this->assertSame(1, $this->store->messages('INBOX', 1, 25)->total);
        $this->assertSame(1, $this->store->messages($archive, 1, 25)->total);

        $trash = $this->store->rolePath(FolderInfo::ROLE_TRASH);
        $archived = $this->store->messages($archive, 1, 25)->messages[0];
        $this->store->move($archive, [$archived->uid], $trash);
        $this->store->delete($trash, [$this->store->messages($trash, 1, 25)->messages[0]->uid]);
        $this->assertSame(0, $this->store->messages($trash, 1, 25)->total);

        $status = $this->store->inboxStatus();
        $this->assertSame(1, $status['unseen']);
        $this->assertSame('Lunch plans', $status['latest']?->subject);
    }

    public function test_reply_conversation_and_drafts(): void
    {
        $this->send([$this->account->email], 'Project start', '<p>Shall we begin?</p>');
        $first = $this->store->message('INBOX', $this->store->messages('INBOX', 1, 25)->messages[0]->uid);

        $this->send([$this->account->email], 'Re: Project start', '<p>Yes, Monday.</p>', [
            'inReplyTo' => $first->messageId,
            'references' => [$first->messageId],
            'quote' => '<blockquote>Shall we begin?</blockquote>',
        ]);

        $replyRow = $this->store->messages('INBOX', 1, 25, new SearchCriteria(subject: 'Re: Project'))->messages[0];
        $reply = $this->store->message('INBOX', $replyRow->uid);
        $this->assertSame($first->messageId, $reply->inReplyTo);
        $this->assertStringContainsString('Shall we begin?', (string) $reply->html);

        $thread = $this->store->conversation($reply);
        $this->assertContains('Project start', array_map(fn ($m) => $m->subject, $thread));

        // Drafts: saving again replaces the older version.
        $sender = app(MailSender::class);
        $draft = new ComposedMail($this->account, [new Address('friend@example.test')], [], [], 'Draft one', '<p>Not finished</p>', source: 'reply;INBOX;'.$replyRow->uid);
        $uid = $sender->saveDraft($draft, $this->store);
        $this->assertNotNull($uid);
        $uid2 = $sender->saveDraft($draft, $this->store, $uid);
        $drafts = $this->store->messages($this->store->rolePath(FolderInfo::ROLE_DRAFTS), 1, 25);
        $this->assertSame(1, $drafts->total);
        $this->assertSame($uid2, $drafts->messages[0]->uid);
        $this->assertTrue($drafts->messages[0]->draft);
        $saved = $this->store->message($this->store->rolePath(FolderInfo::ROLE_DRAFTS), $uid2);
        $this->assertSame('reply;INBOX;'.$replyRow->uid, $saved->webmailSource);
    }

    public function test_custom_folders(): void
    {
        $this->store->createFolder('Clients 2026');
        $paths = array_map(fn (FolderInfo $f) => $f->path, $this->store->folders());
        $this->assertContains('Clients 2026', $paths);

        $this->store->renameFolder('Clients 2026', 'Old clients');
        $this->assertContains('Old clients', array_map(fn (FolderInfo $f) => $f->path, $this->store->folders()));

        try {
            $this->store->createFolder('Old clients');
            $this->fail('A second folder with the same name was created.');
        } catch (WebmailException $e) {
            $this->assertStringContainsString('already exists', $e->getMessage());
        }

        try {
            $this->store->deleteFolder($this->store->rolePath(FolderInfo::ROLE_SENT));
            $this->fail('The Sent folder was deleted.');
        } catch (WebmailException $e) {
            $this->assertStringContainsString('cannot be renamed or deleted', $e->getMessage());
        }

        $this->store->deleteFolder('Old clients');
        $this->assertNotContains('Old clients', array_map(fn (FolderInfo $f) => $f->path, $this->store->folders()));
    }
}
