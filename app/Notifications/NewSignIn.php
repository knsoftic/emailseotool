<?php

namespace App\Notifications;

use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** Security: a login from a device or place not seen before. */
class NewSignIn extends SystemNotification
{
    public function __construct(
        private readonly ?string $ip,
        private readonly string $device,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail($notifiable, 'New sign-in to your '.self::app().' account')
            ->line('Your account was just used to log in from a new device or place:')
            ->line('**When:** '.$this->time($notifiable, now()))
            ->line('**Device:** '.SystemMail::plain($this->device))
            ->line('**IP address:** '.SystemMail::plain($this->ip ?? 'unknown'))
            ->line('If this was you, there is nothing to do.')
            ->line('If it was not you, change your password right away and turn on two-factor login:')
            ->action('Reset password', route('password.request'));
    }
}
