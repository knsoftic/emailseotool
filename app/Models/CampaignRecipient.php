<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One email of a campaign and what happened to it.
 *
 * pending: not sent yet · sent: our mail server took it · delivered: the
 * receiving server took it · failed: refused or bounced · replied: an answer
 * arrived · unsubscribed: asked for no more emails · cancelled: the campaign
 * was stopped before it was sent.
 */
class CampaignRecipient extends Model
{
    public const STATUSES = ['pending', 'sent', 'delivered', 'failed', 'replied', 'unsubscribed', 'cancelled'];

    public const MAX_ATTEMPTS = 3;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'contact_id', 'email_account_id', 'email', 'domain', 'site_name', 'status', 'attempts', 'message_id', 'token', 'error',
        'sent_at', 'delivered_at', 'replied_at', 'reply_uid', 'reply_subject', 'unsubscribed_at',
        'follow_ups_sent', 'next_follow_up_at', 'last_follow_up_at', 'follow_up_stopped', 'thread_ids',
    ];

    /** Why follow-ups ended early, as shown in the report. */
    public const FOLLOW_UP_STOPS = [
        'replied' => 'Replied',
        'failed' => 'Not delivered',
        'unsubscribed' => 'Unsubscribed',
        'stopped' => 'Stopped by you',
        'error' => 'Could not be sent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'email_account_id' => 'integer',
            'reply_uid' => 'integer',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'replied_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
            'follow_ups_sent' => 'integer',
            'next_follow_up_at' => 'datetime',
            'last_follow_up_at' => 'datetime',
            'thread_ids' => 'array',
        ];
    }

    /**
     * Message-IDs of every email sent to this recipient, first email first.
     *
     * @return list<string>
     */
    public function threadMessageIds(): array
    {
        return array_values(array_filter(array_merge([$this->message_id], (array) $this->thread_ids)));
    }

    /**
     * Recipients per campaign and status.
     *
     * @param  Collection<int, int>  $campaignIds
     * @return Collection<int, Collection<string, int>>
     */
    public static function countsFor(Collection $campaignIds): Collection
    {
        return static::query()
            ->whereIn('campaign_id', $campaignIds)
            ->selectRaw('campaign_id, status, count(*) as total')
            ->groupBy('campaign_id', 'status')
            ->toBase()
            ->get()
            ->groupBy('campaign_id')
            ->map(fn (Collection $rows) => $rows->pluck('total', 'status')->map(fn ($n) => (int) $n));
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<EmailAccount, $this> the mailbox this email went out from */
    public function emailAccount(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
