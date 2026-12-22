<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Format;
use App\Support\SystemMail;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An email the system sends to a user (sent with App\Support\SystemMail).
 */
abstract class SystemNotification extends Notification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    abstract public function toMail(object $notifiable): MailMessage;

    protected function mail(object $notifiable, string $subject): MailMessage
    {
        $name = $notifiable instanceof User ? SystemMail::plain($notifiable->name, 60) : '';

        return (new MailMessage)
            ->subject($subject)
            ->greeting($name !== '' ? "Hi {$name}," : 'Hello,')
            ->salutation('— '.config('app.name'));
    }

    /** "22 Dec 2026, 14:05 (Asia/Karachi)" in the user's timezone. */
    protected function time(object $notifiable, CarbonInterface $at): string
    {
        $local = $notifiable instanceof User ? $notifiable->localTime($at) : Format::local($at);

        return $local->format('d M Y, H:i').' ('.$local->getTimezone()->getName().')';
    }

    /** Last line of the optional emails: where to turn them off. */
    protected function optional(MailMessage $mail): MailMessage
    {
        return $mail->line('You can turn these emails off in [Profile & Settings]('.route('profile.edit').'#email-notifications).');
    }

    protected static function app(): string
    {
        return (string) config('app.name');
    }
}
