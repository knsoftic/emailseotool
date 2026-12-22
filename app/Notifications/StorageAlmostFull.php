<?php

namespace App\Notifications;

use App\Models\EmailAccount;
use App\Support\Format;
use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** A mailbox is nearly full. */
class StorageAlmostFull extends SystemNotification
{
    public function __construct(
        private readonly EmailAccount $account,
        private readonly int $percent,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $email = SystemMail::plain($this->account->email);

        return $this->optional($this->mail($notifiable, "Mailbox {$this->account->email} is {$this->percent}% full")
            ->line("Your mailbox {$email} uses ".Format::bytes((int) $this->account->used_bytes)
                .' of '.Format::bytes((int) $this->account->quota_mb * 1024 * 1024)." ({$this->percent}%).")
            ->line('When it is full, new emails to it are refused. Delete emails you no longer need (and empty the Trash), or ask your administrator for more space.')
            ->action('Open webmail', route('mail.index', $this->account->id)));
    }
}
