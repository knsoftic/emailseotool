<?php

namespace App\Services\Webmail;

use DirectoryTree\ImapEngine\Address;
use DirectoryTree\ImapEngine\Attachment;
use DirectoryTree\ImapEngine\BodyStructurePart;
use DirectoryTree\ImapEngine\Connection\Responses\Data\ListData;
use DirectoryTree\ImapEngine\Connection\Responses\Data\ResponseCodeData;
use DirectoryTree\ImapEngine\Connection\Tokens\Atom;
use DirectoryTree\ImapEngine\Enums\ImapFlag;
use DirectoryTree\ImapEngine\Enums\ImapSearchKey;
use DirectoryTree\ImapEngine\Exceptions\ImapCommandException;
use DirectoryTree\ImapEngine\Exceptions\ImapConnectionException;
use DirectoryTree\ImapEngine\Folder;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MessageInterface;
use DirectoryTree\ImapEngine\MessageQuery;
use DirectoryTree\ImapEngine\Support\Str as ImapStr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * A mailbox opened over IMAP (Dovecot on the mail server).
 *
 * The mail stays on the mail server: lists, searches and messages are read live,
 * nothing is copied into the database.
 */
class ImapMailStore implements MailStore
{
    /** Bytes of the text part read for the preview line of a list row. */
    private const PREVIEW_BYTES = 2048;

    /** Inline images larger than this (bytes) are shown as attachments instead. */
    private const INLINE_IMAGE_MAX = 3 * 1048576;

    private const ROLE_NAMES = [
        FolderInfo::ROLE_SENT => ['sent', 'sent items', 'sent messages', 'sent mail'],
        FolderInfo::ROLE_DRAFTS => ['drafts', 'draft'],
        FolderInfo::ROLE_SPAM => ['spam', 'junk', 'junk e-mail', 'junk email', 'bulk mail'],
        FolderInfo::ROLE_TRASH => ['trash', 'deleted items', 'deleted messages', 'bin'],
        FolderInfo::ROLE_ARCHIVE => ['archive', 'archives'],
    ];

    private const SPECIAL_USE = [
        '\\sent' => FolderInfo::ROLE_SENT,
        '\\drafts' => FolderInfo::ROLE_DRAFTS,
        '\\junk' => FolderInfo::ROLE_SPAM,
        '\\trash' => FolderInfo::ROLE_TRASH,
        '\\archive' => FolderInfo::ROLE_ARCHIVE,
    ];

    /** Created when the server has no folder for the role (Dovecot creates them itself). */
    private const DEFAULT_NAMES = [
        FolderInfo::ROLE_SENT => 'Sent',
        FolderInfo::ROLE_DRAFTS => 'Drafts',
        FolderInfo::ROLE_SPAM => 'Spam',
        FolderInfo::ROLE_TRASH => 'Trash',
        FolderInfo::ROLE_ARCHIVE => 'Archive',
    ];

    /** @var array<string, Folder>|null path => folder, in display order */
    private ?array $folders = null;

    /** @var array<string, string> role => path */
    private array $roles = [];

    /** @var array<string, array<int, mixed>> body structures of listed messages, for their previews */
    private array $structures = [];

    public function __construct(
        private readonly Mailbox $mailbox,
        private readonly int $crossFolderLimit = 200,
    ) {}

    // ---------------------------------------------------------------- folders

    public function folders(): array
    {
        $result = [];

        foreach ($this->loadFolders() as $path => $folder) {
            $status = $this->run(fn () => $folder->status());

            $result[] = new FolderInfo(
                path: $path,
                name: $folder->name(),
                role: array_search($path, $this->roles, true) ?: null,
                total: (int) ($status['MESSAGES'] ?? 0),
                unread: (int) ($status['UNSEEN'] ?? 0),
            );
        }

        return $result;
    }

    public function rolePath(string $role): string
    {
        $this->loadFolders();

        return $this->roles[$role] ?? throw new WebmailException('The mailbox has no '.$role.' folder.');
    }

    public function createFolder(string $name): void
    {
        $name = $this->validFolderName($name);

        $this->run(fn () => $this->mailbox->folders()->create($name));
        $this->folders = null;
    }

    public function renameFolder(string $path, string $name): void
    {
        $this->customFolder($path);
        $name = $this->validFolderName($name, $path);

        $this->run(fn () => $this->mailbox->connection()->rename($path, ImapStr::toImapUtf7($name)));
        $this->folders = null;
    }

    public function deleteFolder(string $path): void
    {
        $this->customFolder($path);

        $this->run(function () use ($path) {
            // A selected folder cannot always be deleted: select the Inbox first.
            $this->mailbox->inbox()->select(true);
            $this->mailbox->connection()->delete($path);
        });
        $this->folders = null;
    }

    // ---------------------------------------------------------------- lists

    public function messages(string $folder, int $page, int $perPage, ?SearchCriteria $search = null): MessagePage
    {
        $imapFolder = $this->folder($folder);

        return $this->run(function () use ($imapFolder, $page, $perPage, $search) {
            $uids = $this->matchingUids($imapFolder, $search);
            $total = count($uids);
            $page = max(1, min($page, max(1, (int) ceil($total / $perPage))));

            $slice = array_slice($uids, ($page - 1) * $perPage, $perPage);
            $summaries = $this->withPreviews($imapFolder, $this->summaries($imapFolder, $slice));

            return new MessagePage($summaries, $total, $page, $perPage);
        });
    }

    public function messagesAcross(array $folders, SearchCriteria $search, int $page, int $perPage): MessagePage
    {
        return $this->run(function () use ($folders, $search, $page, $perPage) {
            $perFolder = max(20, intdiv($this->crossFolderLimit, max(1, count($folders))));
            $all = [];
            $capped = false;

            foreach ($folders as $path) {
                $imapFolder = $this->folder($path);
                $uids = $this->matchingUids($imapFolder, $search);
                $capped = $capped || count($uids) > $perFolder;

                foreach ($this->summaries($imapFolder, array_slice($uids, 0, $perFolder)) as $summary) {
                    $all[] = $summary;
                }
            }

            usort($all, fn (MessageSummary $a, MessageSummary $b) => ($b->date?->getTimestamp() ?? 0) <=> ($a->date?->getTimestamp() ?? 0));

            $total = count($all);
            $page = max(1, min($page, max(1, (int) ceil($total / $perPage))));
            $slice = array_slice($all, ($page - 1) * $perPage, $perPage);

            // Previews only for the rows shown, folder by folder.
            $byFolder = [];
            foreach ($slice as $i => $summary) {
                $byFolder[$summary->folder][$i] = $summary;
            }
            foreach ($byFolder as $path => $items) {
                $withPreview = $this->withPreviews($this->folder($path), array_values($items));
                foreach (array_keys($items) as $n => $i) {
                    $slice[$i] = $withPreview[$n];
                }
            }

            return new MessagePage(array_values($slice), $total, $page, $perPage, $capped);
        });
    }

    public function conversation(MailMessage $message, int $limit = 20): array
    {
        $ancestors = array_slice(array_values(array_unique(array_filter(
            array_merge($message->references, [$message->inReplyTo])
        ))), -5);

        $this->loadFolders();

        return $this->run(function () use ($message, $ancestors, $limit) {
            $found = [];

            foreach ([FolderInfo::ROLE_INBOX, FolderInfo::ROLE_SENT, FolderInfo::ROLE_ARCHIVE] as $role) {
                $path = $this->roles[$role] ?? ($role === FolderInfo::ROLE_INBOX ? 'INBOX' : null);
                if ($path === null) {
                    continue;
                }
                $imapFolder = $this->folder($path);
                $uids = [];

                foreach ($ancestors as $id) {
                    $uids = array_merge($uids, $imapFolder->messages()->header('Message-ID', $id)->uids()->all());
                }
                if ($message->messageId !== '') {
                    $uids = array_merge(
                        $uids,
                        $imapFolder->messages()->header('In-Reply-To', $message->messageId)->uids()->all(),
                        $imapFolder->messages()->header('References', $message->messageId)->uids()->all(),
                    );
                }

                $uids = array_values(array_unique(array_map('intval', $uids)));
                if ($path === $message->folder) {
                    $uids = array_values(array_diff($uids, [$message->uid]));
                }

                foreach ($this->withPreviews($imapFolder, $this->summaries($imapFolder, array_slice($uids, 0, $limit))) as $summary) {
                    $found[] = $summary;
                }
            }

            usort($found, fn (MessageSummary $a, MessageSummary $b) => ($a->date?->getTimestamp() ?? 0) <=> ($b->date?->getTimestamp() ?? 0));

            return array_slice($found, -$limit);
        });
    }

    // ---------------------------------------------------------------- one message

    public function message(string $folder, int $uid, bool $markSeen = true): MailMessage
    {
        $imapFolder = $this->folder($folder);
        $m = $this->fetchFull($imapFolder, $uid);

        return $this->run(function () use ($imapFolder, $m, $markSeen) {
            $seen = $m->isSeen();
            if ($markSeen && ! $seen) {
                $m->markSeen();
                $seen = true;
            }

            $html = $m->html();
            $attachments = [];
            $inline = [];

            foreach ($m->attachments() as $index => $attachment) {
                /** @var Attachment $attachment */
                $contents = $attachment->contents();
                $contentId = $attachment->contentId() !== null ? trim($attachment->contentId(), '<> ') : null;
                $type = strtolower($attachment->contentType());

                $attachments[] = new MailAttachment(
                    index: $index,
                    filename: $this->attachmentName($attachment, $index),
                    contentType: $type,
                    size: strlen($contents),
                    contentId: $contentId,
                    inline: strtolower((string) $attachment->contentDisposition()) === 'inline',
                );

                if ($contentId !== null && $html !== null && str_starts_with($type, 'image/')
                    && strlen($contents) <= self::INLINE_IMAGE_MAX && str_contains($html, 'cid:'.$contentId)) {
                    $inline[$contentId] = 'data:'.$type.';base64,'.base64_encode($contents);
                }
            }

            $from = $m->from();
            $references = $this->messageIds((string) $m->header('References')?->getRawValue());

            return new MailMessage(
                folder: $imapFolder->path(),
                uid: $m->uid(),
                fromName: $from?->name() ?? '',
                fromEmail: $from?->email() ?? '',
                to: $this->addresses($m->to()),
                cc: $this->addresses($m->cc()),
                bcc: $this->addresses($m->bcc()),
                replyTo: $this->addresses(array_filter([$m->replyTo()])),
                subject: (string) $m->subject(),
                date: $m->date(),
                messageId: trim((string) $m->messageId(), '<> '),
                inReplyTo: ($m->inReplyTo()[0] ?? null) !== null ? trim($m->inReplyTo()[0], '<> ') : null,
                references: $references,
                html: $html,
                text: $m->text(),
                attachments: $attachments,
                inlineImages: $inline,
                seen: $seen,
                flagged: $m->isFlagged(),
                answered: $m->isAnswered(),
                draft: $m->isDraft(),
                webmailSource: $m->header('X-Webmail-Source')?->getValue(),
            );
        });
    }

    public function attachment(string $folder, int $uid, int $index): array
    {
        $m = $this->fetchFull($this->folder($folder), $uid);

        return $this->run(function () use ($m, $index) {
            $attachment = $m->attachments()[$index] ?? throw new WebmailException('This attachment does not exist.');

            return [
                'filename' => $this->attachmentName($attachment, $index),
                'contentType' => strtolower($attachment->contentType()),
                'contents' => $attachment->contents(),
            ];
        });
    }

    public function raw(string $folder, int $uid): string
    {
        return (string) $this->fetchFull($this->folder($folder), $uid);
    }

    // ---------------------------------------------------------------- changes

    public function setSeen(string $folder, array $uids, bool $seen): void
    {
        $this->changeFlag($folder, $uids, ImapFlag::Seen, $seen);
    }

    public function setFlagged(string $folder, array $uids, bool $flagged): void
    {
        $this->changeFlag($folder, $uids, ImapFlag::Flagged, $flagged);
    }

    public function setAnswered(string $folder, array $uids): void
    {
        $this->changeFlag($folder, $uids, ImapFlag::Answered, true);
    }

    public function move(string $folder, array $uids, string $target): void
    {
        $source = $this->folder($folder);
        $target = $this->folder($target)->path();
        $uids = $this->cleanUids($uids);

        if ($uids === [] || $target === $source->path()) {
            return;
        }

        $this->run(fn () => $source->messages()->uid($uids)->move($target));
    }

    public function delete(string $folder, array $uids): void
    {
        $source = $this->folder($folder);
        $uids = $this->cleanUids($uids);

        if ($uids === []) {
            return;
        }

        $this->run(fn () => $source->messages()->uid($uids)->delete(true));
    }

    public function append(string $folder, string $raw, array $flags = []): ?int
    {
        $path = $this->folder($folder)->path();

        $response = $this->run(fn () => $this->mailbox->connection()->append($path, $raw, $flags));

        // [APPENDUID <uidvalidity> <uid>] (UIDPLUS, which Dovecot has).
        try {
            return (int) $response->tokenAt(2)->tokenAt(2)->value ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    public function inboxStatus(): array
    {
        $inbox = $this->folder('INBOX');

        return $this->run(function () use ($inbox) {
            $status = $inbox->status();
            $unseen = (int) ($status['UNSEEN'] ?? 0);
            $latest = null;

            if ($unseen > 0) {
                $uid = max(array_map('intval', $inbox->messages()->unseen()->uids()->all()) ?: [0]);
                $latest = $uid > 0 ? ($this->summaries($inbox, [$uid])[0] ?? null) : null;
            }

            return ['unseen' => $unseen, 'uidnext' => (int) ($status['UIDNEXT'] ?? 0), 'latest' => $latest];
        });
    }

    public function recentHeaders(string $folder, \DateTimeInterface $since, int $limit = 500): array
    {
        $imapFolder = $this->folder($folder);

        return $this->run(function () use ($imapFolder, $since, $limit) {
            $uids = array_map('intval', $imapFolder->messages()->since($since)->uids()->all());
            sort($uids);
            $uids = array_slice($uids, -$limit);
            if ($uids === []) {
                return [];
            }

            $ids = fn (array $values) => array_values(array_filter(array_map(fn ($v) => trim((string) $v, '<> '), $values)));
            $rows = [];
            foreach ($imapFolder->messages()->withHeaders()->uid($uids)->get() as $m) {
                $auto = strtolower(trim((string) $m->header('Auto-Submitted')?->getValue()));
                $rows[] = [
                    'uid' => $m->uid(),
                    'fromEmail' => strtolower((string) $m->from()?->email()),
                    'subject' => (string) $m->subject(),
                    'date' => $m->date(),
                    'messageId' => trim((string) $m->messageId(), '<> '),
                    'inReplyTo' => $ids($m->inReplyTo()),
                    'references' => $ids(array_map(fn ($part) => $part->getValue(), $m->header('References')?->getParts() ?? [])),
                    'auto' => ($auto !== '' && $auto !== 'no') || $m->header('X-Autoreply') !== null || $m->header('X-Autorespond') !== null,
                ];
            }

            return $rows;
        });
    }

    public function close(): void
    {
        try {
            if ($this->mailbox->connected()) {
                $this->mailbox->disconnect();
            }
        } catch (Throwable) {
            // Closing a broken connection: nothing to do.
        }
    }

    // ---------------------------------------------------------------- internals

    /**
     * Runs IMAP work and turns library errors into messages for the user.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function run(callable $work): mixed
    {
        try {
            return $work();
        } catch (WebmailException $e) {
            throw $e;
        } catch (ImapConnectionException $e) {
            Log::warning('Webmail: IMAP connection failed.', ['error' => $e->getMessage()]);

            throw new WebmailException('The mail server (IMAP) did not answer. Please try again in a minute.', 0, $e);
        } catch (ImapCommandException $e) {
            $answer = $this->serverAnswer($e->getMessage());
            Log::warning('Webmail: IMAP command refused.', ['error' => $e->getMessage()]);

            if (str_contains($e->getMessage(), 'LOGIN') || str_contains(strtoupper($answer), 'AUTHENTICATIONFAILED')) {
                throw new WebmailException('The mail server refused to open this mailbox. The administrator can check the webmail login on the Mail Server page.', 0, $e);
            }

            throw new WebmailException('The mail server refused the request: '.$answer, 0, $e);
        } catch (Throwable $e) {
            Log::error('Webmail: IMAP error.', ['error' => $e->getMessage(), 'class' => $e::class]);

            throw new WebmailException('The webmail could not read the answer of the mail server. Please try again.', 0, $e);
        }
    }

    /** "TAG8 NO [ALREADYEXISTS] Mailbox exists" → "Mailbox exists". */
    private function serverAnswer(string $error): string
    {
        $answer = preg_match('/Response: "(.*)"\s*$/s', $error, $m) ? $m[1] : $error;
        $answer = preg_replace('/^\S+\s+(NO|BAD)\s+(\[[^\]]*\]\s*)?/i', '', trim($answer));

        return Str::limit((string) $answer, 200);
    }

    /** @return array<string, Folder> */
    private function loadFolders(): array
    {
        if ($this->folders !== null) {
            return $this->folders;
        }

        return $this->run(function () {
            $byRole = [];
            $custom = [];

            foreach ($this->mailbox->folders()->get() as $folder) {
                $flags = array_map('strtolower', $folder->flags());
                if (in_array('\\noselect', $flags, true) || in_array('\\nonexistent', $flags, true)) {
                    continue;
                }

                $role = $this->roleOf($folder, $flags);
                if ($role !== null && ! isset($byRole[$role])) {
                    $byRole[$role] = $folder;
                } else {
                    $custom[$folder->path()] = $folder;
                }
            }

            foreach (self::DEFAULT_NAMES as $role => $name) {
                if (! isset($byRole[$role])) {
                    $byRole[$role] = $this->mailbox->folders()->firstOrCreate($name);
                    unset($custom[$byRole[$role]->path()]);
                }
            }

            uksort($custom, fn ($a, $b) => strcasecmp($custom[$a]->name(), $custom[$b]->name()));

            $this->folders = [];
            $this->roles = [];
            foreach (FolderInfo::ROLES as $role) {
                if (isset($byRole[$role])) {
                    $this->folders[$byRole[$role]->path()] = $byRole[$role];
                    $this->roles[$role] = $byRole[$role]->path();
                }
            }

            return $this->folders += $custom;
        });
    }

    private function roleOf(Folder $folder, array $flags): ?string
    {
        if (strtoupper($folder->path()) === 'INBOX') {
            return FolderInfo::ROLE_INBOX;
        }

        foreach (self::SPECIAL_USE as $flag => $role) {
            if (in_array($flag, $flags, true)) {
                return $role;
            }
        }

        // Only top-level folders are matched by name.
        if (str_contains($folder->path(), $folder->delimiter() ?: "\0")) {
            return null;
        }

        $name = strtolower($folder->name());
        foreach (self::ROLE_NAMES as $role => $names) {
            if (in_array($name, $names, true)) {
                return $role;
            }
        }

        return null;
    }

    private function folder(string $path): Folder
    {
        $folders = $this->loadFolders();

        if (isset($folders[$path])) {
            return $folders[$path];
        }
        // INBOX is case-insensitive in IMAP.
        if (strtoupper($path) === 'INBOX' && isset($this->roles[FolderInfo::ROLE_INBOX])) {
            return $folders[$this->roles[FolderInfo::ROLE_INBOX]];
        }

        throw new WebmailException('This folder does not exist (any more).');
    }

    private function customFolder(string $path): Folder
    {
        $folder = $this->folder($path);

        if (in_array($path, $this->roles, true)) {
            throw new WebmailException('Inbox, Sent, Drafts, Archive, Spam and Trash cannot be renamed or deleted.');
        }

        return $folder;
    }

    private function validFolderName(string $name, ?string $exceptPath = null): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $delimiter = '.';
        foreach ($this->loadFolders() as $folder) {
            $delimiter = $folder->delimiter() ?: $delimiter;
            break;
        }

        if ($name === '' || mb_strlen($name) > 40 || ! preg_match('/^[\pL\pN _\-]+$/u', $name)) {
            throw new WebmailException('A folder name has 1 to 40 letters, digits, spaces, - or _.');
        }
        if (str_contains($name, $delimiter)) {
            throw new WebmailException('A folder name cannot contain "'.$delimiter.'".');
        }

        if (in_array(strtolower($name), array_merge(['inbox'], ...array_values(self::ROLE_NAMES)), true)) {
            throw new WebmailException('This name belongs to a standard folder. Please choose another name.');
        }
        foreach ($this->loadFolders() as $path => $folder) {
            if ($path !== $exceptPath && strcasecmp($folder->name(), $name) === 0) {
                throw new WebmailException('A folder with this name already exists.');
            }
        }

        return $name;
    }

    /** @return list<int> newest first */
    private function matchingUids(Folder $folder, ?SearchCriteria $search): array
    {
        $query = $folder->messages();
        $this->applySearch($query, $search);

        $uids = array_map('intval', $query->uids()->all());
        rsort($uids, SORT_NUMERIC);

        return $uids;
    }

    private function applySearch(MessageQuery $query, ?SearchCriteria $search): void
    {
        if ($search === null) {
            return;
        }
        if ($search->text !== '') {
            $query->text($search->text);
        }
        if ($search->from !== '') {
            // The From header holds both the name and the address.
            $query->header('From', $search->from);
        }
        if ($search->subject !== '') {
            $query->subject($search->subject);
        }
        if ($search->body !== '') {
            $query->body($search->body);
        }
        if ($search->since !== null) {
            $query->since($search->since->copy()->startOfDay());
        }
        if ($search->until !== null) {
            $query->before($search->until->copy()->addDay()->startOfDay());
        }
        if ($search->flaggedOnly) {
            $query->flagged();
        }
        if ($search->unreadOnly) {
            $query->unseen();
        }
        if ($search->repliesOnly) {
            // An empty text finds every email that has the header (RFC 3501).
            $query->header('In-Reply-To', '');
        }
        if ($search->notFrom !== '') {
            $query->whereNot(ImapSearchKey::From, $search->notFrom);
        }
    }

    /**
     * Rows for these UIDs (headers, flags, size, structure), in the order given. No preview yet.
     *
     * @param  list<int>  $uids
     * @return list<MessageSummary>
     */
    private function summaries(Folder $folder, array $uids): array
    {
        if ($uids === []) {
            return [];
        }

        $fetched = [];
        foreach ($folder->messages()->withHeaders()->withFlags()->withSize()->withBodyStructure()->uid($uids)->get() as $m) {
            $fetched[$m->uid()] = $m;
        }

        $rows = [];
        foreach ($uids as $uid) {
            if (! isset($fetched[$uid])) {
                continue;
            }
            $m = $fetched[$uid];
            $from = $m->from();

            $rows[] = new MessageSummary(
                folder: $folder->path(),
                uid: $uid,
                fromName: $from?->name() ?? '',
                fromEmail: $from?->email() ?? '',
                to: $this->addresses($m->to()),
                subject: (string) $m->subject(),
                preview: '',
                date: $m->date(),
                seen: $m->isSeen(),
                flagged: $m->isFlagged(),
                answered: $m->isAnswered(),
                draft: $m->isDraft(),
                hasAttachments: (bool) $m->bodyStructure()?->hasAttachments(),
                size: (int) $m->size(),
            );
            $this->structures[$folder->path()][$uid] = $m->bodyStructure();
        }

        return $rows;
    }

    /**
     * Adds the first words of each message (read from the start of its text part).
     *
     * @param  list<MessageSummary>  $summaries
     * @return list<MessageSummary>
     */
    private function withPreviews(Folder $folder, array $summaries): array
    {
        $parts = [];
        foreach ($summaries as $summary) {
            $structure = $this->structures[$folder->path()][$summary->uid] ?? null;
            $part = $structure?->text() ?? $structure?->html();
            if ($part instanceof BodyStructurePart) {
                $parts[$part->partNumber()][$summary->uid] = $part;
            }
        }

        $previews = [];
        try {
            $folder->select(true);
            foreach ($parts as $number => $byUid) {
                $responses = $this->mailbox->connection()->fetch(
                    ['BODY.PEEK['.$number.']<0.'.self::PREVIEW_BYTES.'>'],
                    array_keys($byUid),
                );

                foreach ($responses as $response) {
                    $data = $response->tokenAt(3);
                    if (! $data instanceof ListData) {
                        continue;
                    }
                    [$uid, $raw] = $this->partialPart($data, (string) $number);
                    if ($uid !== null && $raw !== null && isset($byUid[$uid])) {
                        $previews[$uid] = $this->previewText($raw, $byUid[$uid]);
                    }
                }
            }
        } catch (Throwable $e) {
            // A list without previews is still useful.
            Log::info('Webmail: previews not loaded.', ['error' => $e->getMessage()]);
        }

        return array_map(fn (MessageSummary $s) => isset($previews[$s->uid]) ? new MessageSummary(
            $s->folder, $s->uid, $s->fromName, $s->fromEmail, $s->to, $s->subject, $previews[$s->uid],
            $s->date, $s->seen, $s->flagged, $s->answered, $s->draft, $s->hasAttachments, $s->size,
        ) : $s, $summaries);
    }

    /**
     * UID and data of "UID 4 BODY[1]<0> {120} ..." in a FETCH answer.
     *
     * @return array{0: ?int, 1: ?string}
     */
    private function partialPart(ListData $data, string $number): array
    {
        $tokens = $data->tokens();
        $uid = null;
        $value = null;

        foreach ($tokens as $i => $token) {
            if ($token instanceof Atom && strtoupper((string) $token->value) === 'UID' && isset($tokens[$i + 1])) {
                $uid = (int) $tokens[$i + 1]->value;
            }
            if ($token instanceof ResponseCodeData && (string) $token === '['.$number.']') {
                $next = $tokens[$i + 1] ?? null;
                if ($next !== null && str_starts_with((string) $next, '<')) {
                    $next = $tokens[$i + 2] ?? null;
                }
                $value = $next !== null && is_string($next->value ?? null) ? $next->value : null;
            }
        }

        return [$uid, $value];
    }

    private function previewText(string $raw, BodyStructurePart $part): string
    {
        $encoding = strtolower((string) $part->encoding());

        if ($encoding === 'base64') {
            $clean = preg_replace('/[^A-Za-z0-9+\/=]/', '', $raw) ?? '';
            $raw = (string) base64_decode(substr($clean, 0, strlen($clean) - strlen($clean) % 4));
        } elseif ($encoding === 'quoted-printable') {
            // Drop a cut "=XX" at the end.
            $raw = quoted_printable_decode(preg_replace('/=[0-9A-Fa-f]?$/', '', $raw) ?? $raw);
        }

        $charset = strtoupper((string) ($part->charset() ?: 'UTF-8'));
        if (! in_array($charset, ['UTF-8', 'US-ASCII', 'ASCII'], true)) {
            try {
                $raw = mb_convert_encoding($raw, 'UTF-8', $charset);
            } catch (Throwable) {
                $raw = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
            }
        }
        $raw = mb_scrub($raw, 'UTF-8');

        if ($part->isHtml()) {
            $raw = preg_replace('#<(style|script|head|title)\b[^>]*>.*?(</\1>|$)#is', ' ', $raw) ?? $raw;
            // Line breaks and block ends become spaces, so words of two paragraphs stay apart.
            $raw = preg_replace('#<br\s*/?>|</(p|div|h[1-6]|li|tr|td|th|blockquote|table|ul|ol)>#i', ' ', $raw) ?? $raw;
            $raw = html_entity_decode(strip_tags(preg_replace('/<[^>]*$/', '', $raw) ?? $raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        // Quoted lines of a reply say nothing new.
        $lines = array_filter(preg_split('/\R/u', $raw) ?: [], fn ($line) => ! str_starts_with(ltrim($line), '>'));
        $text = trim(preg_replace('/\s+/u', ' ', implode(' ', $lines)) ?? '');

        return Str::limit($text, 160);
    }

    private function fetchFull(Folder $folder, int $uid): MessageInterface
    {
        return $this->run(function () use ($folder, $uid) {
            return $folder->messages()->withHeaders()->withBody()->withFlags()->withSize()->find($uid)
                ?? throw new WebmailException('This email does not exist any more (moved or deleted).');
        });
    }

    private function changeFlag(string $folder, array $uids, ImapFlag $flag, bool $on): void
    {
        $source = $this->folder($folder);
        $uids = $this->cleanUids($uids);

        if ($uids === []) {
            return;
        }

        $this->run(fn () => $source->messages()->uid($uids)->flag($flag, $on ? '+' : '-'));
    }

    /** @return list<int> */
    private function cleanUids(array $uids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $uids), fn (int $uid) => $uid > 0)));
    }

    /**
     * @param  array<int, Address|null>  $addresses
     * @return list<array{name: string, email: string}>
     */
    private function addresses(array $addresses): array
    {
        $result = [];
        foreach ($addresses as $address) {
            if ($address instanceof Address && $address->email() !== '') {
                $result[] = ['name' => trim($address->name()), 'email' => strtolower(trim($address->email()))];
            }
        }

        return $result;
    }

    /** @return list<string> Message-IDs in "<a> <b>" without the brackets */
    private function messageIds(string $header): array
    {
        preg_match_all('/<([^<>\s]+)>/', $header, $m);

        return array_values(array_unique($m[1]));
    }

    private function attachmentName(Attachment $attachment, int $index): string
    {
        $name = trim((string) $attachment->filename());
        if ($name !== '') {
            return Str::limit(str_replace(["\r", "\n", '/', '\\'], ' ', $name), 150, '');
        }

        $extension = $attachment->extension();

        return 'attachment-'.($index + 1).($extension ? '.'.$extension : '');
    }
}
