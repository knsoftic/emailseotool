<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * New emails arrived in the user's mailboxes: sent while they were away
 * from the panel, or right away when they chose "every new email"
 * (App\Console\Commands\NotifyNewMail). Look: resources/views/mail/new-mail.blade.php.
 */
class NewMailWhileAway extends SystemNotification
{
    /**
     * @param  list<array{account: string, from: string, subject: string, url?: string, at?: ?string}>  $emails  the newest first (at most 10)
     * @param  int  $total  all new emails, also those not listed
     * @param  bool  $away  sent because the user was away (else: every new email, right away)
     */
    public function __construct(
        private readonly array $emails,
        private readonly int $total,
        private readonly bool $away = true,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $first = $this->emails[0];
        $subject = $this->total === 1
            ? 'New email from '.self::oneLine($first['from']).': '.self::oneLine($first['subject'])
            : "{$this->total} new emails in your ".self::app().' inbox';
        $name = $notifiable instanceof User ? SystemMail::plain($notifiable->name, 60) : '';

        return (new MailMessage)
            ->subject(mb_strimwidth($subject, 0, 150, '…'))
            ->markdown('mail.new-mail', [
                'greeting' => $name !== '' ? "Hi {$name}," : 'Hello,',
                'intro' => match (true) {
                    $this->total === 1 && $this->away => 'A new email arrived while you were away:',
                    $this->total === 1 => 'A new email just arrived in your mailbox:',
                    $this->away => "{$this->total} new emails arrived while you were away:",
                    default => "{$this->total} new emails just arrived in your mailboxes:",
                },
                'emails' => array_map(fn (array $e) => [
                    'from' => self::oneLine(mb_strimwidth($e['from'], 0, 80, '…')),
                    'subject' => self::oneLine(mb_strimwidth($e['subject'], 0, 120, '…')),
                    'account' => $e['account'],
                    'url' => $e['url'] ?? route('mail.start'),
                    'at' => $e['at'] ?? null,
                ], $this->emails),
                'more' => max(0, $this->total - count($this->emails)),
                'webmailUrl' => route('mail.start'),
                'why' => $this->away
                    ? 'You get this email because new mail came in while you were away from '.self::app().'.'
                    : 'You chose to get an email for every new email.',
                'settingsUrl' => route('profile.edit').'#email-notifications',
            ]);
    }

    private static function oneLine(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
