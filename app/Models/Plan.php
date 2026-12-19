<?php

namespace App\Models;

use App\Support\Format;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Subscription plan (Phase 7): price, storage, daily sending limit, number
 * of mailboxes and contacts, and length. Given to users by an admin (see
 * App\Services\PlanAssigner); the default plan goes to every new user.
 */
class Plan extends Model
{
    /** Longest plan, in days (about ten years). */
    public const MAX_DAYS = 3660;

    protected $fillable = [
        'name',
        'description',
        'price',
        'storage_limit_mb',
        'daily_send_limit',
        'mailbox_limit',
        'contact_limit',
        'duration_days',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'storage_limit_mb' => 'integer',
            'daily_send_limit' => 'integer',
            'mailbox_limit' => 'integer',
            'contact_limit' => 'integer',
            'duration_days' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    /** The plan every new user gets, if one is chosen. */
    public static function default(): ?self
    {
        return self::query()->where('is_default', true)->first();
    }

    /** Make this the default plan (and no other). */
    public function makeDefault(): void
    {
        DB::transaction(function () {
            self::query()->whereKeyNot($this->id)->where('is_default', true)->update(['is_default' => false]);
            $this->forceFill(['is_default' => true])->save();
        });
    }

    /** "Free", "Rs 1,500 / 30 days" or "Rs 1,500 once". */
    public function priceLabel(): string
    {
        if ($this->price === 0 || $this->price === null) {
            return 'Free';
        }

        $amount = config('plans.currency').' '.number_format($this->price);

        return $this->duration_days === null ? $amount.' once' : $amount.' / '.$this->durationLabel();
    }

    /** "3 mailboxes", "1 mailbox", "Unlimited mailboxes". */
    public static function limitLabel(?int $limit, string $thing): string
    {
        if ($limit === null) {
            return 'Unlimited '.Str::plural($thing);
        }

        return number_format($limit).' '.Str::plural($thing, $limit);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** "30 days", "1 year", or "No end date". */
    public function durationLabel(): string
    {
        $days = $this->duration_days;

        return match (true) {
            $days === null => 'No end date',
            $days % 365 === 0 => ($days / 365).' '.($days === 365 ? 'year' : 'years'),
            default => $days.' '.($days === 1 ? 'day' : 'days'),
        };
    }

    /** "Rs 1,500 / 30 days · 2 GB storage · 100 emails a day · 1 mailbox · 1,000 contacts" */
    public function summary(): string
    {
        return implode(' · ', array_filter([
            $this->priceLabel(),
            $this->price > 0 ? null : $this->durationLabel(), // a paid plan's length is in its price
            Format::megabytes($this->storage_limit_mb).' storage',
            number_format($this->daily_send_limit).' emails a day',
            self::limitLabel($this->mailbox_limit, 'mailbox'),
            self::limitLabel($this->contact_limit, 'contact'),
        ]));
    }

    /**
     * The end of the plan when it starts on $start: the end of the day,
     * duration_days later; null for a plan with no end date.
     */
    public function endsAt(CarbonInterface $start): ?Carbon
    {
        if ($this->duration_days === null) {
            return null;
        }

        return Carbon::instance($start)->addDays($this->duration_days)->endOfDay();
    }
}
