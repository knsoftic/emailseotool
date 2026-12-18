<?php

namespace Tests\Support;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Keeps the emails "sent" in tests and answers like Postfix does.
 */
class CapturingTransport extends AbstractTransport
{
    /** @var list<SentMessage> */
    public array $sent = [];

    /** When set, the mail server refuses with this answer. */
    public ?string $refuse = null;

    protected function doSend(SentMessage $message): void
    {
        if ($this->refuse !== null) {
            throw new TransportException('Expected response code "250" but got code "554", with message "'.$this->refuse.'".');
        }

        $message->setMessageId('4ABC12');
        $message->appendDebug('[2026-01-01T10:00:00+00:00] < 250 2.0.0 Ok: queued as 4ABC12'."\n");
        $this->sent[] = $message;
    }

    public function __toString(): string
    {
        return 'capture://';
    }
}
