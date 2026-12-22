<?php

namespace App\Notifications;

use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** A new user: login details and a link to set their own password. */
class WelcomeUser extends SystemNotification
{
    public function __construct(#[\SensitiveParameter] private readonly string $token) {}

    public function toMail(object $notifiable): MailMessage
    {
        $app = self::app();
        $days = intdiv((int) config('auth.passwords.welcome.expire'), 60 * 24);

        $mail = $this->mail($notifiable, "Your {$app} account is ready")
            ->line("An account has been created for you on {$app}.")
            ->line('**Login email:** '.SystemMail::plain($notifiable->email))
            ->line('**Username:** '.SystemMail::plain($notifiable->username));

        if ($notifiable->plan !== null) {
            $until = $notifiable->expires_at ? ' until '.$notifiable->localTime($notifiable->expires_at)->format('d M Y') : '';
            $mail->line('**Plan:** '.SystemMail::plain($notifiable->plan->name).$until);
        }

        return $mail->line('Choose your password to start:')
            ->action('Set your password', route('password.reset', [
                'token' => $this->token,
                'email' => $notifiable->email,
                'welcome' => 1,
            ]))
            ->line("This link works for {$days} days and only once. After that, use \"Forgot password\" on the login page.")
            ->line('Log in at: '.route('login'));
    }
}
