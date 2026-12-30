@extends('layouts.admin')

@section('title', $user->name)

@section('content')
    <div class="page-header">
        <div class="d-flex align-items-center gap-3">
            <x-avatar :name="$user->name" size="lg" />
            <div>
                <h1 class="d-flex flex-wrap align-items-center gap-2">
                    {{ $user->name }}
                    <x-status-badge :status="$user->status()" />
                    @if ($user->isRequester())
                        <span class="badge text-bg-primary-subtle text-primary-emphasis"><i class="bi {{ $user->assignedRole->icon() }}"></i> {{ $user->roleLabel() }}</span>
                    @endif
                    @if ($user->is_beta_tester)
                        <span class="badge text-bg-warning"><i class="bi bi-rocket-takeoff"></i> Beta tester</span>
                    @endif
                </h1>
                <p>{{ '@'.$user->username }} · {{ $user->email }}</p>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if ($user->canLogIn())
                <form method="POST" action="{{ route('admin.users.login-as', $user) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary"><i class="bi bi-box-arrow-in-right me-1"></i> Login as user</button>
                </form>
            @endif
            <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-primary"><i class="bi bi-pencil me-1"></i> Edit</a>
        </div>
    </div>

    @if ($user->isExpired())
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-clock-history"></i>
            <div>This account expired on {{ $user->expires_at->format('d M Y') }}. The user cannot log in until you give them a plan or change the expiry date.</div>
        </div>
    @endif

    @php($storagePercent = $user->storage_limit_mb > 0 ? (int) min(100, round($allocatedMb / $user->storage_limit_mb * 100)) : 0)
    @php($sendPercent = $user->daily_send_limit > 0 ? (int) min(100, round($sentToday / $user->daily_send_limit * 100)) : 0)

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="card h-100" id="access">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold"><i class="bi bi-toggles me-1"></i> Access and permissions</span>
                    <span class="small text-body-secondary">Click a switch to turn it on or off</span>
                </div>
                <div class="switch-list">
                    @include('admin.users._switch', [
                        'id' => 'active',
                        'icon' => 'bi-power',
                        'title' => 'Account active',
                        'help' => 'On: can log in to the panel. Off: suspended and logged out.',
                        'on' => (bool) $user->is_active,
                        'note' => $user->isExpired() ? 'The account has expired, so they cannot log in until it is renewed.' : null,
                        'action' => route('admin.users.status', $user),
                        'confirm' => $user->is_active ? 'Suspend '.$user->name.'? They are logged out and cannot log in.' : 'Activate '.$user->name.'? They can log in again.',
                    ])
                    <div class="switch-row flex-wrap" id="role">
                        <div @class(['switch-row-icon', 'is-on' => $user->isRequester()])><i class="bi {{ $user->assignedRole?->icon() ?? 'bi-person' }}" aria-hidden="true"></i></div>
                        <div class="switch-row-text">
                            <label for="user-role" class="fw-semibold">Role</label>
                            <div class="small text-body-secondary">What a role may do and see is set under <a href="{{ route('admin.roles.index') }}">Roles</a>.</div>
                        </div>
                        <form method="POST" action="{{ route('admin.users.role', $user) }}" class="ms-auto">
                            @csrf
                            @method('PATCH')
                            <div class="input-group input-group-sm has-validation">
                                <select id="user-role" name="role" @class(['form-select', 'is-invalid' => $errors->has('role')])>
                                    <option value="{{ \App\Models\User::ROLE_USER }}">User (no role)</option>
                                    @foreach ($roles as $item)
                                        <option value="{{ $item->key }}" @selected($user->role === $item->key)>{{ $item->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-primary">Save</button>
                                @error('role') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </form>
                    </div>
                    @include('admin.users._switch', [
                        'id' => 'beta',
                        'icon' => 'bi-rocket-takeoff',
                        'title' => 'Beta tester',
                        'help' => 'Sees the features that are still in beta (Beta Features).',
                        'on' => (bool) $user->is_beta_tester,
                        'action' => route('admin.users.beta', $user),
                        'confirm' => $user->is_beta_tester ? 'Remove '.$user->name.' from the beta testers? They stop seeing beta features.' : 'Make '.$user->name.' a beta tester? They will see the features that are still in beta.',
                    ])
                    @if ($user->hasVerifiedEmail())
                        @include('admin.users._switch', [
                            'id' => 'email',
                            'icon' => 'bi-patch-check',
                            'title' => 'Login email confirmed',
                            'help' => $user->email,
                            'on' => true,
                            'locked' => 'Confirmed '.\App\Support\Format::local($user->email_verified_at)->format('d M Y, H:i').'.',
                        ])
                    @else
                        @include('admin.users._switch', [
                            'id' => 'email',
                            'icon' => 'bi-patch-check',
                            'title' => 'Login email confirmed',
                            'help' => $user->email.': they confirm it with an emailed link at their next login.',
                            'on' => false,
                            'action' => route('admin.users.confirm-email', $user),
                            'method' => 'POST',
                            'confirm' => 'Mark '.$user->email.' as confirmed without the user clicking the link? Only do this when you know the address is theirs.',
                        ])
                    @endif
                    @if ($user->hasTwoFactor())
                        @include('admin.users._switch', [
                            'id' => 'two-factor',
                            'icon' => 'bi-shield-check',
                            'title' => 'Two-factor login',
                            'help' => 'A code from their phone app at each login.',
                            'on' => true,
                            'action' => route('admin.users.two-factor.disable', $user),
                            'method' => 'DELETE',
                            'confirm' => 'Turn off two-factor login for '.$user->name.'? Do this only when they lost their phone and their recovery codes; they can set it up again.',
                        ])
                    @else
                        @include('admin.users._switch', [
                            'id' => 'two-factor',
                            'icon' => 'bi-shield-check',
                            'title' => 'Two-factor login',
                            'help' => 'A code from their phone app at each login.',
                            'on' => false,
                            'locked' => 'Only the user can turn it on, from their panel.',
                        ])
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header fw-semibold"><i class="bi bi-lightning-charge me-1"></i> Actions</div>
                <div class="card-body d-grid gap-2">
                    <form method="POST" action="{{ route('admin.users.reset-password', $user) }}"
                          data-confirm="Create a new login password for {{ $user->name }}? The old password stops working.">
                        @csrf
                        <button type="submit" class="action-btn">
                            <span class="action-btn-icon"><i class="bi bi-key"></i></span>
                            <span class="action-btn-text">Reset password<small>Make a new password now; the old one stops working.</small></span>
                            <i class="bi bi-chevron-right action-btn-chevron" aria-hidden="true"></i>
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.users.password-link', $user) }}"
                          data-confirm="Email {{ $user->email }} a link to choose a password? Their current password keeps working until they use it.">
                        @csrf
                        <button type="submit" class="action-btn">
                            <span class="action-btn-icon"><i class="bi bi-envelope-arrow-up"></i></span>
                            <span class="action-btn-text">{{ $user->last_login_at ? 'Email password link' : 'Resend welcome email' }}<small>Emails {{ $user->email }} a link to choose a password.</small></span>
                            <i class="bi bi-chevron-right action-btn-chevron" aria-hidden="true"></i>
                        </button>
                    </form>

                    <form method="POST" action="{{ route('admin.users.plan', $user) }}" class="action-box">
                        @csrf
                        <label for="give-plan" class="form-label small fw-semibold mb-1"><i class="bi bi-box-seam me-1"></i> Give a plan or renew</label>
                        @if ($plans->isEmpty())
                            <p class="small text-body-secondary mb-0">No plans yet. <a href="{{ route('admin.plans.create') }}">Create a plan</a> first.</p>
                        @else
                            <div class="input-group input-group-sm has-validation">
                                <select id="give-plan" name="plan_id" @class(['form-select', 'is-invalid' => $errors->has('plan_id')]) required>
                                    @foreach ($plans as $plan)
                                        <option value="{{ $plan->id }}" @selected((string) old('plan_id', $user->plan_id) === (string) $plan->id)>{{ $plan->name }} · {{ $plan->priceLabel() }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-primary">Give plan</button>
                                @error('plan_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="form-text">
                                The plan's storage and sending limit replace the current ones and it runs from today.
                                @if ($user->plan && $user->plan->duration_days && $user->expires_at?->isFuture())
                                    The same plan again adds {{ $user->plan->durationLabel() }} to {{ $user->expires_at->format('d M Y') }}.
                                @endif
                            </div>
                        @endif
                    </form>

                    <form method="POST" action="{{ route('admin.users.requester', $user) }}" class="action-box" id="requester-form">
                        @csrf
                        @method('PATCH')
                        <label for="requester-id" class="form-label small fw-semibold mb-1"><i class="bi bi-people me-1"></i> Belongs to teacher</label>
                        @if ($requesters->isEmpty() && ! $user->requester)
                            <p class="small text-body-secondary mb-0">{{ $user->isRequester() ? 'No other teachers yet.' : 'No teachers yet.' }} Give a user the role first.</p>
                        @else
                            <div class="input-group input-group-sm has-validation">
                                <select id="requester-id" name="requester_id" @class(['form-select', 'is-invalid' => $errors->has('requester_id')])>
                                    <option value="">No teacher</option>
                                    @if ($user->requester && ! $requesters->contains('id', $user->requester->id))
                                        <option value="{{ $user->requester->id }}" selected disabled>{{ $user->requester->name }} (no longer a teacher)</option>
                                    @endif
                                    @foreach ($requesters as $item)
                                        <option value="{{ $item->id }}" @selected((string) old('requester_id', $user->requester_id) === (string) $item->id)>{{ $item->name }} · {{ $item->email }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-primary">Move</button>
                                @error('requester_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="form-text">Only that teacher sees {{ $user->name }} under My Users, as far as the role allows.</div>
                        @endif
                    </form>

                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="mt-1"
                          data-confirm="Delete {{ $user->name }}{{ $user->emailAccounts->count() ? ' and their '.$user->emailAccounts->count().' mailbox(es)' : '' }}? This cannot be undone.">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="action-btn action-btn-danger">
                            <span class="action-btn-icon"><i class="bi bi-trash"></i></span>
                            <span class="action-btn-text">Delete user<small>Removes the user{{ $user->emailAccounts->count() ? ' and their mailboxes' : '' }}. Cannot be undone.</small></span>
                            <i class="bi bi-chevron-right action-btn-chevron" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @if ($user->may('users.request') || $user->may('mailboxes.request'))
        @php($domainScope = old('scope', $user->requester_all_domains ? 'all' : 'some'))
        @php($tickedDomains = array_map('intval', (array) old('domain_ids', $allowedDomainIds)))
        <div class="card mb-3" id="requester-domains">
            <div class="card-header fw-semibold"><i class="bi bi-globe2 me-1"></i> Domains {{ $user->name }} may ask for mailboxes on</div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.users.requester-domains', $user) }}">
                    @csrf
                    @method('PUT')
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="scope" value="all" id="domains-all" @checked($domainScope === 'all')>
                        <label class="form-check-label" for="domains-all">All domains <span class="small text-body-secondary">(also ones you add later)</span></label>
                    </div>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="radio" name="scope" value="some" id="domains-some" @checked($domainScope === 'some')>
                        <label class="form-check-label" for="domains-some">Only the domains ticked below</label>
                    </div>

                    @if ($domains->isEmpty())
                        <p class="small text-body-secondary mt-2 mb-0">No domains yet. <a href="{{ route('admin.domains.index') }}">Add a domain</a> first.</p>
                    @else
                        <div class="tick-list mt-2" style="max-width: 820px">
                            @foreach ($domains as $domain)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="domain_ids[]" value="{{ $domain->id }}" id="requester-domain-{{ $domain->id }}"
                                           data-picks="domains-some" @checked(in_array($domain->id, $tickedDomains, true))>
                                    <label class="form-check-label text-break" for="requester-domain-{{ $domain->id }}">
                                        {{ $domain->name }}
                                        @unless ($domain->is_active)
                                            <span class="badge text-bg-secondary ms-1" title="Not active: no mailboxes can be asked for on it now">Off</span>
                                        @endunless
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if ($errors->has('scope') || $errors->has('domain_ids') || $errors->has('domain_ids.*'))
                        <div class="text-danger small mt-1">{{ $errors->first('scope') ?: ($errors->first('domain_ids') ?: $errors->first('domain_ids.*')) }}</div>
                    @endif
                    <div class="form-text">Used for new-user requests and for mailbox requests for their users: their forms offer only these domains.</div>
                    <button type="submit" class="btn btn-sm btn-primary mt-3"><i class="bi bi-check2 me-1"></i> Save domains</button>
                </form>
            </div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header fw-semibold"><i class="bi bi-person-vcard me-1"></i> Details</div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-5 fw-normal text-body-secondary">Login email</dt>
                        <dd class="col-7">
                            <span class="text-break">{{ $user->email }}</span>
                            @if ($user->hasVerifiedEmail())
                                <span class="badge text-bg-success-subtle text-success-emphasis ms-1"><i class="bi bi-patch-check-fill"></i> Confirmed</span>
                            @else
                                <span class="badge text-bg-warning-subtle text-warning-emphasis ms-1">Not confirmed</span>
                            @endif
                        </dd>
                        <dt class="col-5 fw-normal text-body-secondary">Phone</dt>
                        <dd class="col-7">{{ $user->phone ?: '—' }}</dd>
                        <dt class="col-5 fw-normal text-body-secondary">Plan</dt>
                        <dd class="col-7">
                            @if ($user->plan)
                                {{ $user->plan->name }}
                                <div class="text-body-secondary">{{ $user->plan->priceLabel() }}</div>
                                @if ($user->limitsDifferFromPlan())
                                    <div class="text-body-secondary">Limits changed by hand</div>
                                @endif
                            @else
                                <span class="text-body-secondary">None (limits set by hand)</span>
                            @endif
                        </dd>
                        <dt class="col-5 fw-normal text-body-secondary">Teacher</dt>
                        <dd class="col-7">
                            @if ($user->requester)
                                <a href="{{ route('admin.users.show', $user->requester) }}">{{ $user->requester->name }}</a>
                            @else
                                <span class="text-body-secondary">None</span>
                            @endif
                        </dd>
                        @if ($members->isNotEmpty() || $user->isRequester())
                            <dt class="col-5 fw-normal text-body-secondary">Their users</dt>
                            <dd class="col-7">
                                @if ($members->isEmpty())
                                    <span class="text-body-secondary">None yet</span>
                                @else
                                    <a href="{{ route('admin.users.index', ['requester' => $user->id]) }}">{{ $members->count() }} {{ \Illuminate\Support\Str::plural('user', $members->count()) }}</a>
                                @endif
                            </dd>
                        @endif
                        <dt class="col-5 fw-normal text-body-secondary">Mailboxes</dt>
                        <dd class="col-7">
                            {{ $user->emailAccounts->count() }} of {{ $user->mailbox_limit === null ? 'unlimited' : number_format($user->mailbox_limit) }}
                        </dd>
                        <dt class="col-5 fw-normal text-body-secondary">Contacts</dt>
                        <dd class="col-7">
                            {{ number_format($contactCounts->sum()) }} of {{ $user->contact_limit === null ? 'unlimited' : number_format($user->contact_limit) }}
                        </dd>
                        <dt class="col-5 fw-normal text-body-secondary">Account expiry</dt>
                        <dd class="col-7">
                            {{ $user->expires_at?->format('d M Y') ?? 'Never' }}
                            @if (($daysLeft = $user->daysLeft()) !== null && $daysLeft <= 7)
                                <div class="text-warning-emphasis">{{ $daysLeft === 0 ? 'Ends today' : $daysLeft.' '.\Illuminate\Support\Str::plural('day', $daysLeft).' left' }}</div>
                            @endif
                        </dd>
                        <dt class="col-5 fw-normal text-body-secondary">Created</dt>
                        <dd class="col-7">{{ \App\Support\Format::local($user->created_at)->format('d M Y, H:i') }}</dd>
                        <dt class="col-5 fw-normal text-body-secondary">Last login</dt>
                        <dd class="col-7 mb-0">
                            @if ($user->last_login_at)
                                {{ $user->last_login_at->diffForHumans() }}
                                <div class="text-body-secondary">{{ $user->last_login_ip }}</div>
                            @else
                                Never
                            @endif
                        </dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-header">Storage</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between small">
                        <span>Given to mailboxes</span>
                        <span class="fw-semibold">{{ \App\Support\Format::megabytes($allocatedMb) }} / {{ \App\Support\Format::megabytes($user->storage_limit_mb) }}</span>
                    </div>
                    <div class="progress mt-1 mb-3" style="height: 8px" role="progressbar" aria-label="Storage given to mailboxes" aria-valuenow="{{ $storagePercent }}" aria-valuemin="0" aria-valuemax="100">
                        <div @class(['progress-bar', 'bg-danger' => $storagePercent >= 90, 'bg-warning' => $storagePercent >= 75 && $storagePercent < 90]) style="width: {{ $storagePercent }}%"></div>
                    </div>
                    <div class="d-flex justify-content-between small">
                        <span>Used by mail</span>
                        <span class="fw-semibold">{{ \App\Support\Format::bytes($usedBytes) }}</span>
                    </div>
                    <p class="small text-body-secondary mt-3 mb-0">
                        Free for new mailboxes: {{ \App\Support\Format::megabytes(max(0, $user->storage_limit_mb - $allocatedMb)) }}.
                    </p>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-header">Sending</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between small">
                        <span>Sent today</span>
                        <span class="fw-semibold">{{ number_format($sentToday) }} / {{ number_format($user->daily_send_limit) }}</span>
                    </div>
                    <div class="progress mt-1 mb-3" style="height: 8px" role="progressbar" aria-label="Daily sending limit used" aria-valuenow="{{ $sendPercent }}" aria-valuemin="0" aria-valuemax="100">
                        <div @class(['progress-bar', 'bg-danger' => $sendPercent >= 90, 'bg-warning' => $sendPercent >= 75 && $sendPercent < 90]) style="width: {{ $sendPercent }}%"></div>
                    </div>
                    <div class="d-flex justify-content-between small"><span>Total sent</span><span class="fw-semibold">{{ number_format($sentTotal) }}</span></div>
                    <div class="d-flex justify-content-between small mt-1"><span>Total received</span><span class="fw-semibold">{{ number_format($receivedTotal) }}</span></div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header">Outreach</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2"><span class="text-body-secondary">Contacts</span><span class="fw-semibold">{{ number_format($contactCounts->sum()) }}</span></div>
                    <div class="d-flex flex-wrap gap-1 mb-3">
                        @foreach (\App\Models\Contact::STATUSES as $status)
                            <a href="{{ route('admin.users.contacts', [$user, 'status' => $status]) }}" class="text-decoration-none">
                                @include('user.marketing.contacts._status', ['status' => $status])
                                <span class="small text-body">{{ number_format($contactCounts[$status] ?? 0) }}</span>
                            </a>
                        @endforeach
                    </div>
                    <div class="d-flex justify-content-between mb-3"><span class="text-body-secondary">Templates</span><span class="fw-semibold">{{ number_format($templatesCount) }}</span></div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('admin.users.contacts', $user) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-lines-fill me-1"></i> Contacts</a>
                        <a href="{{ route('admin.users.templates', $user) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-richtext me-1"></i> Templates</a>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Recent activity</span>
                    <a href="{{ route('admin.activity.index', ['user' => $user->id]) }}#activity" class="small fw-semibold text-decoration-none">All activity <i class="bi bi-arrow-right"></i></a>
                </div>
                @if ($recentActivity->isEmpty())
                    <div class="empty-state"><i class="bi bi-moon"></i>No activity yet: {{ $user->name }} has not logged in or changed anything since activity tracking started.</div>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($recentActivity as $log)
                            @include('admin.activity._feed', ['log' => $log, 'showUser' => false])
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Email accounts ({{ $user->emailAccounts->count() }})</span>
            <a href="{{ route('admin.email-accounts.create', ['user' => $user->id]) }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i> Create mailbox</a>
        </div>
        @if ($user->emailAccounts->isEmpty())
            <div class="empty-state">
                <i class="bi bi-inbox"></i>
                {{ $user->name }} has no mailbox yet.
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Mailbox</th><th>Storage</th><th>Access</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($user->emailAccounts as $account)
                            <tr>
                                <td class="fw-semibold">{{ $account->email }}</td>
                                <td style="min-width: 150px">@include('partials.mailbox-usage', ['account' => $account])</td>
                                <td class="text-nowrap">
                                    <x-check-badge :ok="$account->imap_enabled" label="IMAP" />
                                    <x-check-badge :ok="$account->smtp_enabled" label="SMTP" />
                                </td>
                                <td>
                                    @if ($account->is_active)
                                        <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Enabled</span>
                                    @else
                                        <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border">Disabled</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">@include('admin.email-accounts._actions', ['account' => $account, 'from' => 'user'])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
