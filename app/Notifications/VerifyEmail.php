<?php

namespace App\Notifications;

use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

/** "Confirm your email address": a signed link. */
class VerifyEmail extends SystemNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.verification.expire');

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);

        return $this->mail($notifiable, 'Confirm your email address')
            ->line('Please confirm that '.SystemMail::plain($notifiable->email).' is your email address. '.self::app().' sends your password links and alerts to it.')
            ->action('Confirm email address', $url)
            ->line('This link works for '.intdiv($minutes, 60).' hours.')
            ->line('If you do not have an account on '.self::app().', ignore this email.');
    }
}
