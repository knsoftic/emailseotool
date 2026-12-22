<?php

namespace App\Notifications;

use App\Models\Plan;
use App\Support\SystemMail;
use Illuminate\Notifications\Messages\MailMessage;

/** The administrator gave the user a plan, or renewed it. */
class PlanChanged extends SystemNotification
{
    public function __construct(
        private readonly Plan $plan,
        private readonly bool $renewal,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $name = SystemMail::plain($this->plan->name, 60);
        $until = $notifiable->expires_at
            ? 'until '.$notifiable->localTime($notifiable->expires_at)->format('d M Y')
            : 'with no end date';

        return $this->mail($notifiable, $this->renewal ? "Your {$this->plan->name} plan was renewed" : "Your plan is now {$this->plan->name}")
            ->line($this->renewal ? "Your **{$name}** plan was renewed {$until}." : "Your administrator gave you the **{$name}** plan, {$until}.")
            ->line('**What it includes:** '.SystemMail::plain($this->plan->summary(), 300))
            ->action('Open your dashboard', route('dashboard'));
    }
}
