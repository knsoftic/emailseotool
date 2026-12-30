<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** To the requester: the mailbox they asked for one of their users was created (no password: only that user gets it). */
class MailboxRequestApproved extends SystemNotification
{
    public function __construct(
        private readonly User $user,
        private readonly string $mailbox,
        private readonly bool $passwordEmailed,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $name = SystemMail::plain($this->user->name, 60);

        return $this->mail($notifiable, 'Mailbox created: '.$this->mailbox)
            ->line('Your request was approved. The mailbox **'.SystemMail::plain($this->mailbox)."** was added to {$name}'s account.")
            ->line($this->passwordEmailed
                ? 'Its password was emailed to '.($notifiable instanceof User && $notifiable->may('team.email') ? SystemMail::plain($this->user->email) : $name).'.'
                : 'The administrator gives its password to '.$name.'.')
            ->action('See your users', route('my-users.index'));
    }
}
