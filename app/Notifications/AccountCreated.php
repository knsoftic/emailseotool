<?php

namespace App\Notifications;

use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** A user created from an approved account request: their login and mailbox details. */
class AccountCreated extends SystemNotification
{
    public function __construct(
        #[\SensitiveParameter] private readonly string $loginPassword,
        private readonly string $mailbox,
        #[\SensitiveParameter] private readonly string $mailboxPassword,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $app = self::app();

        return $this->mail($notifiable, "Your {$app} account has been created")
            ->line("Your account on {$app} has been created. Here are your login details:")
            ->line('**Login page:** '.route('login'))
            ->line('**Login email:** '.SystemMail::plain($notifiable->email))
            ->line('**Password:** `'.$this->loginPassword.'`')
            ->line('**Your mailbox:** '.SystemMail::plain($this->mailbox))
            ->line('**Mailbox password:** `'.$this->mailboxPassword.'` (only for mail apps such as Outlook or a phone; webmail in your account needs just your login)')
            ->action('Log in', route('login'))
            ->line('Keep these details private. You can change your password after you log in (Change Password).');
    }
}
