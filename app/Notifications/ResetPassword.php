<?php

namespace App\Notifications;

use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** "Forgot password": a link to choose a new one. */
class ResetPassword extends SystemNotification
{
    public function __construct(#[\SensitiveParameter] private readonly string $token) {}

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.users.expire');

        return $this->mail($notifiable, 'Reset your '.self::app().' password')
            ->line('We got a request to reset the password of your '.self::app().' account ('.SystemMail::plain($notifiable->email).').')
            ->action('Choose a new password', route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line("This link works for {$minutes} minutes and only once.")
            ->line('If you did not ask for this, ignore this email: your password stays the same.');
    }
}
