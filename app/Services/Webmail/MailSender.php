<?php

namespace App\Services\Webmail;

use App\Models\EmailAccount;
use App\Services\Mail\SendLimiter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Sends webmail email through the mail server (SMTP submission) and keeps the
 * copy in Sent; saves drafts in Drafts. What the user sees is what the mail
 * server answered: no success without a "250" from it.
 */
class MailSender
{
    public function __construct(
        private readonly SmtpTransportFactory $transports,
        private readonly SendLimiter $limiter,
        private readonly HtmlCleaner $cleaner,
    ) {}

    /**
     * Problems that stop an email before it reaches the mail server, or null.
     */
    public function refusal(ComposedMail $mail): ?string
    {
        $account = $mail->from;
        $user = $account->user;
        $count = count($mail->recipients());
        $max = (int) config('webmail.max_recipients');

        return match (true) {
            ! $account->is_active || ! $user->canLogIn() => 'This mailbox is not allowed to send email.',
            ! $account->smtp_enabled => 'Sending is turned off for this mailbox (SMTP access). Please ask the administrator.',
            $count === 0 => 'Add at least one recipient.',
            $count > $max => "One email can go to at most {$max} recipients (To, Cc and Bcc together).",
            default => $this->limitRefusal($account, $count),
        };
    }

    public function send(ComposedMail $mail, MailStore $store): SendResult
    {
        if (($refusal = $this->refusal($mail)) !== null) {
            throw new WebmailException($refusal);
        }

        $email = $this->build($mail);
        $messageId = $email->getHeaders()->get('Message-ID')->getBodyAsString();

        try {
            $sent = $this->transports->make($mail->from)->send($email);
        } catch (TransportExceptionInterface $e) {
            Log::warning('Webmail: SMTP refused the email.', ['from' => $mail->from->email, 'error' => $e->getMessage()]);

            throw new WebmailException($this->smtpError($e->getMessage()), 0, $e);
        }

        if (! $sent instanceof SentMessage) {
            throw new WebmailException('The mail server did not confirm the email. It was not sent.');
        }

        [$queueId, $response] = $this->serverAnswer($sent, trim($messageId, '<>'));

        // The copy in Sent keeps the Bcc recipients (they are not in what was sent).
        $warning = null;
        try {
            $store->append($store->rolePath(FolderInfo::ROLE_SENT), $this->withBccHeader($sent->toString(), $mail->bcc), ['\\Seen']);
        } catch (WebmailException $e) {
            $warning = 'The email was sent, but its copy could not be saved in Sent: '.$e->getMessage();
        }

        return new SendResult($queueId, $response, trim($messageId, '<>'), $warning);
    }

    /**
     * Saves the email in Drafts (replacing an older version) and returns its UID.
     */
    public function saveDraft(ComposedMail $mail, MailStore $store, ?int $replaceUid = null): ?int
    {
        $drafts = $store->rolePath(FolderInfo::ROLE_DRAFTS);
        $email = $this->build($mail, forDraft: true);

        $uid = $store->append($drafts, $this->withBccHeader($email->toString(), $mail->bcc), ['\\Draft', '\\Seen']);

        if ($replaceUid !== null && $replaceUid > 0) {
            $store->delete($drafts, [$replaceUid]);
        }

        return $uid;
    }

    /** The complete email (Message-ID and Date fixed, so the Sent copy is the same message). */
    public function build(ComposedMail $mail, bool $forDraft = false): Email
    {
        $account = $mail->from;
        $domain = Str::after($account->email, '@');

        $email = (new Email)
            ->from(new Address($account->email, (string) $account->user->name))
            ->subject($mail->subject)
            ->date(now());

        if ($mail->to !== []) {
            $email->to(...$mail->to);
        }
        if ($mail->cc !== []) {
            $email->cc(...$mail->cc);
        }
        if ($mail->bcc !== []) {
            $email->bcc(...$mail->bcc);
        }

        $headers = $email->getHeaders();
        $headers->addIdHeader('Message-ID', bin2hex(random_bytes(12)).'@'.$domain);
        if ($mail->inReplyTo !== null && $mail->inReplyTo !== '') {
            $headers->addIdHeader('In-Reply-To', $mail->inReplyTo);
        }
        if ($mail->references !== []) {
            $headers->addIdHeader('References', array_slice($mail->references, -20));
        }
        $headers->addTextHeader('X-Mailer', config('app.name').' Webmail');
        foreach ($mail->headers as $name => $value) {
            $headers->addTextHeader($name, str_replace(["\r", "\n"], ' ', $value));
        }
        if ($forDraft && $mail->source !== null) {
            $headers->addTextHeader('X-Webmail-Source', $mail->source);
        }

        // Drafts keep only what the user wrote; the quote is added again when sending.
        $html = $this->cleaner->clean($mail->html);
        if (! $forDraft && $mail->quoteHtml !== null) {
            $html .= $mail->quoteHtml;
        }
        $html = $this->embedImages($email, $html);

        $email->html('<!DOCTYPE html><html><head><meta charset="utf-8"></head>'
            .'<body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222;">'
            .$html.'</body></html>');
        $email->text($this->cleaner->toText($html));

        foreach ($mail->uploads as $file) {
            $email->attachFromPath(
                $file->getRealPath(),
                $this->safeFilename($file->getClientOriginalName()),
                $file->getMimeType() ?: 'application/octet-stream'
            );
        }
        foreach ($mail->keptAttachments as $file) {
            $email->attach($file['contents'], $this->safeFilename($file['filename']), $file['contentType'] ?: 'application/octet-stream');
        }

        return $email;
    }

    /**
     * Pictures pasted into the editor (data: URIs) become inline parts (cid:), which
     * mail programs show; most of them hide data: images.
     */
    private function embedImages(Email $email, string $html): string
    {
        $n = 0;

        return preg_replace_callback(
            '#src=(["\'])data:(image/(png|jpe?g|gif|webp));base64,([^"\']+)\1#i',
            function (array $m) use ($email, &$n) {
                $payload = preg_replace('/\s+/', '', html_entity_decode($m[4], ENT_QUOTES | ENT_HTML5)) ?? '';
                $bytes = base64_decode($payload, true);
                if ($bytes === false || $bytes === '') {
                    return $m[0];
                }
                $name = 'image'.(++$n).'.'.(strtolower($m[3]) === 'jpeg' ? 'jpg' : strtolower($m[3]));
                $email->embed($bytes, $name, strtolower($m[2]));

                return 'src='.$m[1].'cid:'.$name.$m[1];
            },
            $html
        ) ?? $html;
    }

    private function limitRefusal(EmailAccount $account, int $count): ?string
    {
        $user = $account->user;
        $limit = (int) $user->daily_send_limit;

        if ($limit <= 0) {
            return 'Sending email is turned off for this account.';
        }

        // Counted by the mail server when it takes the email; here only checked.
        $left = max(0, $limit - $this->limiter->usedToday($user));

        if ($count > $left) {
            return $left === 0
                ? "Daily sending limit of {$limit} emails reached. Sending is possible again tomorrow."
                : "This email has {$count} recipients but only {$left} of today's {$limit} emails are left.";
        }

        return null;
    }

    /** @return array{0: ?string, 1: string} queue ID and the answer to the message data */
    public function serverAnswer(SentMessage $sent, string $messageId): array
    {
        $queueId = $sent->getMessageId();
        $queueId = $queueId !== '' && $queueId !== $messageId ? $queueId : null;

        $response = '250 OK';
        if (preg_match_all('/^\[[^\]]*\]\s*<\s*(250[ -].*)$/m', $sent->getDebug(), $m) && $m[1] !== []) {
            $response = trim(end($m[1]));
        }

        return [$queueId, Str::limit($response, 300)];
    }

    public function smtpError(string $error): string
    {
        if (str_contains($error, 'Connection could not be established') || str_contains($error, 'Connection to')
            || str_contains($error, 'timed out') || str_contains($error, 'Unable to connect')) {
            return 'The mail server (SMTP) did not answer. The email was not sent. Please try again in a minute.';
        }

        if (str_contains($error, 'Failed to authenticate')) {
            return 'The mail server refused the webmail login for sending. The email was not sent. Please ask the administrator.';
        }

        $answer = preg_match('/with message "(.*?)"\.?\s*$/s', $error, $m) ? $m[1] : $error;
        $answer = trim(preg_replace('/\s+/', ' ', $answer) ?? $answer);

        return 'The mail server refused the email, it was not sent: '.Str::limit($answer, 300);
    }

    /** @param list<Address> $bcc */
    private function withBccHeader(string $raw, array $bcc): string
    {
        if ($bcc === []) {
            return $raw;
        }

        $line = 'Bcc: '.implode(', ', array_map(fn (Address $a) => $a->toString(), $bcc));

        return wordwrap($line, 990, "\r\n ", true)."\r\n".$raw;
    }

    private function safeFilename(string $name): string
    {
        $name = trim(str_replace(["\r", "\n", '"', '/', '\\', "\0"], ' ', $name));

        return $name !== '' ? Str::limit($name, 150, '') : 'attachment';
    }

    /**
     * Addresses typed in To, Cc or Bcc.
     *
     * @return array{0: list<Address>, 1: list<string>} valid addresses and the parts that are not
     */
    public static function parseAddresses(string $value): array
    {
        $result = [];
        $invalid = [];

        // Split on , ; and new lines, but not inside a quoted name ("Khan, Usman" <u@x.com>).
        preg_match_all('/(?:"[^"]*"|[^,;\n"])+/', $value, $parts);
        foreach ($parts[0] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            try {
                $address = Address::create($part);
                if (filter_var($address->getAddress(), FILTER_VALIDATE_EMAIL) === false) {
                    throw new \InvalidArgumentException;
                }
                $result[strtolower($address->getAddress())] = $address;
            } catch (Throwable) {
                $invalid[] = $part;
            }
        }

        return [array_values($result), $invalid];
    }
}
