<?php

namespace App\Notifications;

use App\Support\Format;
use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** Security: sent to the OLD login email after it was changed. */
class EmailChanged extends SystemNotification
{
    public function __construct(
        private readonly string $old,
        private readonly string $new,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $at = Format::local(now());

        return $this->mail($notifiable, 'The login email of your '.self::app().' account was changed')
            ->line('The login email of your '.self::app().' account was changed from '.SystemMail::plain($this->old)
                .' to '.SystemMail::plain($this->new).' on '.$at->format('d M Y, H:i').' ('.$at->getTimezone()->getName().').')
            ->line('Password links and alerts now go to the new address.')
            ->line('If you did not do this, contact your administrator right away.');
    }
}
