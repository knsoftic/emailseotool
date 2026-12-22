<?php

namespace App\Notifications;

use App\Models\Campaign;
use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** A campaign has sent all its emails. */
class CampaignFinished extends SystemNotification
{
    public function __construct(private readonly Campaign $campaign) {}

    public function toMail(object $notifiable): MailMessage
    {
        $counts = $this->campaign->counts();
        $sent = $counts['sent'] + $counts['delivered'] + $counts['replied'] + $counts['unsubscribed'];

        $mail = $this->mail($notifiable, 'Campaign "'.str_replace(["\r", "\n"], ' ', $this->campaign->name).'" has finished')
            ->line('Your campaign **'.SystemMail::plain($this->campaign->name).'** has sent all its emails.')
            ->line("**Sent:** {$sent}".($counts['failed'] > 0 ? " · **Failed:** {$counts['failed']}" : '').($counts['replied'] > 0 ? " · **Replied:** {$counts['replied']}" : ''));

        return $this->optional($mail
            ->line('Replies and delivery results keep coming in on the report page.')
            ->action('Open the report', route('marketing.campaigns.report', $this->campaign)));
    }
}
