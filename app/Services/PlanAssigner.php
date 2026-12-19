<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\User;
use App\Support\Format;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Gives a plan to a user: the plan's storage, sending, mailbox and contact
 * limits are copied onto the user, and the account expiry moves to the end
 * of the plan.
 *
 * A new user gets the default plan (Plan::default()), if there is one.
 *
 * The same plan again while it still runs is a renewal: the days are added
 * to the current end date. Any other case starts the plan today.
 */
class PlanAssigner
{
    /**
     * @param  string  $field  Form field that gets the error message.
     *
     * @throws ValidationException When the user's mailboxes already have more quota than the plan's storage.
     */
    public function give(User $user, Plan $plan, string $field = 'plan_id'): void
    {
        $this->ensureStorageFits($user, $plan, $field);

        $user->forceFill([
            'plan_id' => $plan->id,
            'storage_limit_mb' => $plan->storage_limit_mb,
            'daily_send_limit' => $plan->daily_send_limit,
            'mailbox_limit' => $plan->mailbox_limit,
            'contact_limit' => $plan->contact_limit,
            'expires_at' => $plan->endsAt($this->startOf($user, $plan)),
        ])->save();
    }

    /** Gives the default plan, if there is one; returns it. */
    public function giveDefault(User $user): ?Plan
    {
        $plan = Plan::default();
        if ($plan !== null) {
            $this->give($user, $plan);
        }

        return $plan;
    }

    /** True when giving $plan now adds to the end date instead of starting today. */
    public function isRenewal(User $user, Plan $plan): bool
    {
        return $user->plan_id === $plan->id
            && $plan->duration_days !== null
            && $user->expires_at !== null
            && $user->expires_at->isFuture();
    }

    /** Where the plan's days are counted from. */
    public function startOf(User $user, Plan $plan): Carbon
    {
        return $this->isRenewal($user, $plan)
            ? $user->expires_at->copy()->startOfDay()
            : Carbon::now()->startOfDay();
    }

    /**
     * New limits of an edited plan for the users who have it. The account
     * expiry is not touched. Users whose mailboxes already have more quota
     * than the new storage keep their old limits.
     *
     * @return array{updated: int, skipped: list<string>}
     */
    public function applyLimitsToUsers(Plan $plan): array
    {
        $updated = 0;
        $skipped = [];

        foreach ($plan->users()->orderBy('name')->get() as $user) {
            if ($user->allocatedQuotaMb() > $plan->storage_limit_mb) {
                $skipped[] = $user->name;

                continue;
            }

            $user->forceFill([
                'storage_limit_mb' => $plan->storage_limit_mb,
                'daily_send_limit' => $plan->daily_send_limit,
                'mailbox_limit' => $plan->mailbox_limit,
                'contact_limit' => $plan->contact_limit,
            ])->save();
            $updated++;
        }

        return ['updated' => $updated, 'skipped' => $skipped];
    }

    /**
     * @throws ValidationException
     */
    private function ensureStorageFits(User $user, Plan $plan, string $field): void
    {
        if (! $user->exists) {
            return;
        }

        $allocated = $user->allocatedQuotaMb();
        if ($plan->storage_limit_mb < $allocated) {
            throw ValidationException::withMessages([
                $field => "{$user->name}'s mailboxes already have ".Format::megabytes($allocated).' of quota, more than the '
                    .Format::megabytes($plan->storage_limit_mb)." of the plan \"{$plan->name}\". Lower their mailbox quotas first.",
            ]);
        }
    }
}
