<?php

namespace App\Services;

use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\PageView;
use App\Models\User;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What one user did, read-only: the same figures for the admin and for the
 * teacher the user belongs to. Who may see them is checked by the caller.
 */
class StudentData
{
    public const RANGES = [1 => 'Today', 7 => '7 days', 30 => '30 days'];

    private const LATEST = 50;

    /**
     * Contacts with the filters of the page's address (search, status).
     *
     * @return array<string, mixed>
     */
    public function contacts(User $user, Request $request): array
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Contact::STATUSES)],
        ]);
        $search = trim((string) $request->query('search', ''));

        $contacts = $user->contacts()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes(mb_strtolower($search), '\\%_').'%';
                $query->where(fn ($q) => $q->where('domain', 'like', $like)
                    ->orWhereRaw('LOWER(emails) like ?', [$like])
                    ->orWhere('site_name', 'like', $like)
                    ->orWhere('niche', 'like', $like));
            })
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return [
            'contacts' => $contacts,
            'counts' => $user->contacts()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n),
            'search' => $search,
        ];
    }

    /**
     * Campaigns, newest first, with their recipients per status.
     *
     * @return array<string, mixed>
     */
    public function campaigns(User $user): array
    {
        $campaigns = $user->campaigns()->with('emailAccount', 'senders')->latest()->paginate(20);

        return ['campaigns' => $campaigns, 'counts' => CampaignRecipient::countsFor($campaigns->pluck('id'))];
    }

    /**
     * Screen time by day, by page and the latest pages, for today, 7 or 30
     * days (days in the display timezone).
     *
     * @return array<string, mixed>
     */
    public function screenTime(User $user, int $days): array
    {
        $days = array_key_exists($days, self::RANGES) ? $days : 7;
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

        return [
            'days' => $days,
            'ranges' => self::RANGES,
            'totals' => ['screen' => $screen, 'active' => $active, 'idle' => max(0, $screen - $active), 'pages' => $views->count()],
            'byDay' => array_values($byDay),
            'byPage' => $byPage,
            'latest' => $views->take(self::LATEST),
            'lastSeen' => $user->pageViews()->max('last_seen_at'),
            'idleAfter' => (int) config('screentime.idle_after_seconds'),
        ];
    }
}
