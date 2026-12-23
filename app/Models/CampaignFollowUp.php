<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One follow-up of a campaign: a template sent, in the same conversation, to
 * each contact who has not replied, $wait_days after the email before it.
 */
class CampaignFollowUp extends Model
{
    /** Most follow-ups a campaign can have. */
    public const MAX = 5;

    /** Longest wait between two emails, in days. */
    public const MAX_WAIT_DAYS = 30;

    /**
     * @var list<string>
     */
    protected $fillable = ['email_template_id', 'position', 'wait_days', 'body'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'wait_days' => 'integer',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<EmailTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }
}
