<?php

namespace App\Models;

use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Email marketing: one website the user reaches out to, with its emails and
 * guest-post details (DA, DR, spam score, price, ...).
 */
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    public const STATUSES = ['hot', 'warm', 'cold'];

    public const LINK_TYPES = ['dofollow', 'nofollow'];

    public const MAX_EMAILS = 10;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'website',
        'domain',
        'emails',
        'contact_name',
        'category',
        'niche',
        'da',
        'dr',
        'spam_score',
        'performance',
        'traffic',
        'price',
        'link_type',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'emails' => 'array',
            'da' => 'integer',
            'dr' => 'integer',
            'spam_score' => 'integer',
            'performance' => 'integer',
            'traffic' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
