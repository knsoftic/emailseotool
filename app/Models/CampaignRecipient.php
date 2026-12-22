<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        ];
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
