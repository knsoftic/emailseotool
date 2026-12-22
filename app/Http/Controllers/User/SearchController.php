<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The search box at the top: the user's contacts, campaigns, templates and
 * mailboxes that contain the words, each group with a link to see more.
 */
class SearchController extends Controller
{
    /** Results shown per group. */
    private const PER_GROUP = 8;

    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $q = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $request->query('q')) ?? ''), 0, 100);

        $groups = null;
        if (mb_strlen($q) >= 2) {
            $like = '%'.addcslashes($q, '%_\\').'%';

            $contacts = $user->contacts()->where(fn ($w) => $w
                ->where('domain', 'like', $like)
                ->orWhere('website', 'like', $like)
                ->orWhere('site_name', 'like', $like)
                ->orWhere('emails', 'like', '%'.addcslashes(mb_strtolower($q), '%_\\').'%')
                ->orWhere('contact_name', 'like', $like)
                ->orWhere('niche', 'like', $like)
                ->orWhere('notes', 'like', $like));
            $campaigns = $user->campaigns()->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('subject', 'like', $like));
            $templates = $user->emailTemplates()->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('subject', 'like', $like));
            $mailboxes = $user->emailAccounts()->where('email', 'like', $like);

            $groups = [
                'contacts' => [(clone $contacts)->count(), $contacts->orderBy('domain')->limit(self::PER_GROUP)->get()],
                'campaigns' => [(clone $campaigns)->count(), $campaigns->latest('id')->limit(self::PER_GROUP)->get()],
                'templates' => [(clone $templates)->count(), $templates->orderBy('name')->limit(self::PER_GROUP)->get()],
                'mailboxes' => [(clone $mailboxes)->count(), $mailboxes->orderBy('email')->limit(self::PER_GROUP)->get()],
            ];
        }

        return view('user.search', [
            'q' => $q,
            'groups' => $groups,
            'total' => $groups === null ? 0 : array_sum(array_map(fn ($g) => $g[0], $groups)),
            'perGroup' => self::PER_GROUP,
        ]);
    }
}
