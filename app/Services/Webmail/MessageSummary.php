<?php

namespace App\Services\Webmail;

use Carbon\CarbonInterface;

/**
 * One row of a message list.
 */
final class MessageSummary
{
    /**
     * @param  list<array{name: string, email: string}>  $to
     */
    public function __construct(
        public readonly string $folder,
        public readonly int $uid,
        public readonly string $fromName,
        public readonly string $fromEmail,
        public readonly array $to,
        public readonly string $subject,
        public readonly string $preview,
        public readonly ?CarbonInterface $date,
        public readonly bool $seen,
        public readonly bool $flagged,
        public readonly bool $answered,
        public readonly bool $draft,
        public readonly bool $hasAttachments,
        public readonly int $size = 0,
    ) {}

    /** Name to show for the sender (or, in Sent and Drafts, the first recipient). */
    public function fromLabel(): string
    {
        return $this->fromName !== '' ? $this->fromName : ($this->fromEmail !== '' ? $this->fromEmail : '(unknown sender)');
    }

    public function toLabel(): string
    {
        if ($this->to === []) {
            return '(no recipient)';
        }

        $first = $this->to[0]['name'] !== '' ? $this->to[0]['name'] : $this->to[0]['email'];

        return count($this->to) > 1 ? $first.' +'.(count($this->to) - 1) : $first;
    }
}
