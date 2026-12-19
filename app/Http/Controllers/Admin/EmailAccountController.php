<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\User;
use App\Services\Mail\MailboxCleaner;
use App\Services\Mail\MailServerException;
use App\Support\MailboxPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin panel: mailboxes (usman@hunario.com) for users.
 * Postfix and Dovecot read this table directly, so saving a row provisions the
 * mailbox on the mail server; deleting one first removes its stored mail.
 */
class EmailAccountController extends Controller
{
    /** Local part: letters, digits, dot, underscore, hyphen; no dot/hyphen at the ends. */
    private const LOCAL_PART_REGEX = '/^[a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?$/';

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $domainId = $request->integer('domain') ?: null;
        $status = $request->query('status');

        $accounts = EmailAccount::query()
            ->with(['user', 'domain'])
            ->when($search, fn ($query) => $query->where(fn ($q) => $q
                ->where('email', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('username', 'like', "%{$search}%"))))
            ->when($domainId, fn ($query) => $query->where('domain_id', $domainId))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'disabled', fn ($query) => $query->where('is_active', false))
            ->orderBy('email')
            ->paginate(15)
            ->withQueryString();

        return view('admin.email-accounts.index', [
            'accounts' => $accounts,
            'domains' => Domain::orderBy('name')->get(['id', 'name']),
            'search' => $search,
            'domainId' => $domainId,
            'status' => $status,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $domains = Domain::where('is_active', true)->orderBy('name')->get();

        if ($domains->isEmpty()) {
            return redirect()->route('admin.domains.create')
                ->with('error', 'Add an active domain first: mailboxes are created on a domain.');
        }

        $users = User::orderBy('name')->withSum('emailAccounts', 'quota_mb')->withCount('emailAccounts')->get();

        if ($users->isEmpty()) {
            return redirect()->route('admin.users.create')
                ->with('error', 'Create a user first: every mailbox belongs to a user.');
        }

        $selectedUser = $users->firstWhere('id', $request->integer('user'));

        return view('admin.email-accounts.create', [
            'account' => new EmailAccount([
                'user_id' => $selectedUser?->id,
                'domain_id' => $request->integer('domain') ?: null,
                'local_part' => $selectedUser?->username,
                'quota_mb' => $selectedUser
                    ? min(config('mailserver.defaults.mailbox_quota_mb'), $this->freeQuota($selectedUser))
                    : config('mailserver.defaults.mailbox_quota_mb'),
                'is_active' => true,
                'imap_enabled' => true,
                'smtp_enabled' => true,
            ]),
            'users' => $users,
            'domains' => $domains,
            'fromUser' => $selectedUser !== null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['local_part' => Str::lower(trim((string) $request->input('local_part')))]);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'domain_id' => ['required', 'integer', Rule::exists('domains', 'id')->where('is_active', true)],
            'local_part' => ['required', 'string', 'max:64', 'regex:'.self::LOCAL_PART_REGEX],
            'password' => ['nullable', 'string', 'min:10', 'max:128', 'confirmed'],
            'quota_mb' => ['required', 'integer', 'min:10'],
            'is_active' => ['boolean'],
            'imap_enabled' => ['boolean'],
            'smtp_enabled' => ['boolean'],
        ], [
            'local_part.regex' => 'Use letters, digits, dots, hyphens or underscores (e.g. usman or sales.team).',
            'domain_id.exists' => 'Choose an active domain.',
        ]);

        $user = User::findOrFail($data['user_id']);
        $domain = Domain::findOrFail($data['domain_id']);
        $email = "{$data['local_part']}@{$domain->name}";

        if (EmailAccount::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['local_part' => "{$email} already exists."]);
        }

        $this->ensureMailboxAllowed($user);
        $this->ensureQuotaFits($user, (int) $data['quota_mb']);

        $password = $data['password'] ?? null;
        $generated = blank($password);
        $password = $generated ? MailboxPassword::generate() : $password;

        $account = new EmailAccount([
            'user_id' => $user->id,
            'domain_id' => $domain->id,
            'local_part' => $data['local_part'],
            'email' => $email,
            'quota_mb' => $data['quota_mb'],
            'is_active' => $request->boolean('is_active'),
            'imap_enabled' => $request->boolean('imap_enabled'),
            'smtp_enabled' => $request->boolean('smtp_enabled'),
        ]);
        $account->setPassword($password)->save();

        $redirect = $request->boolean('from_user')
            ? redirect()->route('admin.users.show', $user)
            : redirect()->route('admin.email-accounts.index');

        return $redirect
            ->with('success', "Mailbox {$email} created for {$user->name}.")
            ->with($generated ? ['generated_password' => ['for' => $email, 'password' => $password, 'kind' => 'Mailbox password']] : []);
    }

    public function edit(EmailAccount $emailAccount): View
    {
        $emailAccount->load(['user', 'domain']);

        return view('admin.email-accounts.edit', [
            'account' => $emailAccount,
            'freeQuota' => $this->freeQuota($emailAccount->user, $emailAccount->id),
        ]);
    }

    public function update(Request $request, EmailAccount $emailAccount): RedirectResponse
    {
        $usedMb = (int) ceil($emailAccount->used_bytes / 1048576);

        $data = $request->validate([
            'quota_mb' => ['required', 'integer', 'min:'.max(10, $usedMb)],
            'is_active' => ['boolean'],
            'imap_enabled' => ['boolean'],
            'smtp_enabled' => ['boolean'],
        ], [
            'quota_mb.min' => 'The quota cannot be lower than :min MB (already used or the minimum).',
        ]);

        $this->ensureQuotaFits($emailAccount->user, (int) $data['quota_mb'], $emailAccount->id);

        $emailAccount->update([
            'quota_mb' => $data['quota_mb'],
            'is_active' => $request->boolean('is_active'),
            'imap_enabled' => $request->boolean('imap_enabled'),
            'smtp_enabled' => $request->boolean('smtp_enabled'),
        ]);

        return redirect()->route('admin.email-accounts.index')->with('success', "Mailbox {$emailAccount->email} updated.");
    }

    public function destroy(Request $request, EmailAccount $emailAccount, MailboxCleaner $cleaner): RedirectResponse
    {
        try {
            $cleaner->empty([$emailAccount]);
        } catch (MailServerException $e) {
            report($e);

            return $this->back($request, $emailAccount)->with('error', "Mailbox {$emailAccount->email} was not deleted: {$e->getMessage()}");
        }

        $emailAccount->delete();

        return $this->back($request, $emailAccount)->with('success', "Mailbox {$emailAccount->email} deleted.");
    }

    public function toggle(Request $request, EmailAccount $emailAccount): RedirectResponse
    {
        $emailAccount->update(['is_active' => ! $emailAccount->is_active]);

        return $this->back($request, $emailAccount)->with('success', $emailAccount->is_active
            ? "Mailbox {$emailAccount->email} enabled."
            : "Mailbox {$emailAccount->email} disabled: it cannot log in, send or receive mail.");
    }

    public function resetPassword(Request $request, EmailAccount $emailAccount): RedirectResponse
    {
        $password = MailboxPassword::generate();
        $emailAccount->setPassword($password)->save();

        return $this->back($request, $emailAccount)
            ->with('success', "New password set for {$emailAccount->email}.")
            ->with('generated_password', ['for' => $emailAccount->email, 'password' => $password, 'kind' => 'Mailbox password']);
    }

    /** MB the user can still give to mailboxes (storage limit minus quota already given). */
    private function freeQuota(User $user, ?int $exceptAccountId = null): int
    {
        return max(0, $user->storage_limit_mb - $user->allocatedQuotaMb($exceptAccountId));
    }

    /** The user's plan (or own limit) allows one more mailbox. */
    private function ensureMailboxAllowed(User $user): void
    {
        if ($user->mailboxRoom() === 0) {
            $limit = $user->mailbox_limit;
            throw ValidationException::withMessages([
                'user_id' => "{$user->name} already has {$limit} ".Str::plural('mailbox', $limit).', the most their plan allows. Give them a bigger plan or raise their mailbox limit on their page.',
            ]);
        }
    }

    private function ensureQuotaFits(User $user, int $quotaMb, ?int $exceptAccountId = null): void
    {
        $free = $this->freeQuota($user, $exceptAccountId);

        if ($quotaMb > $free) {
            throw ValidationException::withMessages([
                'quota_mb' => "{$user->name} has {$free} MB of storage left (limit {$user->storage_limit_mb} MB). Lower the quota or raise the user's storage limit.",
            ]);
        }
    }

    /** Return to the user page when the action came from there. */
    private function back(Request $request, EmailAccount $account): RedirectResponse
    {
        return $request->input('from') === 'user'
            ? redirect()->route('admin.users.show', $account->user_id)
            : redirect()->route('admin.email-accounts.index');
    }
}
