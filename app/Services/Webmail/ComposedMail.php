<?php

namespace App\Services\Webmail;

use App\Models\EmailAccount;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Mime\Address;

/**
 * An email written in the webmail, ready to send or to save as a draft.
 */
final class ComposedMail
{
    /**
     * @param  list<Address>  $to
     * @param  list<Address>  $cc
     * @param  list<Address>  $bcc
     * @param  list<UploadedFile>  $uploads
     * @param  list<array{filename: string, contentType: string, contents: string}>  $keptAttachments  from a forwarded message or a draft
     * @param  list<string>  $references  Message-IDs without < >
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly EmailAccount $from,
        public readonly array $to,
        public readonly array $cc,
        public readonly array $bcc,
        public readonly string $subject,
        public readonly string $html,
        public readonly array $uploads = [],
        public readonly array $keptAttachments = [],
        public readonly ?string $inReplyTo = null,
        public readonly array $references = [],
        // The quoted original (reply) or forwarded message, added under the text.
        public readonly ?string $quoteHtml = null,
        // Saved with a draft: "<mode>;<folder>;<uid>".
        public readonly ?string $source = null,
        // Extra headers, e.g. List-Unsubscribe on campaign emails.
        public readonly array $headers = [],
    ) {}

    /** @return list<string> unique recipient addresses */
    public function recipients(): array
    {
        return array_values(array_unique(array_map(
            fn (Address $a) => strtolower($a->getAddress()),
            array_merge($this->to, $this->cc, $this->bcc)
        )));
    }
}
