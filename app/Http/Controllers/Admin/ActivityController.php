<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Student activity for the admin (teacher): who works on their outreach, who
 * does not, and every recorded action. Read-only.
 */
class ActivityController extends Controller
{
    /** "Active" means at least one action in this many days. */
    private const ACTIVE_DAYS = 7;

    public function __invoke(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $userId = $request->integer('user') ?: null;
        $type = array_key_exists((string) $request->query('type'), ActivityLog::GROUPS) ? (string) $request->query('type') : null;
        $since = now()->subDays(self::ACTIVE_DAYS);

        // Actions done by an admin through "Login as user" are not the student's work.
        $own = fn ($query) => $query->where('by_admin', false);

        $students = User::query()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('username', 'like', $like));
            })
            ->withCount([
                'contacts',
                'contacts as hot_contacts_count' => fn ($q) => $q->where('status', 'hot'),
                'emailTemplates',
                'activityLogs as recent_activity_count' => fn ($q) => $own($q)->where('created_at', '>=', $since),
            ])
            ->withMax(['activityLogs as last_activity_at' => $own], 'created_at')
            ->withSum(['pageViews as screen_seconds' => fn ($q) => $q->where('started_at', '>=', $since)], 'visible_seconds')
            ->withSum(['pageViews as active_seconds' => fn ($q) => $q->where('started_at', '>=', $since)], 'active_seconds')
            ->withMax('pageViews as last_seen_at', 'last_seen_at')
            ->orderByDesc('last_activity_at')
            ->orderBy('name')
            ->paginate(25, ['*'], 'students')
            ->withQueryString();

        $sentRecently = EmailLog::query()
            ->join('email_accounts', 'email_accounts.id', '=', 'email_logs.email_account_id')
            ->whereIn('email_accounts.user_id', $students->pluck('id'))
            ->where('email_logs.direction', EmailLog::DIRECTION_OUT)
            ->whereIn('email_logs.status', [EmailLog::STATUS_SENT, EmailLog::STATUS_BOUNCED])
            ->where('email_logs.created_at', '>=', $since)
            ->groupBy('email_accounts.user_id')
            ->selectRaw('email_accounts.user_id as user_id, COUNT(*) as total')
            ->pluck('total', 'user_id')
            ->map(fn ($n) => (int) $n);

        $feed = ActivityLog::query()
            ->with('user:id,name,username')
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->when($type, fn ($query) => $query->where(fn ($q) => $q->where('action', $type)->orWhere('action', 'like', $type.'.%')))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.activity.index', [
            'students' => $students,
            'sentRecently' => $sentRecently,
            'feed' => $feed,
            'feedUser' => $userId ? User::find($userId, ['id', 'name']) : null,
            'type' => $type,
            'search' => $search,
            'activeDays' => self::ACTIVE_DAYS,
            'totals' => [
                'students' => User::count(),
                'active' => User::whereHas('activityLogs', fn ($q) => $own($q)->where('created_at', '>=', $since))->count(),
                'never' => User::whereDoesntHave('activityLogs', $own)->count(),
                'contacts' => Contact::count(),
                'templates' => EmailTemplate::count(),
            ],
        ]);
    }
}
