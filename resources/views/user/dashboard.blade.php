@extends('layouts.user')

@section('title', 'Dashboard')

@use('App\Support\Format')

@section('content')
    <div class="page-header">
        <div>
            <h1>Welcome, {{ $user->name }}</h1>
            <p>Your email, campaigns and limits at a glance.</p>
        </div>
    </div>

    @include('user.partials.server-note')

    @if ($guideSteps !== [])
        @include('user.partials.getting-started', ['steps' => $guideSteps, 'done' => $guideDone])
    @endif

    @if ($expiresSoon)
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-clock-history"></i>
            <div>Your account expires on <strong>{{ $user->expires_at->format('d M Y') }}</strong> ({{ $user->expires_at->diffForHumans() }}). Contact your administrator to extend it.</div>
        </div>
    @endif

    @foreach ($fullAccounts as $account)
        <div class="alert alert-danger d-flex gap-2">
            <i class="bi bi-hdd-fill"></i>
            <div><strong>{{ $account->email }}</strong> is {{ $account->usedPercent() }}% full. Delete old mail or ask your administrator for more storage; a full mailbox cannot receive new mail.</div>
        </div>
    @endforeach

    @if ($user->daily_send_limit > 0 && $sentToday >= $user->daily_send_limit)
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-send-x"></i>
            <div>You have reached today's sending limit of {{ number_format($user->daily_send_limit) }} emails. Sending is possible again tomorrow.</div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        @foreach ([
            ['Unread emails', $inboxSynced ? number_format($unreadTotal) : '—', $inboxSynced ? number_format($inboxTotal).' in inbox · '.$accounts->count().' '.\Illuminate\Support\Str::plural('mailbox', $accounts->count()) : ($accounts->isEmpty() ? 'No mailbox yet' : 'Shown once the mail server is connected'), 'bi-envelope-at', 'primary', route('email-accounts.index')],
            ['Emails sent', number_format($sentTotal), 'Today: '.number_format($sentToday).' of '.number_format($user->daily_send_limit), 'bi-send', 'info', null],
            ['Emails received', number_format($receivedTotal), 'Today: '.number_format($receivedToday), 'bi-inbox', 'success', null],
            ['Storage used', Format::bytes($usedBytes), 'of '.Format::megabytes($allocatedMb).' in your mailboxes', 'bi-hdd', 'warning', route('storage')],
        ] as [$label, $value, $sub, $icon, $color, $href])
            <div class="col-sm-6 col-xl-3">
                <div class="card stat-card h-100 position-relative">
                    <div class="stat-icon bg-{{ $color }}-subtle text-{{ $color }}-emphasis"><i class="bi {{ $icon }}"></i></div>
                    <div class="min-w-0">
                        <div class="stat-label">{{ $label }}</div>
                        <div class="stat-value">{{ $value }}</div>
                        <div class="small text-body-secondary text-truncate" title="{{ $sub }}">{{ $sub }}</div>
                    </div>
                    @if ($href)
                        <a href="{{ $href }}" class="stretched-link" aria-label="{{ $label }}: open"></a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @include('user.partials.dashboard-campaigns')

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>My email accounts</span>
                    @if ($accounts->isNotEmpty())
                        <a href="{{ route('email-accounts.index') }}" class="small fw-semibold text-decoration-none">All details <i class="bi bi-arrow-right"></i></a>
                    @endif
                </div>
                @if ($accounts->isEmpty())
                    <div class="empty-state">
                        <i class="bi bi-envelope-at"></i>
                        Your administrator has not created an email account for you yet.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Email address</th><th>Inbox</th><th>Storage</th><th>Status</th><th class="text-end"></th></tr></thead>
                            <tbody>
                                @foreach ($accounts as $account)
                                    <tr>
                                        <td class="fw-semibold">{{ $account->email }}</td>
                                        <td class="text-nowrap">@include('user.partials.inbox-count', ['account' => $account])</td>
                                        <td style="min-width: 150px">@include('partials.mailbox-usage', ['account' => $account])</td>
                                        <td>
                                            @if ($account->is_active)
                                                <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Active</span>
                                            @else
                                                <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border">Disabled</span>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            @if ($account->is_active)
                                                <a href="{{ route('mail.index', $account->id) }}" class="btn btn-sm btn-outline-primary text-nowrap">
                                                    <i class="bi bi-envelope-open"></i> Open
                                                </a>
                                            @endif
                                            <a href="{{ route('email-accounts.show', $account->id) }}" class="btn btn-sm btn-outline-secondary text-nowrap">
                                                <i class="bi bi-gear"></i> Settings
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>My account</span>
                    <x-status-badge :status="$user->status()" />
                </div>
                <div class="card-body">
                    <dl class="row small mb-3">
                        <dt class="col-5 fw-normal text-body-secondary">Username</dt>
                        <dd class="col-7 text-break">{{ $user->username }}</dd>
                        <dt class="col-5 fw-normal text-body-secondary">Login email</dt>
                        <dd class="col-7 text-break">{{ $user->email }}</dd>
                        <dt class="col-5 fw-normal text-body-secondary">Member since</dt>
                        <dd class="col-7">{{ $user->localTime($user->created_at)->format('d M Y') }}</dd>
                        @if ($user->plan)
                            <dt class="col-5 fw-normal text-body-secondary">Plan</dt>
                            <dd class="col-7">{{ $user->plan->name }} <span class="text-body-secondary">· {{ $user->plan->priceLabel() }}</span></dd>
                        @endif
                        <dt class="col-5 fw-normal text-body-secondary">Account expiry</dt>
                        <dd class="col-7">{{ $user->expires_at ? $user->expires_at->format('d M Y') : 'Never' }}</dd>
                        <dt class="col-5 fw-normal text-body-secondary">Previous login</dt>
                        <dd class="col-7 mb-0">@include('user.partials.previous-login')</dd>
                    </dl>

                    <div class="mb-3">
                        @include('user.partials.meter', [
                            'label' => 'Sent today',
                            'value' => number_format($sentToday).' / '.number_format($user->daily_send_limit),
                            'percent' => $sendPercent,
                        ])
                    </div>
                    @include('user.partials.meter', [
                        'label' => 'Storage given to mailboxes',
                        'value' => Format::megabytes($allocatedMb).' / '.Format::megabytes($user->storage_limit_mb),
                        'percent' => \App\Services\UserUsage::percent($allocatedMb, $user->storage_limit_mb),
                    ])
                </div>
            </div>
        </div>
    </div>
@endsection
