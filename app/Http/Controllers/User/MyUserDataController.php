<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Marketing\TemplatePreview;
use App\Services\StudentData;
use App\Services\UserUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * User panel, users with a role such as "Teacher": what they see of one of
 * their own users, read-only. Each page needs its permission from Admin >
 * Roles (the routes ask for it); a user who belongs to somebody else is
 * "not found" on every one of them.
 */
class MyUserDataController extends Controller
{
    public function show(Request $request, User $member): View
    {
        $this->ensureMine($request, $member);
        $me = $request->user();
        $usage = UserUsage::for($member->load(['plan', 'emailAccounts' => fn ($query) => $query->orderBy('email')]));

        return view('user.my-users.show', [
            'member' => $member,
            // Only what the role allows is asked for at all.
            'numbers' => $me->may('team.numbers') ? [
                'today' => $usage->sendingUsedToday(),
                'sent' => $usage->sent(),
                'received' => $usage->received(),
            ] : null,
            'contacts' => $me->may('team.contacts') ? $member->contacts()->count() : null,
            'templates' => $me->may('team.templates') ? $member->emailTemplates()->count() : null,
            'campaigns' => $me->may('team.campaigns') ? $member->campaigns()->count() : null,
            'recentActivity' => $me->may('team.activity') ? $this->activityOf($member, $me)->limit(8)->get() : null,
        ]);
    }

    public function contacts(Request $request, User $member, StudentData $data): View
    {
        $this->ensureMine($request, $member);

        return view('user.my-users.contacts', ['user' => $member] + $data->contacts($member, $request));
    }

    public function templates(Request $request, User $member): View
    {
        $this->ensureMine($request, $member);

        return view('user.my-users.templates', [
            'user' => $member,
            'templates' => $member->emailTemplates()->latest('updated_at')->paginate(25),
        ]);
    }

    public function template(Request $request, User $member, EmailTemplate $template): View
    {
        $this->ensureMine($request, $member);
        abort_unless($template->user_id === $member->id, 404);

        return view('user.my-users.template', ['user' => $member, 'template' => $template]);
    }

    public function templatePreview(Request $request, User $member, EmailTemplate $template, TemplatePreview $preview): Response
    {
        $this->ensureMine($request, $member);
        abort_unless($template->user_id === $member->id, 404);

        return $preview->response($template, null, $member);
    }

    public function campaigns(Request $request, User $member, StudentData $data): View
    {
        $this->ensureMine($request, $member);

        return view('user.my-users.campaigns', ['user' => $member] + $data->campaigns($member));
    }

    public function activity(Request $request, User $member): View
    {
        $this->ensureMine($request, $member);

        return view('user.my-users.activity', [
            'user' => $member,
            'feed' => $this->activityOf($member, $request->user())->paginate(30),
        ]);
    }

    public function screenTime(Request $request, User $member, StudentData $data): View
    {
        $this->ensureMine($request, $member);

        return view('user.my-users.screen-time', ['user' => $member, 'student' => $member] + $data->screenTime($member, $request->integer('days')));
    }

    /**
     * The user's own actions, newest first. Their texts name contacts,
     * templates, campaigns and the login email, so each kind needs the
     * permission for that data as well.
     *
     * @return HasMany<ActivityLog, User>
     */
    private function activityOf(User $member, User $me): HasMany
    {
        $hidden = array_keys(array_filter([
            'contact' => ! $me->may('team.contacts'),
            'template' => ! $me->may('team.templates'),
            // "x@site.com unsubscribed (campaign ...)": a contact as well.
            'campaign.unsubscribed' => ! $me->may('team.contacts'),
            'campaign' => ! $me->may('team.campaigns'),
            'security' => ! $me->may('team.email'),
        ]));

        return $member->activityLogs()
            // What an admin did through "Login as user" is not the user's work.
            ->where('by_admin', false)
            ->where(function (Builder $query) use ($hidden) {
                foreach ($hidden as $kind) {
                    $query->where('action', '!=', $kind)->where('action', 'not like', $kind.'.%');
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /** Only their own users; anyone else is "not found". */
    private function ensureMine(Request $request, User $member): void
    {
        abort_unless((int) $member->requester_id === $request->user()->id, 404);
    }
}
