<?php

namespace App\Models;

use App\Support\Format;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Subscription plan (Phase 7): storage, daily sending limit and length.
 * Given to users by an admin; see App\Services\PlanAssigner.
 */
class Plan extends Model
{
    /** Longest plan, in days (about ten years). */
    public const MAX_DAYS = 3660;

    protected $fillable = [
        'name',
        'description',
        'storage_limit_mb',
        'daily_send_limit',
        'duration_days',
    ];

    protected function casts(): array
    {
        return [
            'storage_limit_mb' => 'integer',
            'daily_send_limit' => 'integer',
            'duration_days' => 'integer',
        ];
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

    /** "2 GB storage · 100 emails a day · 30 days" */
    public function summary(): string
    {
        return Format::megabytes($this->storage_limit_mb).' storage · '
            .number_format($this->daily_send_limit).' emails a day · '
            .$this->durationLabel();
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
