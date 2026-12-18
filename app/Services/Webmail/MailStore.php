<?php

namespace App\Services\Webmail;

/**
 * One opened mailbox (IMAP). Every method throws WebmailException with a message
 * that can be shown to the user when the mail server fails.
 */
interface MailStore
{
    /** @return list<FolderInfo> role folders first (in FolderInfo::ROLES order), then custom ones */
    public function folders(): array;

    /** Path of the folder with this role (it is created when missing). */
    public function rolePath(string $role): string;

    public function messages(string $folder, int $page, int $perPage, ?SearchCriteria $search = null): MessagePage;

    /**
     * Newest matching messages of several folders together (Starred, search in all folders).
     *
     * @param  list<string>  $folders
     */
    public function messagesAcross(array $folders, SearchCriteria $search, int $page, int $perPage): MessagePage;

    public function message(string $folder, int $uid, bool $markSeen = true): MailMessage;

    /** @return array{filename: string, contentType: string, contents: string} */
    public function attachment(string $folder, int $uid, int $index): array;

    /** The complete message as sent (RFC 822), e.g. to forward it as a file. */
    public function raw(string $folder, int $uid): string;

    /** @param list<int> $uids */
    public function setSeen(string $folder, array $uids, bool $seen): void;

    /** @param list<int> $uids */
    public function setFlagged(string $folder, array $uids, bool $flagged): void;

    /** @param list<int> $uids */
    public function setAnswered(string $folder, array $uids): void;

    /** @param list<int> $uids */
    public function move(string $folder, array $uids, string $target): void;

    /**
     * Deletes for good (used in Trash, Spam and for replaced drafts).
     *
     * @param  list<int>  $uids
     */
    public function delete(string $folder, array $uids): void;

    /**
     * Stores a complete message in a folder (Sent copy, draft) and returns its UID.
     *
     * @param  list<string>  $flags
     */
    public function append(string $folder, string $raw, array $flags = []): ?int;

    /**
     * Messages of the same conversation in Inbox, Sent and Archive (not this one), oldest first.
     *
     * @return list<MessageSummary>
     */
    public function conversation(MailMessage $message, int $limit = 20): array;

    public function createFolder(string $name): void;

    public function renameFolder(string $path, string $name): void;

    public function deleteFolder(string $path): void;

    /** @return array{unseen: int, uidnext: int, latest: ?MessageSummary} new-mail check of the Inbox */
    public function inboxStatus(): array;

    /**
     * Headers of the messages that arrived in a folder since a day (the newest
     * $limit), for finding answers to emails that were sent: uid, fromEmail,
     * subject, date, messageId, inReplyTo and references (ids without < >),
     * auto (an automatic answer such as an out-of-office message).
     *
     * @return list<array{uid: int, fromEmail: string, subject: string, date: ?\DateTimeInterface, messageId: string, inReplyTo: list<string>, references: list<string>, auto: bool}>
     */
    public function recentHeaders(string $folder, \DateTimeInterface $since, int $limit = 500): array;

    public function close(): void;
}
