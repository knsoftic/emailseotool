<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageView;
use App\Models\User;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One student's screen time in the user panel: by day, by page and the
 * latest pages, for today, 7 or 30 days (days in the display timezone).
 */
class ScreenTimeController extends Controller
{
    public const RANGES = [1 => 'Today', 7 => '7 days', 30 => '30 days'];

    private const LATEST = 50;

    public function __invoke(Request $request, User $user): View
    {
        $days = array_key_exists($request->integer('days'), self::RANGES) ? $request->integer('days') : 7;
        $today = now(Format::displayTimezone())->startOfDay();
        $from = $today->copy()->subDays($days - 1);

        $views = $user->pageViews()
            ->where('started_at', '>=', $from->copy()->utc())
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->get();

        // Newest day first, every day of the range shown (also days without time).
        $byDay = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $today->copy()->subDays($i);
            $byDay[$date->toDateString()] = ['date' => $date, 'screen' => 0, 'active' => 0, 'pages' => 0, 'first' => null, 'last' => null];
        }

        foreach ($views as $view) {
            $key = Format::local($view->started_at)->toDateString();
            if (! isset($byDay[$key])) {
                continue;
            }
            $day = &$byDay[$key];
            $day['screen'] += $view->visible_seconds;
            $day['active'] += $view->active_seconds;
            $day['pages']++;
            $day['first'] = $day['first'] === null || $view->started_at->lt($day['first']) ? $view->started_at : $day['first'];
            $day['last'] = $day['last'] === null || $view->last_seen_at->gt($day['last']) ? $view->last_seen_at : $day['last'];
            unset($day);
        }

        $byPage = $views->groupBy(fn (PageView $view) => $view->label())
            ->map(fn ($group, $label) => [
                'label' => $label,
                'views' => $group->count(),
                'screen' => (int) $group->sum('visible_seconds'),
                'active' => (int) $group->sum('active_seconds'),
            ])
            ->sortByDesc('screen')
            ->values();

        $screen = (int) $views->sum('visible_seconds');
        $active = (int) $views->sum('active_seconds');

        return view('admin.activity.screen-time', [
            'student' => $user,
            'days' => $days,
            'ranges' => self::RANGES,
            'totals' => ['screen' => $screen, 'active' => $active, 'idle' => max(0, $screen - $active), 'pages' => $views->count()],
            'byDay' => array_values($byDay),
            'byPage' => $byPage,
            'latest' => $views->take(self::LATEST),
            'lastSeen' => $user->pageViews()->max('last_seen_at'),
            'idleAfter' => (int) config('screentime.idle_after_seconds'),
        ]);
    }
}
