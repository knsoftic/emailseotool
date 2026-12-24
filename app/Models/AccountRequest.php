<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request from a user with the "requester" role, either for a new user
 * with a mailbox (kind "user") or for one more mailbox for a user they
 * already have (kind "mailbox", user_id is that user). An admin approves it
 * (the system makes the passwords) or rejects it.
 */
class AccountRequest extends Model
{
    /** A new user with a mailbox. */
    public const KIND_USER = 'user';

    /** One more mailbox for one of the requester's users (user_id). */
    public const KIND_MAILBOX = 'mailbox';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** Most requests (of both kinds) one requester may have waiting at a time. */
    public const MAX_PENDING = 20;

    public const STATUSES = [
        self::PENDING => 'Pending',
        self::APPROVED => 'Approved',
        self::REJECTED => 'Rejected',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'kind' => self::KIND_USER,
        'status' => self::PENDING,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'kind',
        'requested_by',
        'name',
        'username',
        'email',
        'phone',
        'domain_id',
        'local_part',
        'mailbox',
        'note',
        'user_id', // set here only for a mailbox request (the user it is for)
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * The user who asked.
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<Domain, $this>
     */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }

    /**
     * The admin who approved or rejected it.
     *
     * @return BelongsTo<Admin, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    /**
     * The user created when it was approved; for a mailbox request, the user the mailbox is for.
     *
     * @return BelongsTo<User, $this>
     */
    public function createdUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The mailbox created when it was approved.
     *
     * @return BelongsTo<EmailAccount, $this>
     */
    public function emailAccount(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class);
    }

    /** One more mailbox for an existing user, not a new user. */
    public function isForMailbox(): bool
    {
        return $this->kind === self::KIND_MAILBOX;
    }

    /** @param  Builder<AccountRequest>  $query */
    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
