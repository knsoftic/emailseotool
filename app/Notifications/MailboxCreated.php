<?php

namespace App\Notifications;

use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** To a user: a mailbox their account requester asked for was added to their account. */
class MailboxCreated extends SystemNotification
{
    public function __construct(
        private readonly string $mailbox,
        #[\SensitiveParameter] private readonly string $mailboxPassword,
        private readonly ?string $askedBy = null,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->mail($notifiable, 'New mailbox: '.$this->mailbox)
            ->line('A new mailbox was added to your account:')
            ->line('**Mailbox:** '.SystemMail::plain($this->mailbox))
            ->line('**Mailbox password:** `'.$this->mailboxPassword.'` (only for mail apps such as Outlook or a phone; webmail in your account needs just your login)');

        if (filled($this->askedBy)) {
            $mail->line('It was asked for by '.SystemMail::plain($this->askedBy, 60).'.');
        }

        return $mail->action('Open your mailboxes', route('email-accounts.index'))
            ->line('Keep the password private. You can change it under My Email Accounts.');
    }
}
