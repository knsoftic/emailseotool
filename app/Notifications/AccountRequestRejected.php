<?php

namespace App\Notifications;

use App\Models\AccountRequest;
use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** To the requester: the administrator did not approve the account they asked for. */
class AccountRequestRejected extends SystemNotification
{
    public function __construct(private readonly AccountRequest $request) {}

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->mail($notifiable, 'Account request not approved: '.$this->request->name)
            ->line('The administrator did not approve your request for a new account:')
            ->line('**Name:** '.SystemMail::plain($this->request->name, 60))
            ->line('**Login email:** '.SystemMail::plain($this->request->email))
            ->line('**Mailbox:** '.SystemMail::plain($this->request->mailbox));

        if (filled($this->request->reject_reason)) {
            $mail->line('**Reason:** '.SystemMail::plain($this->request->reject_reason, 500));
        }

        return $mail->action('See your requests', route('account-requests.index'));
    }
}
