<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Admin\PendingWork;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Admin dashboard: platform statistics from the real tables. Mail figures come
 * from `email_logs`, which `mail:import-log` fills from the Postfix log.
 */
class DashboardController extends Controller
{
    private const TRAFFIC_DAYS = 14;

    public function __invoke(PendingWork $pendingWork): View
    {
        $now = now();

        $totalUsers = User::count();
        $suspendedUsers = User::where('is_active', false)->count();
        $expiredUsers = User::where('is_active', true)->whereNotNull('expires_at')->where('expires_at', '<=', $now)->count();

        $out = EmailLog::where('direction', EmailLog::DIRECTION_OUT);
        $in = EmailLog::where('direction', EmailLog::DIRECTION_IN);

        $delivery = (clone $out)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n);
        $sent = ($delivery[EmailLog::STATUS_SENT] ?? 0) + ($delivery[EmailLog::STATUS_BOUNCED] ?? 0);
        $bounced = $delivery[EmailLog::STATUS_BOUNCED] ?? 0;

        return view('admin.dashboard', [
            'pendingWork' => $pendingWork->open(),

            'totalUsers' => $totalUsers,
            'activeUsers' => $totalUsers - $suspendedUsers - $expiredUsers,
            'suspendedUsers' => $suspendedUsers,
            'expiredUsers' => $expiredUsers,
            'newThisMonth' => User::where('created_at', '>=', $now->copy()->startOfMonth())->count(),

            'totalAccounts' => EmailAccount::count(),
            'disabledAccounts' => EmailAccount::where('is_active', false)->count(),
            'totalDomains' => Domain::count(),

            'sentTotal' => $sent,
            'sentToday' => (clone $out)->whereIn('status', [EmailLog::STATUS_SENT, EmailLog::STATUS_BOUNCED])->where('created_at', '>=', today())->count(),
            'receivedTotal' => (clone $in)->count(),
            'receivedToday' => (clone $in)->where('created_at', '>=', today())->count(),
            'failedTotal' => $delivery[EmailLog::STATUS_FAILED] ?? 0,
            'bounceRate' => $sent > 0 ? round($bounced / $sent * 100, 1) : null,
            'delivery' => [
                ['label' => 'Delivered', 'value' => $delivery[EmailLog::STATUS_SENT] ?? 0, 'status' => 'good', 'icon' => 'bi-check-circle-fill'],
                ['label' => 'Queued', 'value' => $delivery[EmailLog::STATUS_QUEUED] ?? 0, 'status' => 'warning', 'icon' => 'bi-hourglass-split'],
                ['label' => 'Bounced', 'value' => $bounced, 'status' => 'serious', 'icon' => 'bi-arrow-return-left'],
                ['label' => 'Failed', 'value' => $delivery[EmailLog::STATUS_FAILED] ?? 0, 'status' => 'critical', 'icon' => 'bi-x-octagon-fill'],
            ],

            'storageUsedBytes' => (int) EmailAccount::sum('used_bytes'),
            'storageAllocatedMb' => (int) EmailAccount::sum('quota_mb'),
            'disk' => $this->disk(),

            'traffic' => $this->traffic(),
            'usersPerMonth' => $this->usersPerMonth(),
            'mailboxesPerDomain' => Domain::withCount('emailAccounts')->orderByDesc('email_accounts_count')->orderBy('name')->take(6)->get(),
            'recentUsers' => User::withCount('emailAccounts')->latest()->take(5)->get(),
        ]);
    }

    /**
     * Sent and received per day for the last TRAFFIC_DAYS days.
     *
     * @return list<array{date: Carbon, out: int, in: int}>
     */
    private function traffic(): array
    {
        $from = today()->subDays(self::TRAFFIC_DAYS - 1);

        $rows = EmailLog::query()
            ->selectRaw('DATE(created_at) as day, direction, COUNT(*) as total')
            ->where('created_at', '>=', $from)
            ->groupBy('day', 'direction')
            ->get();

        $byDay = [];
        foreach ($rows as $row) {
            $byDay[(string) $row->day][$row->direction] = (int) $row->total;
        }

        $days = [];
        for ($i = 0; $i < self::TRAFFIC_DAYS; $i++) {
            $date = $from->copy()->addDays($i);
            $key = $date->toDateString();
            $days[] = [
                'date' => $date,
                'out' => $byDay[$key][EmailLog::DIRECTION_OUT] ?? 0,
                'in' => $byDay[$key][EmailLog::DIRECTION_IN] ?? 0,
            ];
        }

        return $days;
    }

    /**
     * New users in each of the last 6 months (oldest first).
     *
     * @return list<array{label: string, value: int}>
     */
    private function usersPerMonth(): array
    {
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonths($i);
            $months[] = [
                'label' => $start->format('M Y'),
                'value' => User::whereBetween('created_at', [$start, $start->copy()->endOfMonth()])->count(),
            ];
        }

        return $months;
    }

    /**
     * Free space on the disk that stores the mailboxes (or the app disk before the
     * mail server is installed).
     *
     * @return array{free: float|null, total: float|null, path: string}
     */
    private function disk(): array
    {
        $vmail = (string) config('mailserver.vmail_path');
        $path = $vmail !== '' && is_dir($vmail) ? $vmail : base_path();

        $free = @disk_free_space($path);
        $total = @disk_total_space($path);

        return [
            'free' => $free === false ? null : $free,
            'total' => $total === false ? null : $total,
            'path' => $path === base_path() ? 'app disk' : $path,
        ];
    }
}
