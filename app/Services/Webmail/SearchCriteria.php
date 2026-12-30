<?php

namespace App\Services\Webmail;

use Carbon\CarbonInterface;

/**
 * What to look for in a folder. Empty fields are ignored; all filled fields must match.
 */
final class SearchCriteria
{
    public function __construct(
        // Anywhere: sender, recipients, subject or content.
        public readonly string $text = '',
        // Sender name or address.
        public readonly string $from = '',
        public readonly string $subject = '',
        // Message content.
        public readonly string $body = '',
        public readonly ?CarbonInterface $since = null,
        // Inclusive (the whole day).
        public readonly ?CarbonInterface $until = null,
        public readonly bool $flaggedOnly = false,
        public readonly bool $unreadOnly = false,
        // Emails that answer another one (they carry its Message-ID).
        public readonly bool $repliesOnly = false,
        // Leave out emails from this address.
        public readonly string $notFrom = '',
    ) {}

    public function isEmpty(): bool
    {
        return $this->text === '' && $this->from === '' && $this->subject === '' && $this->body === ''
            && $this->since === null && $this->until === null && ! $this->flaggedOnly && ! $this->unreadOnly && ! $this->repliesOnly && $this->notFrom === '';
    }
}
