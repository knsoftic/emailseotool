<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Plan;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PasswordChanged;
use App\Notifications\PlanChanged;
use App\Notifications\ResetPassword;
use App\Notifications\TwoFactorChanged;
use App\Notifications\WelcomeUser;
use App\Services\Auth\TwoFactor;
use App\Services\Mail\MailboxCleaner;
use App\Services\Mail\MailServerException;
use App\Services\PlanAssigner;
use App\Services\UserUsage;
use App\Support\MailboxPassword;
use App\Support\SystemMail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin panel: create and manage platform users (customers).
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $status = $request->query('status');
        // ?requester=ID: only the users who belong to that teacher
        $requester = $request->filled('requester') ? User::find($request->integer('requester')) : null;
        $roles = Role::query()->orderBy('name')->pluck('name', 'key');
        $role = is_string($request->query('role')) && ($request->query('role') === User::ROLE_USER || $roles->has($request->query('role')))
            ? $request->query('role') : null;

        $users = User::query()
            ->withCount('emailAccounts')
            ->withSum('emailAccounts', 'quota_mb')
            ->with(['plan', 'assignedRole'])
            ->when($search, fn ($query) => $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('username', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())))
            ->when($status === 'suspended', fn ($query) => $query->where('is_active', false))
            ->when($status === 'expired', fn ($query) => $query->where('is_active', true)->where('expires_at', '<=', now()))
            ->when($requester, fn ($query) => $query->where('requester_id', $requester->id))
            ->when($role, fn ($query) => $query->where('role', $role))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('admin.users.index', compact('users', 'search', 'status', 'requester', 'roles', 'role'));
    }

    public function create(): View
    {
        return view('admin.users.create', ['user' => new User([
            'is_active' => true,
            'storage_limit_mb' => config('mailserver.defaults.user_storage_mb'),
            'daily_send_limit' => config('mailserver.defaults.user_daily_send_limit'),
        ]), 'plans' => $this->plans(), 'defaultPlanId' => Plan::default()?->id]);
    }

    public function store(Request $request, PlanAssigner $plans): RedirectResponse
    {
        $data = $this->validated($request);
        $request->validate(['plan_id' => ['nullable', 'integer', 'exists:plans,id']], ['plan_id.exists' => 'This plan no longer exists.']);
        $plan = match (true) {
            $request->filled('plan_id') => Plan::find($request->integer('plan_id')),
            $request->has('plan_id') => null, // "No plan" chosen on purpose
            default => Plan::default(),       // the form had no plan field: the default plan
        };

        $generated = blank($data['password'] ?? null);
        $password = $generated ? MailboxPassword::generate(12) : $data['password'];

        // With a plan, its limits and end date replace the ones typed in the form.
        $user = DB::transaction(function () use ($data, $password, $plan, $plans) {
            $user = User::create(['password' => $password] + $data);
            if ($plan !== null) {
                $plans->give($user, $plan);
            }

            return $user;
        });

        $created = "User {$user->name} created. They log in at ".route('login').'.';
        $showPassword = $generated ? ['generated_password' => ['for' => $user->email, 'password' => $password, 'kind' => 'Login password']] : [];

        if (! $request->boolean('send_welcome')) {
            return redirect()->route('admin.users.show', $user)->with('success', $created)->with($showPassword);
        }

        // Welcome email: login details and a link to set their own password.
        if ($this->sendWelcome($user)) {
            return redirect()->route('admin.users.show', $user)
                ->with('success', $created." Their login details and a link to set a password were emailed to {$user->email}.")
                ->with($generated ? [] : $showPassword);
        }

        return redirect()->route('admin.users.show', $user)
            ->with('success', $created)
            ->with('warning', "The welcome email to {$user->email} could not be sent (details in storage/logs/laravel.log). Give them the password yourself.")
            ->with($showPassword);
    }

    /** Welcome email with a "set your password" link (works 3 days). */
    private function sendWelcome(User $user): bool
    {
        $token = PasswordBroker::broker('welcome')->createToken($user);

        return SystemMail::send($user, new WelcomeUser($token));
    }

    /**
     * Emails the user a link to choose a password: the welcome email when
     * they never logged in, otherwise a reset link.
     */
    public function sendPasswordLink(User $user): RedirectResponse
    {
        $sent = $user->last_login_at === null
            ? $this->sendWelcome($user)
            : SystemMail::send($user, new ResetPassword(PasswordBroker::broker('users')->createToken($user)));

        return $sent
            ? back()->with('success', "A link to choose a password was emailed to {$user->email}.")
            : back()->with('error', "The email to {$user->email} could not be sent (details in storage/logs/laravel.log).");
    }

    /** The admin vouches for the login email (e.g. the user cannot get the link). */
    public function confirmEmail(User $user): RedirectResponse
    {
        $user->markEmailAsVerified();

        return back()->with('success', "{$user->name}'s login email {$user->email} is marked as confirmed.");
    }

    public function show(User $user): View
    {
        $user->load(['plan', 'requester', 'emailAccounts' => fn ($query) => $query->with('domain')->orderBy('email')]);

        $usage = UserUsage::for($user);

        return view('admin.users.show', [
            'user' => $user,
            'allocatedMb' => (int) $user->emailAccounts->sum('quota_mb'),
            'usedBytes' => (int) $user->emailAccounts->sum('used_bytes'),
            'sentToday' => $usage->sendingUsedToday(),
            'sentTotal' => $usage->sent(),
            'receivedTotal' => $usage->received(),
            'contactCounts' => $user->contacts()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n),
            'templatesCount' => $user->emailTemplates()->count(),
            'recentActivity' => $user->activityLogs()->orderByDesc('created_at')->orderByDesc('id')->limit(8)->get(),
            'plans' => $this->plans(),
            'roles' => Role::query()->orderBy('name')->get(),
            'requesters' => User::query()->withRole()->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name', 'email']),
            'members' => $user->requestedUsers()->orderBy('name')->get(['id', 'name', 'email']),
            'domains' => Domain::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'allowedDomainIds' => $user->requesterDomains()->pluck('domains.id')->all(),
        ]);
    }

    /** @return Collection<int, Plan> */
    private function plans()
    {
        return Plan::query()->orderBy('price')->orderBy('storage_limit_mb')->orderBy('name')->get();
    }

    /** Give a plan, or renew the current one (see PlanAssigner). */
    public function givePlan(Request $request, User $user, PlanAssigner $plans): RedirectResponse
    {
        $request->validate(['plan_id' => ['required', 'integer', 'exists:plans,id']], [
            'plan_id.required' => 'Choose a plan.',
            'plan_id.exists' => 'This plan no longer exists.',
        ]);
        $plan = Plan::findOrFail($request->integer('plan_id'));

        $renewal = $plans->isRenewal($user, $plan);
        $plans->give($user, $plan);
        SystemMail::send($user->fresh(['plan']), new PlanChanged($plan, $renewal));

        $until = $user->expires_at ? 'until '.$user->expires_at->format('d M Y') : 'with no end date';

        return redirect()->route('admin.users.show', $user)->with('success', $renewal
            ? "{$user->name}'s plan \"{$plan->name}\" renewed {$until}."
            : "{$user->name} is now on the plan \"{$plan->name}\" {$until}.");
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        $allocated = $user->allocatedQuotaMb();
        if ($data['storage_limit_mb'] < $allocated) {
            throw ValidationException::withMessages([
                'storage_limit_mb' => "This user's mailboxes already have {$allocated} MB of quota. Lower their quotas first or keep the limit at {$allocated} MB or more.",
            ]);
        }

        // Leave the password unchanged when the field is left blank.
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $user->fill($data);
        if ($user->isDirty('email')) {
            // A new address must be confirmed by the user at their next login.
            $user->email_verified_at = null;
        }
        $user->save();

        return redirect()->route('admin.users.show', $user)->with('success', 'User updated successfully.');
    }

    public function destroy(User $user, MailboxCleaner $cleaner): RedirectResponse
    {
        try {
            $cleaner->empty($user->emailAccounts);
        } catch (MailServerException $e) {
            report($e);

            return back()->with('error', "{$user->name} was not deleted: {$e->getMessage()}");
        }

        $user->delete();

        return redirect()->route('admin.users.index')->with('success', "User {$user->name} and their mailboxes were deleted.");
    }

    /** The role: "user" (ordinary) or one of Admin > Roles, which says what they may do and see. */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(
            ['role' => ['required', 'string', Rule::in([User::ROLE_USER, ...Role::query()->pluck('key')])]],
            ['role.in' => 'This role no longer exists.'],
        );

        $user->forceFill(['role' => $data['role']])->save();
        $user->unsetRelation('assignedRole');

        return back()->with('success', $user->isRequester()
            ? "{$user->name} now has the role \"{$user->roleLabel()}\"."
            : "{$user->name} is an ordinary user again and no longer sees other users.");
    }

    /**
     * The teacher this user belongs to: they see the user under My Users, as
     * far as their role allows. Moving the user to another one (or to none)
     * changes that at once.
     */
    public function updateRequester(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'requester_id' => ['nullable', 'integer', Rule::notIn([$user->id]),
                Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('role', Role::query()->select('key')))],
        ], [
            'requester_id.not_in' => 'A user cannot belong to themselves.',
            'requester_id.exists' => 'Choose a user who has a role, such as Teacher.',
        ]);

        $old = $user->requester;
        $new = isset($data['requester_id']) ? User::find($data['requester_id']) : null;

        if ($old?->id === $new?->id) {
            return back()->with('success', $new ? "{$user->name} already belongs to {$new->name}." : "{$user->name} already belongs to no teacher.");
        }

        $user->forceFill(['requester_id' => $new?->id])->save();

        return back()->with('success', $new
            ? "{$user->name} now belongs to {$new->name}".($old ? " (moved from {$old->name})" : '').". {$new->name} sees them under My Users."
            : "{$user->name} no longer belongs to {$old?->name}.");
    }

    /**
     * The domains an account requester may ask for mailboxes on: all of
     * them (also ones added later) or only the ticked ones.
     */
    public function updateRequesterDomains(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['all', 'some'])],
            'domain_ids' => ['nullable', 'array', 'required_if:scope,some'],
            'domain_ids.*' => ['integer', 'distinct', 'exists:domains,id'],
        ], [
            'domain_ids.required_if' => 'Tick at least one domain, or choose "All domains".',
            'domain_ids.*.exists' => 'One of the ticked domains no longer exists.',
        ]);

        $all = $data['scope'] === 'all';
        $ids = $all ? [] : array_map('intval', $data['domain_ids']);

        DB::transaction(function () use ($user, $all, $ids) {
            $user->forceFill(['requester_all_domains' => $all])->save();
            $user->requesterDomains()->sync($ids);
        });

        $names = Domain::whereKey($ids)->orderBy('name')->pluck('name')->implode(', ');

        return redirect()->to(route('admin.users.show', $user).'#requester-domains')->with('success', $all
            ? "{$user->name} may ask for mailboxes on all domains, also ones you add later."
            : "{$user->name} may ask for mailboxes only on {$names}.");
    }

    /** Beta tester: sees the features that are still in beta (Admin > Beta Features). */
    public function toggleBeta(User $user): RedirectResponse
    {
        $user->forceFill(['is_beta_tester' => ! $user->is_beta_tester])->save();

        return back()->with('success', $user->is_beta_tester
            ? "{$user->name} is now a beta tester and sees the beta features."
            : "{$user->name} is no longer a beta tester.");
    }

    /** Suspend or activate. */
    public function toggleStatus(User $user): RedirectResponse
    {
        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', $user->is_active
            ? "{$user->name} is active again and can log in."
            : "{$user->name} is suspended and has been logged out of the user panel.");
    }

    /** For a user who lost their phone and their recovery codes. */
    public function disableTwoFactor(User $user, TwoFactor $twoFactor): RedirectResponse
    {
        if (! $user->hasTwoFactor()) {
            return back()->with('error', "{$user->name} does not use two-factor login.");
        }

        $twoFactor->disable($user);
        SystemMail::send($user, new TwoFactorChanged(false, byAdmin: true));

        return back()->with('success', "Two-factor login turned off for {$user->name}. They sign in with their password and can set it up again.");
    }

    /** New random login password, shown once. */
    public function resetPassword(User $user): RedirectResponse
    {
        $password = MailboxPassword::generate(12);
        $user->update(['password' => $password]);
        SystemMail::send($user, new PasswordChanged(byAdmin: true));

        return back()
            ->with('success', "New login password set for {$user->name}.")
            ->with('generated_password', ['for' => $user->email, 'password' => $password, 'kind' => 'Login password']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?User $user = null): array
    {
        $request->merge([
            'username' => Str::lower(trim((string) $request->input('username'))),
            'phone' => trim((string) $request->input('phone')) ?: null,
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{7,30}$/'],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'is_active' => ['boolean'],
            'storage_limit_mb' => ['required', 'integer', 'min:10', 'max:10485760'],
            'daily_send_limit' => ['required', 'integer', 'min:0', 'max:1000000'],
            'mailbox_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'contact_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'expires_at' => ['nullable', 'date'],
        ], [
            'username.regex' => 'Use lowercase letters, digits, dots, hyphens or underscores.',
            'phone.regex' => 'Enter a phone number like +92 300 1234567.',
        ]);

        $data['is_active'] = $request->boolean('is_active');
        // Empty = no limit.
        $data['mailbox_limit'] = isset($data['mailbox_limit']) ? (int) $data['mailbox_limit'] : null;
        $data['contact_limit'] = isset($data['contact_limit']) ? (int) $data['contact_limit'] : null;
        $data['expires_at'] = filled($data['expires_at'] ?? null)
            ? Carbon::parse($data['expires_at'])->endOfDay()
            : null;

        return $data;
    }
}
