@extends('layouts.admin')

@section('title', $user->name)

@section('content')
    <div class="page-header">
        <div class="d-flex align-items-center gap-3">
            <x-avatar :name="$user->name" size="lg" />
            <div>
                <h1 class="d-flex flex-wrap align-items-center gap-2">{{ $user->name }} <x-status-badge :status="$user->status()" /></h1>
                <p>{{ '@'.$user->username }} · {{ $user->email }}</p>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-primary"><i class="bi bi-pencil me-1"></i> Edit</a>
            @if ($user->canLogIn())
                <form method="POST" action="{{ route('admin.users.login-as', $user) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary"><i class="bi bi-box-arrow-in-right me-1"></i> Login as user</button>
                </form>
            @endif
            <form method="POST" action="{{ route('admin.users.status', $user) }}"
                  data-confirm="{{ $user->is_active ? 'Suspend '.$user->name.'? They are logged out and cannot log in.' : 'Activate '.$user->name.'?' }}">
                @csrf
                @method('PATCH')
                @if ($user->is_active)
                    <button type="submit" class="btn btn-outline-warning"><i class="bi bi-pause-circle me-1"></i> Suspend</button>
                @else
                    <button type="submit" class="btn btn-outline-success"><i class="bi bi-play-circle me-1"></i> Activate</button>
                @endif
            </form>
            <form method="POST" action="{{ route('admin.users.reset-password', $user) }}"
                  data-confirm="Create a new login password for {{ $user->name }}? The old password stops working.">
                @csrf
                <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-key me-1"></i> Reset password</button>
            </form>
            <form method="POST" action="{{ route('admin.users.password-link', $user) }}"
                  data-confirm="Email {{ $user->email }} a link to choose a password? Their current password keeps working until they use it.">
                @csrf
                <button type="submit" class="btn btn-outline-secondary" title="{{ $user->last_login_at ? 'Email a reset link' : 'Email the welcome email again' }}">
                    <i class="bi bi-envelope-arrow-up me-1"></i> {{ $user->last_login_at ? 'Email password link' : 'Resend welcome email' }}
                </button>
            </form>
            <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                  data-confirm="Delete {{ $user->name }}{{ $user->emailAccounts->count() ? ' and their '.$user->emailAccounts->count().' mailbox(es)' : '' }}? This cannot be undone.">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash me-1"></i> Delete</button>
            </form>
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
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header">Details</div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-5 fw-normal text-body-secondary">Login email</dt>
                        <dd class="col-7">
                            <span class="text-break">{{ $user->email }}</span>
                            @if ($user->hasVerifiedEmail())
                                <span class="badge text-bg-success-subtle text-success-emphasis ms-1" title="Confirmed {{ \App\Support\Format::local($user->email_verified_at)->format('d M Y, H:i') }}"><i class="bi bi-patch-check-fill"></i> Confirmed</span>
                            @else
                                <span class="badge text-bg-warning-subtle text-warning-emphasis ms-1">Not confirmed</span>
                                <form method="POST" action="{{ route('admin.users.confirm-email', $user) }}" class="d-inline"
                                      data-confirm="Mark {{ $user->email }} as confirmed without the user clicking the link? Only do this when you know the address is theirs.">
                                    @csrf
                                    <button type="submit" class="btn btn-link btn-sm p-0 align-baseline ms-1">Mark as confirmed</button>
                                </form>
                                <div class="text-body-secondary">They confirm it with an emailed link at their next login.</div>
                            @endif
                        </dd>
                        <dt class="col-5 fw-normal text-body-secondary">Phone</dt>
                        <dd class="col-7">{{ $user->phone ?: '—' }}</dd>
                        <dt class="col-5 fw-normal text-body-secondary">Role</dt>
                        <dd class="col-7">
                            @if ($user->isRequester())
                                <span class="badge text-bg-primary-subtle text-primary-emphasis"><i class="bi bi-person-plus"></i> Account requester</span>
                                <div class="text-body-secondary">Can ask for new users with a mailbox.</div>
                            @else
                                User
                            @endif
                            <form method="POST" action="{{ route('admin.users.role', $user) }}" class="d-inline"
                                  data-confirm="{{ $user->isRequester() ? 'Make '.$user->name.' an ordinary user? They can no longer ask for new accounts.' : 'Make '.$user->name.' an account requester? They can ask for new users with a mailbox; you approve each one.' }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="role" value="{{ $user->isRequester() ? \App\Models\User::ROLE_USER : \App\Models\User::ROLE_REQUESTER }}">
                                <button type="submit" class="btn btn-link btn-sm p-0 align-baseline {{ $user->isRequester() ? '' : 'ms-1' }}">
                                    {{ $user->isRequester() ? 'Remove role' : 'Make account requester' }}
                                </button>
                            </form>
                        </dd>
                        <dt class="col-5 fw-normal text-body-secondary">Beta tester</dt>
                        <dd class="col-7">
                            @if ($user->is_beta_tester)
                                <span class="badge text-bg-warning"><i class="bi bi-rocket-takeoff"></i> Beta tester</span>
                                <div class="text-body-secondary">Sees the features still in beta.</div>
                            @else
                                No
                            @endif
                            <form method="POST" action="{{ route('admin.users.beta', $user) }}" class="d-inline"
                                  data-confirm="{{ $user->is_beta_tester ? 'Remove '.$user->name.' from the beta testers?' : 'Make '.$user->name.' a beta tester? They will see the features that are still in beta.' }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-link btn-sm p-0 align-baseline {{ $user->is_beta_tester ? '' : 'ms-1' }}">
                                    {{ $user->is_beta_tester ? 'Remove' : 'Make beta tester' }}
                                </button>
                            </form>
                        </dd>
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
                        <dt class="col-5 fw-normal text-body-secondary">Two-factor login</dt>
                        <dd class="col-7">
                            @if ($user->hasTwoFactor())
                                <span class="text-success-emphasis"><i class="bi bi-shield-check"></i> On</span>
                                <form method="POST" action="{{ route('admin.users.two-factor.disable', $user) }}" class="d-inline"
                                      data-confirm="Turn off two-factor login for {{ $user->name }}? Do this only when they lost their phone and their recovery codes; they can set it up again.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-link btn-sm p-0 ms-1 align-baseline">Turn off</button>
                                </form>
                            @else
                                <span class="text-body-secondary">Off</span>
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

                    <form method="POST" action="{{ route('admin.users.plan', $user) }}" class="border-top pt-3 mt-3">
                        @csrf
                        <label for="give-plan" class="form-label small fw-semibold mb-1">Give a plan or renew</label>
                        @if ($plans->isEmpty())
                            <p class="small text-body-secondary mb-0">No plans yet. <a href="{{ route('admin.plans.create') }}">Create a plan</a> first.</p>
                        @else
                            <div class="input-group input-group-sm has-validation">
                                <select id="give-plan" name="plan_id" @class(['form-select', 'is-invalid' => $errors->has('plan_id')]) required>
                                    @foreach ($plans as $plan)
                                        <option value="{{ $plan->id }}" @selected((string) old('plan_id', $user->plan_id) === (string) $plan->id)>{{ $plan->name }} · {{ $plan->priceLabel() }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-outline-primary">Give plan</button>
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
