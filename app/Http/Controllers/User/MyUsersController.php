<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AccountRequest;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\User;
use App\Services\Marketing\TemplateSharer;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * User panel, users with a role such as "Teacher": the users who belong to
 * them (asked for by them, or moved to them by the admin). As far as the role
 * allows, they share their templates with them and ask for more mailboxes for
 * them; the admin approves each mailbox. What they see of each one is in
 * MyUserDataController.
 */
class MyUsersController extends Controller
{
    /** Local part of the mailbox, as in the admin panel. */
    private const LOCAL_PART_REGEX = '/^[a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?$/';

    public function index(Request $request): View
    {
        $me = $request->user();

        $members = $me->requestedUsers()
            ->with(['emailAccounts' => fn ($query) => $query->orderBy('email')->select(['id', 'user_id', 'email', 'is_active'])])
            ->orderBy('name')
            ->get();

        $pendingMailboxes = AccountRequest::query()
            ->where('requested_by', $me->id)
            ->where('kind', AccountRequest::KIND_MAILBOX)
            ->pending()
            ->whereIn('user_id', $members->modelKeys())
            ->orderBy('mailbox')
            ->get(['id', 'user_id', 'mailbox'])
            ->groupBy('user_id');

        return view('user.my-users.index', [
            'members' => $members,
            'pendingMailboxes' => $pendingMailboxes,
            'templates' => $me->emailTemplates()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function createMailbox(Request $request, User $member): View
    {
        $this->ensureMine($request, $member);

        return view('user.my-users.mailbox', [
            'member' => $member->loadCount('emailAccounts'),
            'domains' => $request->user()->requestableDomains()->get(['id', 'name']),
        ]);
    }

    public function storeMailbox(Request $request, User $member): RedirectResponse
    {
        $this->ensureMine($request, $member);
        $me = $request->user();

        $request->merge([
            'local_part' => Str::lower(trim((string) $request->input('local_part'))),
            'note' => trim((string) $request->input('note')) ?: null,
        ]);

        $data = $request->validate([
            'domain_id' => ['required', 'integer', Rule::in($me->requestableDomains()->pluck('id')->all())],
            'local_part' => ['required', 'string', 'max:64', 'regex:'.self::LOCAL_PART_REGEX],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'domain_id.in' => 'Choose one of the domains you may use.',
            'local_part.regex' => 'Use letters, digits, dots, hyphens or underscores (e.g. usman or sales.team).',
        ]);

        $domain = Domain::findOrFail($data['domain_id']);
        $mailbox = "{$data['local_part']}@{$domain->name}";

        if (EmailAccount::where('email', $mailbox)->exists() || AccountRequest::pending()->where('mailbox', $mailbox)->exists()) {
            throw ValidationException::withMessages(['local_part' => "{$mailbox} is taken or already requested."]);
        }

        if ($me->accountRequests()->pending()->count() >= AccountRequest::MAX_PENDING) {
            throw ValidationException::withMessages(['local_part' => 'You already have '.AccountRequest::MAX_PENDING.' requests waiting. Wait until the administrator reviews them.']);
        }

        $me->accountRequests()->create([
            'kind' => AccountRequest::KIND_MAILBOX,
            'user_id' => $member->id,
            'name' => $member->name,
            'username' => $member->username,
            'email' => $member->email,
            'domain_id' => $domain->id,
            'local_part' => $data['local_part'],
            'mailbox' => $mailbox,
            'note' => $data['note'],
        ]);

        return redirect()->route('my-users.index')
            ->with('success', "Request sent for the mailbox {$mailbox} for {$member->name}. Once the administrator approves it, its password is emailed to ".($me->may('team.email') ? $member->email : 'them').'.');
    }

    public function shareTemplate(Request $request, TemplateSharer $sharer): RedirectResponse
    {
        $me = $request->user();

        $data = $request->validateWithBag('share', [
            'template_id' => ['required', 'integer', Rule::exists('email_templates', 'id')->where('user_id', $me->id)],
            'user_ids' => ['required', 'array', 'max:1000'],
            'user_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where('requester_id', $me->id)],
        ], [
            'template_id.required' => 'Choose a template.',
            'template_id.exists' => 'Choose one of your templates.',
            'user_ids.required' => 'Tick at least one user.',
            'user_ids.*.exists' => 'You can share only with your own users.',
        ]);

        $template = $me->emailTemplates()->findOrFail($data['template_id']);
        $users = $me->requestedUsers()->whereKey($data['user_ids'])->orderBy('name')->get();

        $result = $sharer->share($me, $template, $users);

        Activity::record($me, 'template.shared', "Shared template \"{$template->name}\" with ".$users->count().' '.Str::plural('user', $users->count()).': '.$users->pluck('name')->implode(', '));

        $parts = array_filter([
            $result['created'] ? $result['created'].' '.Str::plural('user', $result['created']).' got a copy' : null,
            $result['updated'] ? $result['updated'].' earlier '.Str::plural('copy', $result['updated']).' updated' : null,
        ]);

        return redirect()->route('my-users.index')
            ->with('success', "Template \"{$template->name}\" shared: ".implode(', ', $parts).'. They find it under Templates.');
    }

    /** Only the requester's own users; anyone else is "not found". */
    private function ensureMine(Request $request, User $member): void
    {
        abort_unless((int) $member->requester_id === $request->user()->id, 404);
    }
}
