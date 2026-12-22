<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Security: two-factor login was turned on or off. */
class TwoFactorChanged extends SystemNotification
{
    public function __construct(
        private readonly bool $enabled,
        private readonly bool $byAdmin = false,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $state = $this->enabled ? 'on' : 'off';
        $mail = $this->mail($notifiable, "Two-factor login turned {$state}")
            ->line('Two-factor login for your '.self::app()." account was turned {$state}"
                .($this->byAdmin ? ' by your administrator' : '').' on '.$this->time($notifiable, now()).'.');

        if ($this->enabled) {
            return $mail->line('From now on you log in with your password and a code from your authenticator app. Keep your recovery codes in a safe place.');
        }

        return $mail->line('You now log in with your password only. You can turn it on again in the panel:')
            ->action('Two-factor login', route('two-factor.show'))
            ->line('If you did not do this, change your password right away and tell your administrator.');
    }
}
