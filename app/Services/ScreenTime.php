<?php

namespace App\Services;

use App\Models\PageView;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Screen time of students in the user panel. A row is made when a page of
 * the panel is shown; the browser then reports seconds on screen and
 * seconds with mouse/keyboard (public/js/screen-time.js).
 *
 * An admin using "Login as user" is not recorded: that is not the student.
 */
class ScreenTime
{
    /** Seconds a report may be ahead of the server clock (network delay). */
    private const SLACK = 10;

    /** A page open longer than this stops counting (a tab left open for days). */
    private const MAX_HOURS = 24;

    public static function start(Request $request): ?PageView
    {
        $user = $request->user('web');
        if (! $user instanceof User || Impersonation::active()) {
            return null;
        }

        $now = now();

        return $user->pageViews()->create([
            'route' => Str::limit((string) $request->route()?->getName(), 100, '') ?: null,
            'path' => Str::limit('/'.ltrim($request->path(), '/'), 255, ''),
            'started_at' => $now,
            'last_seen_at' => $now,
        ]);
    }

    /**
     * Adds a report. The seconds can never be more than the time that really
     * passed since the last report, so a changed script cannot add hours.
     */
    public static function record(PageView $view, int $visible, int $active): void
    {
        $now = now();
        if ($view->started_at->lt($now->copy()->subHours(self::MAX_HOURS))) {
            return;
        }

        $passed = max(0, (int) $view->last_seen_at->diffInSeconds($now, false)) + self::SLACK;
        $visible = min(max(0, $visible), $passed);
        $active = min(max(0, $active), $visible);

        PageView::query()->whereKey($view->getKey())->toBase()->incrementEach(
            ['visible_seconds' => $visible, 'active_seconds' => $active],
            ['last_seen_at' => $now],
        );
    }
}
