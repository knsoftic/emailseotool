<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\UserUsage;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * User panel home: the user's mailboxes, mail counts, storage and limits.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $user->load(['emailAccounts' => fn ($query) => $query->with('domain')->orderBy('email')]);

        $usage = UserUsage::for($user);
        $sentToday = $usage->sendingUsedToday();

        return view('user.dashboard', [
            'user' => $user,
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
        ]);
    }
}
