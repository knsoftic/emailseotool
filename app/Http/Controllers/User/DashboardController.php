<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\User;
use App\Services\GettingStarted;
use App\Services\UserUsage;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * User panel home: the user's mailboxes, mail counts, storage and limits,
 * and how the email campaigns are doing.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, GettingStarted $guide): View
    {
        $user = $request->user();
        $steps = $user->settings->guide_hidden ? [] : $guide->steps($user);
        $stepsDone = count(array_filter($steps, fn (array $s) => $s['done']));
        $user->load(['emailAccounts' => fn ($query) => $query->with('domain')->orderBy('email')]);

        $usage = UserUsage::for($user);
        $sentToday = $usage->sendingUsedToday();

        return view('user.dashboard', [
            'user' => $user,
            // Shown until every step is done or the user hides it.
            'guideSteps' => $stepsDone < count($steps) ? $steps : [],
            'guideDone' => $stepsDone,
            'accounts' => $user->emailAccounts,
            // Inbox counts come from the mail server (mail:sync-usage); null until synced.
            'inboxSynced' => $user->emailAccounts->whereNotNull('inbox_messages')->isNotEmpty(),
            'inboxTotal' => (int) $user->emailAccounts->sum('inbox_messages'),
            'unreadTotal' => (int) $user->emailAccounts->sum('inbox_unread'),
            'sentTotal' => $usage->sent(),
            'sentToday' => $sentToday,
            'receivedTotal' => $usage->received(),
            'receivedToday' => $usage->received(null, true),
            'usedBytes' => $usage->usedBytes(),
            'allocatedMb' => $usage->allocatedMb(),
            'sendPercent' => UserUsage::percent($sentToday, $user->daily_send_limit),
            'fullAccounts' => $user->emailAccounts->filter(fn ($account) => $account->usedPercent() >= 90),
            'expiresSoon' => $user->expires_at !== null && $user->expires_at->isFuture() && $user->expires_at->lte(now()->addDays(14)),
        ] + $this->campaigns($user));
    }

    /**
     * Campaign emails and replies today (the user's own day), the reply rate of
     * the last 30 days, the campaigns still running and the latest replies.
     *
     * @return array<string, mixed>
     */
    private function campaigns(User $user): array
    {
        $startOfDay = $user->localTime(now())->startOfDay()->setTimezone(config('app.timezone'));
        $recipients = fn () => CampaignRecipient::query()->whereIn('campaign_id', $user->campaigns()->select('id'));

        $sent30 = $recipients()->whereNotNull('sent_at')->where('sent_at', '>=', now()->subDays(30))
            ->whereIn('status', ['sent', 'delivered', 'replied', 'unsubscribed'])->count();
        $replied30 = $recipients()->whereNotNull('sent_at')->where('sent_at', '>=', now()->subDays(30))
            ->where('status', 'replied')->count();

        $running = $user->campaigns()
            ->whereIn('status', [Campaign::STATUS_SCHEDULED, Campaign::STATUS_SENDING, Campaign::STATUS_PAUSED])
            ->orderByRaw("case status when 'sending' then 0 when 'paused' then 1 else 2 end")
            ->latest('id')
            ->limit(5)
            ->withCount([
                'recipients as total_count',
                'recipients as pending_count' => fn ($q) => $q->where('status', 'pending'),
                'recipients as replied_count' => fn ($q) => $q->where('status', 'replied'),
            ])
            ->get();

        return [
            'hasCampaigns' => $user->campaigns()->exists(),
            'campaignSentToday' => $recipients()->where('sent_at', '>=', $startOfDay)->count(),
            'repliesToday' => $recipients()->where('replied_at', '>=', $startOfDay)->count(),
            'runningCount' => $user->campaigns()->whereIn('status', [Campaign::STATUS_SCHEDULED, Campaign::STATUS_SENDING])->count(),
            'pausedCount' => $user->campaigns()->where('status', Campaign::STATUS_PAUSED)->count(),
            'replyRate' => $sent30 > 0 ? round($replied30 / $sent30 * 100, 1) : null,
            'replied30' => $replied30,
            'sent30' => $sent30,
            'runningCampaigns' => $running,
            'latestReplies' => $recipients()->where('status', 'replied')
                ->with('campaign:id,name,email_account_id')
                ->latest('replied_at')
                ->limit(5)
                ->get(),
        ];
    }
}
