<?php

namespace App\Services\Webmail;

/**
 * One page of a message list, newest first.
 */
final class MessagePage
{
    /**
     * @param  list<MessageSummary>  $messages
     */
    public function __construct(
        public readonly array $messages,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        public readonly bool $capped = false,
    ) {}

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / max(1, $this->perPage)));
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : ($this->page - 1) * $this->perPage + 1;
    }

    public function to(): int
    {
        return min($this->total, $this->page * $this->perPage);
    }
}
