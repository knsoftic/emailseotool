<?php

namespace App\Services\Webmail;

use Carbon\CarbonInterface;

/**
 * An opened message with everything the reading pane needs.
 */
final class MailMessage
{
    /**
     * @param  list<array{name: string, email: string}>  $to
     * @param  list<array{name: string, email: string}>  $cc
     * @param  list<array{name: string, email: string}>  $bcc
     * @param  list<array{name: string, email: string}>  $replyTo
     * @param  list<string>  $references  Message-IDs without < >
     * @param  list<MailAttachment>  $attachments
     * @param  array<string, string>  $inlineImages  content id => data: URI (images the HTML shows)
     */
    public function __construct(
        public readonly string $folder,
        public readonly int $uid,
        public readonly string $fromName,
        public readonly string $fromEmail,
        public readonly array $to,
        public readonly array $cc,
        public readonly array $bcc,
        public readonly array $replyTo,
        public readonly string $subject,
        public readonly ?CarbonInterface $date,
        public readonly string $messageId,
        public readonly ?string $inReplyTo,
        public readonly array $references,
        public readonly ?string $html,
        public readonly ?string $text,
        public readonly array $attachments,
        public readonly array $inlineImages,
        public readonly bool $seen,
        public readonly bool $flagged,
        public readonly bool $answered,
        public readonly bool $draft,
        // X-Webmail-Source of a draft: "<mode>;<folder>;<uid>" (reply, replyall or forward).
        public readonly ?string $webmailSource = null,
    ) {}

    public function fromLabel(): string
    {
        return $this->fromName !== '' ? $this->fromName : ($this->fromEmail !== '' ? $this->fromEmail : '(unknown sender)');
    }

    /** Attachments shown as files (inline images that the HTML displays are left out). */
    public function fileAttachments(): array
    {
        return array_values(array_filter(
            $this->attachments,
            fn (MailAttachment $a) => ! ($a->contentId !== null && isset($this->inlineImages[$a->contentId]))
        ));
    }

    /** "Name <email>" list for headers and forms. */
    public static function addressList(array $addresses): string
    {
        return implode(', ', array_map(
            fn (array $a) => $a['name'] !== '' ? sprintf('"%s" <%s>', str_replace('"', '', $a['name']), $a['email']) : $a['email'],
            $addresses
        ));
    }
}
