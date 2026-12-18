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

    /** What the site sells. */
    public const POST_TYPES = [
        'guest_post' => 'Guest post',
        'link_insertion' => 'Link insertion',
        'both' => 'Both',
    ];

    public const MAX_EMAILS = 10;

    /** The user's own fields on one contact. */
    public const MAX_EXTRA = 20;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'website',
        'domain',
        'site_name',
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
        'post_type',
        'status',
        'notes',
        'extra',
        'unsubscribed_at',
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
            'unsubscribed_at' => 'datetime',
            'extra' => 'array',
        ];
    }

    /**
     * The user's own fields, name => value.
     *
     * @return array<string, string>
     */
    public function extraFields(): array
    {
        return array_filter((array) $this->extra, fn ($value, $name) => is_string($name) && $name !== '' && (string) $value !== '', ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Cleans own fields: trimmed names (max 40) and values (max 500), empty ones
     * dropped, at most MAX_EXTRA. Null when nothing is left.
     *
     * @param  array<mixed, mixed>  $fields
     * @return array<string, string>|null
     */
    public static function cleanExtra(array $fields): ?array
    {
        $clean = [];
        foreach ($fields as $name => $value) {
            $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $name) ?? ''), 0, 40);
            $value = mb_substr(trim(preg_replace('/[ \t]+/u', ' ', (string) $value) ?? ''), 0, 500);
            if ($name !== '' && $value !== '' && count($clean) < self::MAX_EXTRA) {
                $clean[$name] = $value;
            }
        }

        return $clean === [] ? null : $clean;
    }

    public function postTypeLabel(): ?string
    {
        return self::POST_TYPES[$this->post_type] ?? null;
    }

    /** The site's name, or its domain when no name is saved. */
    public function displayName(): string
    {
        return $this->site_name ?: (string) $this->domain;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
