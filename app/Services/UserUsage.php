<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Models\User;
use App\Services\Mail\SendLimiter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Real usage figures for one user: mail counts from `email_logs` (filled by the
 * mail server integration) and storage from their mailboxes.
 */
class UserUsage
{
    public function __construct(private readonly User $user) {}

    public static function for(User $user): self
    {
        return new self($user);
    }

    /**
     * @param  list<int>|null  $accountIds  limit to these mailboxes (default: all of the user's)
     */
    public function sent(?array $accountIds = null, bool $todayOnly = false): int
    {
        return $this->logs($accountIds, $todayOnly)
            ->where('direction', EmailLog::DIRECTION_OUT)
            ->whereIn('status', [EmailLog::STATUS_SENT, EmailLog::STATUS_BOUNCED])
            ->count();
    }

    public function received(?array $accountIds = null, bool $todayOnly = false): int
    {
        return $this->logs($accountIds, $todayOnly)->where('direction', EmailLog::DIRECTION_IN)->count();
    }

    /**
     * Emails counted against the daily sending limit today. The limit itself is
     * enforced with the counter Postfix's policy service keeps; the mail log is
     * the fallback for mail it did not count (it can only be higher, never lower).
     */
    public function sendingUsedToday(): int
    {
        $logged = $this->logs(null, true)
            ->where('direction', EmailLog::DIRECTION_OUT)
            ->whereIn('status', [EmailLog::STATUS_QUEUED, EmailLog::STATUS_SENT, EmailLog::STATUS_BOUNCED])
            ->count();

        return max($logged, app(SendLimiter::class)->usedToday($this->user));
    }

    public function allocatedMb(): int
    {
        return (int) $this->user->emailAccounts->sum('quota_mb');
    }

    public function usedBytes(): int
    {
        return (int) $this->user->emailAccounts->sum('used_bytes');
    }

    /** 0-100, share of a limit that is used. */
    public static function percent(int|float $used, int|float $limit): int
    {
        return $limit > 0 ? (int) min(100, round($used / $limit * 100)) : 0;
    }

    /**
     * @param  list<int>|null  $accountIds
     * @return Builder<EmailLog>
     */
    private function logs(?array $accountIds, bool $todayOnly): Builder
    {
        $ids = $accountIds ?? $this->user->emailAccounts->pluck('id')->all();

        return EmailLog::query()
            ->whereIn('email_account_id', $ids)
            ->when($todayOnly, fn ($query) => $query->where('created_at', '>=', today()));
    }
}
