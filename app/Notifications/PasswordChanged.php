<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Security: the login password was changed. */
class PasswordChanged extends SystemNotification
{
    public function __construct(
        private readonly ?string $ip = null,
        private readonly bool $byAdmin = false,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $how = $this->byAdmin ? 'by your administrator' : ($this->ip ? "from IP address {$this->ip}" : 'with a reset link');

        return $this->mail($notifiable, 'Your '.self::app().' password was changed')
            ->line('The password of your '.self::app().' account was changed on '.$this->time($notifiable, now())." {$how}.")
            ->line('If this was you, there is nothing to do.')
            ->line('If it was not you, choose a new password right away and tell your administrator:')
            ->action('Reset password', route('password.request'));
    }
}
