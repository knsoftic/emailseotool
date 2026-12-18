<?php

namespace App\Services\Webmail;

/**
 * One IMAP folder of a mailbox.
 */
final class FolderInfo
{
    public const ROLE_INBOX = 'inbox';

    public const ROLE_SENT = 'sent';

    public const ROLE_DRAFTS = 'drafts';

    public const ROLE_SPAM = 'spam';

    public const ROLE_TRASH = 'trash';

    public const ROLE_ARCHIVE = 'archive';

    /** Order in the folder list; custom folders follow. */
    public const ROLES = [
        self::ROLE_INBOX, self::ROLE_DRAFTS, self::ROLE_SENT,
        self::ROLE_ARCHIVE, self::ROLE_SPAM, self::ROLE_TRASH,
    ];

    public function __construct(
        public readonly string $path,
        public readonly string $name,
        public readonly ?string $role = null,
        public readonly int $total = 0,
        public readonly int $unread = 0,
    ) {}

    public function label(): string
    {
        return match ($this->role) {
            self::ROLE_INBOX => 'Inbox',
            self::ROLE_SENT => 'Sent',
            self::ROLE_DRAFTS => 'Drafts',
            self::ROLE_SPAM => 'Spam',
            self::ROLE_TRASH => 'Trash',
            self::ROLE_ARCHIVE => 'Archive',
            default => $this->name,
        };
    }

    public function icon(): string
    {
        return match ($this->role) {
            self::ROLE_INBOX => 'bi-inbox',
            self::ROLE_SENT => 'bi-send',
            self::ROLE_DRAFTS => 'bi-file-earmark-text',
            self::ROLE_SPAM => 'bi-exclamation-octagon',
            self::ROLE_TRASH => 'bi-trash3',
            self::ROLE_ARCHIVE => 'bi-archive',
            default => 'bi-folder2',
        };
    }

    /** Custom folders can be renamed and deleted. */
    public function isCustom(): bool
    {
        return $this->role === null;
    }
}
