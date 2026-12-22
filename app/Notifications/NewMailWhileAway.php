<?php

namespace App\Notifications;

use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * New emails arrived in the user's mailboxes while they were not in the
 * panel.
 */
class NewMailWhileAway extends SystemNotification
{
    /**
     * @param  list<array{account: string, from: string, subject: string}>  $emails  the newest first (at most 10)
     * @param  int  $total  all new emails, also those not listed
     */
    public function __construct(
        private readonly array $emails,
        private readonly int $total,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $first = $this->emails[0];
        $subject = $this->total === 1
            ? 'New email from '.self::oneLine($first['from']).': '.self::oneLine($first['subject'])
            : "{$this->total} new emails in your ".self::app().' inbox';

        $mail = $this->mail($notifiable, mb_strimwidth($subject, 0, 150, '…'))
            ->line($this->total === 1 ? 'A new email arrived while you were away:' : "{$this->total} new emails arrived while you were away:");

        foreach ($this->emails as $email) {
            $mail->line('**'.SystemMail::plain($email['from'], 60).'** — '.SystemMail::plain($email['subject'], 100).' _(to '.SystemMail::plain($email['account'], 60).')_');
        }
        if ($this->total > count($this->emails)) {
            $mail->line('…and '.($this->total - count($this->emails)).' more.');
        }

        return $this->optional($mail->action('Open webmail', route('mail.start')));
    }

    private static function oneLine(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
