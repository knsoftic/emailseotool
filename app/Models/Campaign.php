<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One template sent from one mailbox to the contacts picked for it.
 */
class Campaign extends Model
{
    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_SENDING = 'sending';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** Emails an hour the user can choose; few at first keeps a new domain out of spam. */
    public const SPEEDS = [10, 20, 30, 60, 120];

    public const MAX_RECIPIENTS = 500;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'email_account_id', 'email_template_id', 'name', 'subject', 'body', 'filters', 'send_to', 'per_hour',
        'status', 'scheduled_at', 'next_send_at', 'started_at', 'completed_at', 'notice',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'per_hour' => 'integer',
            'scheduled_at' => 'datetime',
            'next_send_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<EmailAccount, $this> the first mailbox chosen (see senders()) */
    public function emailAccount(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class);
    }

    /**
     * The mailboxes the emails go out from: each email from one of them, in
     * turn, in random order.
     *
     * @return BelongsToMany<EmailAccount, $this>
     */
    public function senders(): BelongsToMany
    {
        return $this->belongsToMany(EmailAccount::class, 'campaign_email_account')->orderBy('email');
    }

    /**
     * The sending mailboxes (the first mailbox for a campaign without a list).
     *
     * @return Collection<int, EmailAccount>
     */
    public function sendingAccounts(): Collection
    {
        $this->loadMissing('senders.domain', 'emailAccount.domain');

        if ($this->senders->isNotEmpty()) {
            return $this->senders;
        }

        return new Collection(array_filter([$this->emailAccount]));
    }

    /** @return BelongsTo<EmailTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    /** @return HasMany<CampaignRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    /**
     * Follow-ups, in order: sent in the same conversation to contacts who did not reply.
     *
     * @return HasMany<CampaignFollowUp, $this>
     */
    public function followUps(): HasMany
    {
        return $this->hasMany(CampaignFollowUp::class)->orderBy('position');
    }

    /** The follow-up at this position (1 = first), if the campaign has it. */
    public function followUpAt(int $position): ?CampaignFollowUp
    {
        return $this->followUps->firstWhere('position', $position);
    }

    /** Follow-ups go out for this campaign now (not paused or stopped). */
    public function followUpsRun(): bool
    {
        return in_array($this->status, [self::STATUS_SCHEDULED, self::STATUS_SENDING, self::STATUS_COMPLETED], true);
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_SCHEDULED, self::STATUS_SENDING], true);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true);
    }

    /** Seconds between two emails at the chosen speed. */
    public function interval(): int
    {
        return (int) ceil(3600 / max(1, $this->per_hour));
    }

    /**
     * Recipients per status.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $counts = array_fill_keys(CampaignRecipient::STATUSES, 0);
        foreach ($this->recipients()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status') as $status => $total) {
            $counts[$status] = (int) $total;
        }

        return $counts;
    }
}
