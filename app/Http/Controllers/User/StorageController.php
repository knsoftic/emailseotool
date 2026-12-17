<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\UserUsage;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * User panel: storage limit, quota per mailbox, mail stored and daily sending use.
 */
class StorageController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $user->load(['emailAccounts' => fn ($query) => $query->orderByDesc('quota_mb')->orderBy('email')]);

        $usage = UserUsage::for($user);
        $allocated = $usage->allocatedMb();
        $usedBytes = $usage->usedBytes();
        $sentToday = $usage->sendingUsedToday();

        return view('user.storage', [
            'user' => $user,
            'accounts' => $user->emailAccounts,
            'allocatedMb' => $allocated,
            'usedBytes' => $usedBytes,
            'freeMb' => max(0, $user->storage_limit_mb - $allocated),
            'allocatedPercent' => UserUsage::percent($allocated, $user->storage_limit_mb),
            'usedPercent' => UserUsage::percent($usedBytes, $allocated * 1048576),
            'sentToday' => $sentToday,
            'sendPercent' => UserUsage::percent($sentToday, $user->daily_send_limit),
        ]);
    }
}
