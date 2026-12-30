<?php

namespace Tests\Support;

use App\Services\Webmail\FolderInfo;
use App\Services\Webmail\MailAttachment;
use App\Services\Webmail\MailMessage;
use App\Services\Webmail\MailStore;
use App\Services\Webmail\MessagePage;
use App\Services\Webmail\MessageSummary;
use App\Services\Webmail\SearchCriteria;
use App\Services\Webmail\WebmailException;
use Illuminate\Support\Carbon;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Message as ParsedMessage;

/**
 * An in-memory mailbox for feature tests (the real one is tested against a
 * test mail server in ImapMailStoreTest).
 */
class FakeMailStore implements MailStore
{
    /** @var array<string, ?string> path => role */
    public array $folderRoles = [
        'INBOX' => FolderInfo::ROLE_INBOX,
        'Drafts' => FolderInfo::ROLE_DRAFTS,
        'Sent' => FolderInfo::ROLE_SENT,
        'Archive' => FolderInfo::ROLE_ARCHIVE,
        'Spam' => FolderInfo::ROLE_SPAM,
        'Trash' => FolderInfo::ROLE_TRASH,
    ];

    /** @var array<string, array<int, array<string, mixed>>> path => uid => message */
    public array $mail = [];

    /** @var array<string, string> path#uid => raw message, for appended mail */
    public array $raws = [];

    private int $nextUid = 1;

    /** When set, every call fails with this (mail server down). */
    public ?string $failWith = null;

    public function __construct()
    {
        foreach (array_keys($this->folderRoles) as $path) {
            $this->mail[$path] = [];
        }
    }

    /**
     * Puts a message in a folder and returns its UID.
     *
     * @param  array<string, mixed>  $message
     */
    public function add(string $folder, array $message): int
    {
        $uid = $this->nextUid++;
        $this->mail[$folder][$uid] = array_merge([
            'fromName' => 'Sender', 'fromEmail' => 'sender@example.test', 'to' => [], 'cc' => [], 'bcc' => [],
            'replyTo' => [], 'subject' => 'Hello', 'html' => null, 'text' => 'Hello there', 'date' => Carbon::now(),
            'messageId' => 'm'.$uid.'@example.test', 'inReplyTo' => null, 'references' => [],
            'attachments' => [], 'seen' => false, 'flagged' => false, 'answered' => false, 'draft' => false,
            'webmailSource' => null,
        ], $message);

        return $uid;
    }

    /** @return array<string, mixed>|null */
    public function find(string $folder, int $uid): ?array
    {
        return $this->mail[$folder][$uid] ?? null;
    }

    public function folders(): array
    {
        $this->fail();
        $list = [];
        foreach ($this->folderRoles as $path => $role) {
            $unread = count(array_filter($this->mail[$path] ?? [], fn ($m) => ! $m['seen']));
            $list[] = new FolderInfo($path, $path === 'INBOX' ? 'Inbox' : $path, $role, count($this->mail[$path] ?? []), $unread);
        }

        return $list;
    }

    public function rolePath(string $role): string
    {
        return (string) array_search($role, $this->folderRoles, true);
    }

    public function messages(string $folder, int $page, int $perPage, ?SearchCriteria $search = null): MessagePage
    {
        $this->fail();
        $this->folder($folder);
        $rows = $this->matching([$folder], $search);

        return new MessagePage(array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $page, $perPage);
    }

    public function messagesAcross(array $folders, SearchCriteria $search, int $page, int $perPage): MessagePage
    {
        $this->fail();
        $rows = $this->matching($folders, $search);

        return new MessagePage(array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $page, $perPage);
    }

    public function message(string $folder, int $uid, bool $markSeen = true): MailMessage
    {
        $this->fail();
        $m = $this->get($folder, $uid);
        if ($markSeen) {
            $this->mail[$folder][$uid]['seen'] = true;
        }

        $attachments = [];
        foreach ($m['attachments'] as $i => $a) {
            $attachments[] = new MailAttachment($i, $a['filename'], $a['contentType'], strlen($a['contents']));
        }

        return new MailMessage(
            $folder, $uid, $m['fromName'], $m['fromEmail'], $m['to'], $m['cc'], $m['bcc'], $m['replyTo'],
            $m['subject'], $m['date'], $m['messageId'], $m['inReplyTo'], $m['references'], $m['html'], $m['text'],
            $attachments, [], $markSeen || $m['seen'], $m['flagged'], $m['answered'], $m['draft'], $m['webmailSource'],
        );
    }

    public function attachment(string $folder, int $uid, int $index): array
    {
        $this->fail();

        return $this->get($folder, $uid)['attachments'][$index]
            ?? throw new WebmailException('This attachment does not exist.');
    }

    public function raw(string $folder, int $uid): string
    {
        $this->get($folder, $uid);

        return $this->raws[$folder.'#'.$uid] ?? '';
    }

    public function setSeen(string $folder, array $uids, bool $seen): void
    {
        $this->setFlag($folder, $uids, 'seen', $seen);
    }

    public function setFlagged(string $folder, array $uids, bool $flagged): void
    {
        $this->setFlag($folder, $uids, 'flagged', $flagged);
    }

    public function setAnswered(string $folder, array $uids): void
    {
        $this->setFlag($folder, $uids, 'answered', true);
    }

    public function move(string $folder, array $uids, string $target): void
    {
        $this->fail();
        $this->folder($target);
        foreach ($uids as $uid) {
            $m = $this->get($folder, $uid);
            unset($this->mail[$folder][$uid]);
            $this->mail[$target][$this->nextUid++] = $m;
        }
    }

    public function delete(string $folder, array $uids): void
    {
        $this->fail();
        foreach ($uids as $uid) {
            unset($this->mail[$folder][$uid]);
        }
    }

    public function append(string $folder, string $raw, array $flags = []): ?int
    {
        $this->fail();
        $this->folder($folder);
        $parsed = ParsedMessage::from($raw, false);

        $addresses = function (string $name) use ($parsed): array {
            $header = $parsed->getHeader($name);

            return $header instanceof AddressHeader
                ? array_map(fn ($a) => ['name' => (string) $a->getName(), 'email' => (string) $a->getEmail()], $header->getAddresses())
                : [];
        };
        $from = $addresses('From')[0] ?? ['name' => '', 'email' => ''];

        $attachments = [];
        foreach ($parsed->getAllAttachmentParts() as $part) {
            $attachments[] = [
                'filename' => (string) $part->getFilename(),
                'contentType' => (string) $part->getContentType(),
                'contents' => (string) $part->getContent(),
            ];
        }

        $uid = $this->add($folder, [
            'fromName' => $from['name'], 'fromEmail' => $from['email'],
            'to' => $addresses('To'), 'cc' => $addresses('Cc'), 'bcc' => $addresses('Bcc'),
            'subject' => (string) $parsed->getSubject(),
            'html' => $parsed->getHtmlContent(), 'text' => $parsed->getTextContent(),
            'messageId' => trim((string) $parsed->getHeaderValue('Message-ID'), '<>'),
            'inReplyTo' => ($r = $parsed->getHeaderValue('In-Reply-To')) ? trim($r, '<>') : null,
            'attachments' => $attachments,
            'seen' => in_array('\\Seen', $flags, true),
            'draft' => in_array('\\Draft', $flags, true),
            'webmailSource' => $parsed->getHeaderValue('X-Webmail-Source'),
        ]);
        $this->raws[$folder.'#'.$uid] = $raw;

        return $uid;
    }

    public function conversation(MailMessage $message, int $limit = 20): array
    {
        $ids = array_filter(array_merge($message->references, [$message->inReplyTo]));
        $rows = [];
        foreach ($this->mail as $folder => $messages) {
            foreach ($messages as $uid => $m) {
                if (($folder !== $message->folder || $uid !== $message->uid)
                    && (in_array($m['messageId'], $ids, true) || $m['inReplyTo'] === $message->messageId)) {
                    $rows[] = $this->summary($folder, $uid, $m);
                }
            }
        }

        return $rows;
    }

    public function createFolder(string $name): void
    {
        $this->fail();
        if (array_key_exists($name, $this->folderRoles)) {
            throw new WebmailException('A folder with this name already exists.');
        }
        $this->folderRoles[$name] = null;
        $this->mail[$name] = [];
    }

    public function renameFolder(string $path, string $name): void
    {
        $this->fail();
        $this->custom($path);
        $roles = [];
        foreach ($this->folderRoles as $p => $role) {
            $roles[$p === $path ? $name : $p] = $role;
        }
        $this->folderRoles = $roles;
        $this->mail[$name] = $this->mail[$path];
        unset($this->mail[$path]);
    }

    public function deleteFolder(string $path): void
    {
        $this->fail();
        $this->custom($path);
        unset($this->folderRoles[$path], $this->mail[$path]);
    }

    public function inboxStatus(): array
    {
        $this->fail();
        $unseen = array_filter($this->mail['INBOX'], fn ($m) => ! $m['seen']);
        krsort($unseen);
        $latestUid = array_key_first($unseen);

        return [
            'unseen' => count($unseen),
            'uidnext' => $this->nextUid,
            'latest' => $latestUid === null ? null : $this->summary('INBOX', $latestUid, $unseen[$latestUid]),
        ];
    }

    public function recentHeaders(string $folder, \DateTimeInterface $since, int $limit = 500): array
    {
        $this->fail();
        $rows = [];
        foreach ($this->mail[$folder] ?? [] as $uid => $m) {
            if ($m['date'] < $since) {
                continue;
            }
            $rows[] = [
                'uid' => $uid,
                'fromEmail' => strtolower($m['fromEmail']),
                'subject' => (string) $m['subject'],
                'date' => $m['date'],
                'messageId' => (string) $m['messageId'],
                'inReplyTo' => array_values(array_filter([(string) $m['inReplyTo']])),
                'references' => $m['references'],
                'auto' => (bool) ($m['auto'] ?? false),
            ];
        }

        return array_slice($rows, -$limit);
    }

    public function close(): void {}

    // ----------------------------------------------------------------------

    private function fail(): void
    {
        if ($this->failWith !== null) {
            throw new WebmailException($this->failWith);
        }
    }

    private function folder(string $path): void
    {
        if (! array_key_exists($path, $this->mail)) {
            throw new WebmailException('This folder does not exist (any more).');
        }
    }

    private function custom(string $path): void
    {
        $this->folder($path);
        if ($this->folderRoles[$path] !== null) {
            throw new WebmailException('Inbox, Sent, Drafts, Archive, Spam and Trash cannot be renamed or deleted.');
        }
    }

    /** @return array<string, mixed> */
    private function get(string $folder, int $uid): array
    {
        $this->folder($folder);

        return $this->mail[$folder][$uid] ?? throw new WebmailException('This email does not exist any more (moved or deleted).');
    }

    private function setFlag(string $folder, array $uids, string $flag, bool $value): void
    {
        $this->fail();
        foreach ($uids as $uid) {
            $this->get($folder, $uid);
            $this->mail[$folder][$uid][$flag] = $value;
        }
    }

    /** @return list<MessageSummary> newest first */
    private function matching(array $folders, ?SearchCriteria $search): array
    {
        $rows = [];
        foreach ($folders as $folder) {
            foreach ($this->mail[$folder] ?? [] as $uid => $m) {
                $content = strip_tags((string) ($m['html'] ?? '')).' '.$m['text'];
                $ok = $search === null || (
                    ($search->text === '' || stripos($m['subject'].' '.$m['fromName'].' '.$m['fromEmail'].' '.$content, $search->text) !== false)
                    && ($search->from === '' || stripos($m['fromName'].' '.$m['fromEmail'], $search->from) !== false)
                    && ($search->subject === '' || stripos($m['subject'], $search->subject) !== false)
                    && ($search->body === '' || stripos($content, $search->body) !== false)
                    && (! $search->flaggedOnly || $m['flagged'])
                    && (! $search->unreadOnly || ! $m['seen'])
                    && (! $search->repliesOnly || $m['inReplyTo'] !== null)
                    && ($search->notFrom === '' || stripos($m['fromEmail'], $search->notFrom) === false)
                    && ($search->since === null || $m['date'] >= $search->since)
                    && ($search->until === null || $m['date'] < $search->until->copy()->addDay())
                );
                if ($ok) {
                    $rows[] = $this->summary($folder, $uid, $m);
                }
            }
        }
        usort($rows, fn ($a, $b) => [$b->date, $b->uid] <=> [$a->date, $a->uid]);

        return $rows;
    }

    private function summary(string $folder, int $uid, array $m): MessageSummary
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($m['text'] ?: $m['html']))) ?? '');

        return new MessageSummary(
            $folder, $uid, $m['fromName'], $m['fromEmail'], $m['to'], $m['subject'], mb_substr($text, 0, 160),
            $m['date'], $m['seen'], $m['flagged'], $m['answered'], $m['draft'], $m['attachments'] !== [],
        );
    }
}
