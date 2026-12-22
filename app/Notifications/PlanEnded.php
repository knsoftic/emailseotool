<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** The plan (account) has ended. */
class PlanEnded extends SystemNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $date = $notifiable->localTime($notifiable->expires_at)->format('d M Y, H:i');

        return $this->optional($this->mail($notifiable, 'Your '.self::app().' account has ended')
            ->line('Your account'.($notifiable->plan ? ' ('.$notifiable->plan->name.' plan)' : '')." ended on {$date}.")
            ->line('You cannot log in and campaigns do not send until your administrator renews it. Contact them to continue.'));
    }
}
