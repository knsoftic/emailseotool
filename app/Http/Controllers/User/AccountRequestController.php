<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\AccountRequest;
use App\Models\Domain;
use App\Models\EmailAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * User panel, "Account requester" role only: ask for a new user with a
 * mailbox. The admin approves it; the system then creates both with
 * generated passwords and emails the details to the requester and the new
 * user. Requesters never choose a password.
 */
class AccountRequestController extends Controller
{
    /** Local part of the mailbox, as in the admin panel. */
    private const LOCAL_PART_REGEX = '/^[a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?$/';

    /** Most requests one requester may have waiting at a time. */
    private const MAX_PENDING = 20;

    public function index(Request $request): View
    {
        $requests = $request->user()->accountRequests()
            ->with('domain')
            ->latest()
            ->paginate(15);

        return view('user.account-requests.index', compact('requests'));
    }

    public function create(): View
    {
        return view('user.account-requests.create', [
            'domains' => Domain::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'username' => Str::lower(trim((string) $request->input('username'))),
            'email' => Str::lower(trim((string) $request->input('email'))),
            'local_part' => Str::lower(trim((string) $request->input('local_part'))),
            'phone' => trim((string) $request->input('phone')) ?: null,
            'note' => trim((string) $request->input('note')) ?: null,
        ]);

        $pending = AccountRequest::pending();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/',
                Rule::unique('users', 'username'),
                Rule::unique('account_requests', 'username')->where('status', AccountRequest::PENDING)],
            'email' => ['required', 'email', 'max:255',
                Rule::unique('users', 'email'),
                Rule::unique('account_requests', 'email')->where('status', AccountRequest::PENDING)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{7,30}$/'],
            'domain_id' => ['required', 'integer', Rule::exists('domains', 'id')->where('is_active', true)],
            'local_part' => ['required', 'string', 'max:64', 'regex:'.self::LOCAL_PART_REGEX],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'username.regex' => 'Use lowercase letters, digits, dots, hyphens or underscores.',
            'username.unique' => 'This username is taken or already requested.',
            'email.unique' => 'An account with this email exists or was already requested.',
            'phone.regex' => 'Enter a phone number like +92 300 1234567.',
            'domain_id.exists' => 'Choose an active domain.',
            'local_part.regex' => 'Use letters, digits, dots, hyphens or underscores (e.g. usman or sales.team).',
        ]);

        $domain = Domain::findOrFail($data['domain_id']);
        $mailbox = "{$data['local_part']}@{$domain->name}";

        if (EmailAccount::where('email', $mailbox)->exists() || (clone $pending)->where('mailbox', $mailbox)->exists()) {
            throw ValidationException::withMessages(['local_part' => "{$mailbox} is taken or already requested."]);
        }

        if ($request->user()->accountRequests()->pending()->count() >= self::MAX_PENDING) {
            throw ValidationException::withMessages(['name' => 'You already have '.self::MAX_PENDING.' requests waiting. Wait until the administrator reviews them.']);
        }

        $request->user()->accountRequests()->create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'domain_id' => $domain->id,
            'local_part' => $data['local_part'],
            'mailbox' => $mailbox,
            'note' => $data['note'],
        ]);

        return redirect()->route('account-requests.index')
            ->with('success', "Request sent for {$data['name']} ({$mailbox}). Once the administrator approves it, the login details are emailed to you and to {$data['email']}.");
    }
}
