<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One RapidAPI source of SEO scores (App\Services\Seo\RapidApiPool).
 * `quota` requests are allowed per `quota_period` (day or calendar month);
 * when they are used up, or RapidAPI says the plan's quota is over, the
 * source waits until the next day or month and then works again by itself.
 */
class SeoApiProvider extends Model
{
    /** Scores a source can give => label. DA and DR are the main ones. */
    public const METRICS = ['da' => 'DA', 'pa' => 'PA', 'spam' => 'Spam', 'dr' => 'DR'];

    public const PERIODS = ['day' => 'per day', 'month' => 'per month'];

    /** @var list<string> */
    protected $fillable = [
        'name', 'link', 'host', 'method', 'path', 'query_param', 'body_field', 'body_list',
        'metrics', 'quota', 'quota_period', 'enabled', 'used', 'period_starts_at', 'paused_until',
        'last_error', 'last_used_at', 'last_ok_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'metrics' => 'array',
            'body_list' => 'boolean',
            'enabled' => 'boolean',
            'quota' => 'integer',
            'used' => 'integer',
            'period_starts_at' => 'datetime',
            'paused_until' => 'datetime',
            'last_used_at' => 'datetime',
            'last_ok_at' => 'datetime',
        ];
    }

    public function periodStart(?Carbon $at = null): Carbon
    {
        $at = ($at ?? now())->copy();

        return $this->quota_period === 'day' ? $at->startOfDay() : $at->startOfMonth();
    }

    public function nextPeriodStart(?Carbon $at = null): Carbon
    {
        $start = $this->periodStart($at);

        return $this->quota_period === 'day' ? $start->addDay() : $start->addMonthNoOverflow();
    }

    /** A new day or month: the count starts again and a pause from the last one ends. */
    public function refreshPeriod(): void
    {
        $start = $this->periodStart();
        if ($this->period_starts_at === null || $this->period_starts_at->lt($start)) {
            $this->used = 0;
            $this->period_starts_at = $start;
        }
        if ($this->paused_until !== null && $this->paused_until->lte(now())) {
            $this->paused_until = null;
        }
        if ($this->isDirty()) {
            $this->save();
        }
    }

    public function remaining(): int
    {
        return max(0, $this->quota - $this->used);
    }

    public function isPaused(): bool
    {
        return $this->paused_until !== null && $this->paused_until->isFuture();
    }

    /** Switched on, not waiting, and requests left in this day or month. */
    public function isAvailable(): bool
    {
        $this->refreshPeriod();

        return $this->enabled && ! $this->isPaused() && $this->remaining() > 0;
    }

    public function pauseUntilNextPeriod(string $reason): void
    {
        $this->forceFill(['paused_until' => $this->nextPeriodStart(), 'last_error' => mb_substr($reason, 0, 255)])->save();
    }

    /**
     * The asked metrics this source gives.
     *
     * @param  list<string>  $metrics
     * @return list<string>
     */
    public function covers(array $metrics): array
    {
        return array_values(array_intersect($metrics, (array) $this->metrics));
    }

    /** Status for the admin page. */
    public function statusLabel(): string
    {
        return match (true) {
            ! $this->enabled => 'Off',
            $this->isPaused() => 'Paused until '.$this->paused_until->format('d M, H:i'),
            $this->remaining() === 0 => 'Limit used, starts again '.$this->nextPeriodStart()->format('d M'),
            default => 'Ready',
        };
    }
}
