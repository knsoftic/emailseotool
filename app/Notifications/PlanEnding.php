<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Reminder a few days before the plan (account) ends. */
class PlanEnding extends SystemNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $date = $notifiable->localTime($notifiable->expires_at)->format('d M Y, H:i');

        return $this->optional($this->mail($notifiable, 'Your '.self::app().' account ends on '.$notifiable->localTime($notifiable->expires_at)->format('d M Y'))
            ->line('Your account'.($notifiable->plan ? ' ('.$notifiable->plan->name.' plan)' : '')." ends on {$date}.")
            ->line('After that you cannot log in and campaigns stop sending. Ask your administrator to renew it before then.'));
    }
}
