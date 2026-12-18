<?php

namespace App\Services\Webmail;

/**
 * What the mail server answered when it took an email.
 */
final class SendResult
{
    public function __construct(
        // Postfix queue ID ("queued as 4Yx3..."), matches email_logs.queue_id.
        public readonly ?string $queueId,
        // The server's answer, e.g. "250 2.0.0 Ok: queued as 4Yx3...".
        public readonly string $response,
        public readonly string $messageId,
        // Set when the email was sent but its copy could not be saved in Sent.
        public readonly ?string $warning = null,
    ) {}
}
