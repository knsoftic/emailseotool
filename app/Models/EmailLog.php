<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sent or received email and the real result from the mail server.
 */
class EmailLog extends Model
{
    public const DIRECTION_IN = 'in';

    public const DIRECTION_OUT = 'out';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_BOUNCED = 'bounced';

    public const STATUS_RECEIVED = 'received';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'email_account_id',
        'queue_id',
        'direction',
        'message_id',
        'from_email',
        'to_email',
        'subject',
        'status',
        'smtp_response',
    ];

    /**
     * @return BelongsTo<EmailAccount, $this>
     */
    public function emailAccount(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class);
    }
}
