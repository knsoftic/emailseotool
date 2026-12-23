<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** To the requester: the user they asked for was created, with the login details. */
class AccountRequestApproved extends SystemNotification
{
    public function __construct(
        private readonly User $created,
        #[\SensitiveParameter] private readonly string $loginPassword,
        private readonly string $mailbox,
        #[\SensitiveParameter] private readonly string $mailboxPassword,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $name = SystemMail::plain($this->created->name, 60);

        return $this->mail($notifiable, 'Account created: '.$this->created->name)
            ->line("Your request was approved. The account for **{$name}** is ready:")
            ->line('**Name:** '.$name)
            ->line('**Username:** '.SystemMail::plain($this->created->username))
            ->line('**Login email:** '.SystemMail::plain($this->created->email))
            ->line('**Password:** `'.$this->loginPassword.'`')
            ->line('**Mailbox:** '.SystemMail::plain($this->mailbox))
            ->line('**Mailbox password:** `'.$this->mailboxPassword.'`')
            ->line('**Login page:** '.route('login'))
            ->line('The same details were also emailed to '.SystemMail::plain($this->created->email).'.');
    }
}
