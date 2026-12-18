@extends('layouts.admin')

@section('title', 'Dashboard')

@use('App\Support\Format')

@php
    $hasTraffic = collect($traffic)->sum(fn ($d) => $d['out'] + $d['in']) > 0;
    $hasDelivery = collect($delivery)->sum('value') > 0;
@endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>Welcome back, {{ auth('admin')->user()->name }}</h1>
            <p>Here is what is happening on the platform.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.email-accounts.create') }}" class="btn btn-outline-secondary">
                <i class="bi bi-envelope-plus me-1"></i> Create Mailbox
            </a>
            <a href="{{ route('admin.users.create') }}" class="btn btn-primary">
                <i class="bi bi-person-plus me-1"></i> Add User
            </a>
        </div>
    </div>

    @unless (config('mailserver.connected'))
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-hdd-network"></i>
            <div>
                The mail server is not connected yet. Users, domains and mailboxes work now; sent / received
                figures start counting once mail flows through the server. See <a href="{{ route('admin.mail-server.index') }}">Mail Server</a>.
            </div>
        </div>
    @endunless

    @if ($pendingWork)
        <div class="card mb-3 pending-work">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-list-check me-1"></i> Pending work</span>
                <span class="badge text-bg-warning">{{ count($pendingWork) }} open</span>
            </div>
            <ul class="list-group list-group-flush">
                @foreach ($pendingWork as $item)
                    <li class="list-group-item d-flex gap-3 align-items-start">
                        <i class="bi {{ $item['icon'] }} text-warning-emphasis fs-5 lh-1 mt-1"></i>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-semibold">{{ $item['title'] }}</div>
                            <div class="small text-body-secondary">{{ $item['detail'] }}</div>
                        </div>
                        <span class="badge text-bg-light border flex-shrink-0">{{ $item['phase'] }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="card-footer small text-body-secondary">Each item leaves this list by itself once it is built (or, for the server, once it is set).</div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        @foreach ([
            ['Total users', number_format($totalUsers), $newThisMonth.' new this month', 'bi-people', 'primary', route('admin.users.index')],
            ['Active users', number_format($activeUsers), 'Can log in now', 'bi-person-check', 'success', route('admin.users.index', ['status' => 'active'])],
            ['Suspended users', number_format($suspendedUsers), $expiredUsers.' more expired', 'bi-person-slash', 'danger', route('admin.users.index', ['status' => 'suspended'])],
            ['Email accounts', number_format($totalAccounts), 'On '.$totalDomains.' '.\Illuminate\Support\Str::plural('domain', $totalDomains).($disabledAccounts ? ' · '.$disabledAccounts.' disabled' : ''), 'bi-envelope-at', 'info', route('admin.email-accounts.index')],
            ['Emails sent', number_format($sentTotal), 'Today: '.number_format($sentToday), 'bi-send', 'primary', null],
            ['Emails received', number_format($receivedTotal), 'Today: '.number_format($receivedToday), 'bi-inbox', 'info', null],
            ['Failed emails', number_format($failedTotal), 'Bounce rate: '.($bounceRate === null ? '—' : $bounceRate.'%'), 'bi-exclamation-octagon', 'danger', null],
            ['Storage used', Format::bytes($storageUsedBytes), 'Quota given: '.Format::megabytes($storageAllocatedMb).($disk['free'] !== null ? ' · '.Format::bytes($disk['free']).' free on disk' : ''), 'bi-hdd', 'warning', null],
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
                        <a href="{{ $href }}" class="stretched-link" aria-label="{{ $label }}: open list"></a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Email traffic</span>
                    <span class="small text-body-secondary fw-normal">Last {{ count($traffic) }} days</span>
                </div>
                <div class="card-body">
                    @if ($hasTraffic)
                        @include('admin.partials.traffic-chart')
                    @else
                        <div class="empty-state">
                            <i class="bi bi-bar-chart"></i>
                            No emails sent or received in the last {{ count($traffic) }} days.
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Delivery statistics</span>
                    <span class="small text-body-secondary fw-normal">All outgoing mail</span>
                </div>
                <div class="card-body">
                    @if ($hasDelivery)
                        <x-bar-list :items="$delivery" unit="emails" />
                        <div class="d-flex justify-content-between small text-body-secondary border-top pt-3 mt-3">
                            <span>Bounce rate</span>
                            <span class="fw-semibold text-body">{{ $bounceRate === null ? '—' : $bounceRate.'%' }}</span>
                        </div>
                    @else
                        <div class="empty-state">
                            <i class="bi bi-send-check"></i>
                            No outgoing mail yet. Delivered, bounced and failed counts appear here from the real server results.
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>New users</span>
                    <span class="small text-body-secondary fw-normal">Last 6 months</span>
                </div>
                <div class="card-body">
                    @if (collect($usersPerMonth)->sum('value') > 0)
                        <x-bar-list :items="$usersPerMonth" unit="users" />
                    @else
                        <div class="empty-state"><i class="bi bi-person-plus"></i>No users created in the last 6 months.</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Mailboxes per domain</span>
                    <a href="{{ route('admin.domains.index') }}" class="small fw-semibold text-decoration-none">All domains <i class="bi bi-arrow-right"></i></a>
                </div>
                <div class="card-body">
                    @if ($mailboxesPerDomain->isEmpty())
                        <div class="empty-state">
                            <i class="bi bi-globe2"></i>
                            No domains yet. <a href="{{ route('admin.domains.create') }}">Add a domain</a>.
                        </div>
                    @else
                        <x-bar-list unit="mailboxes" :items="$mailboxesPerDomain->map(fn ($d) => [
                            'label' => $d->name,
                            'value' => $d->email_accounts_count,
                            'href' => route('admin.domains.show', $d),
                        ])->all()" />
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <span>Recent users</span>
            <a href="{{ route('admin.users.index') }}" class="small fw-semibold text-decoration-none">View all <i class="bi bi-arrow-right"></i></a>
        </div>

        @if ($recentUsers->isEmpty())
            <div class="empty-state">
                <i class="bi bi-people"></i>
                No users yet. <a href="{{ route('admin.users.create') }}">Create the first one</a>.
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr><th>User</th><th>Mailboxes</th><th>Status</th><th>Created</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($recentUsers as $user)
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <x-avatar :name="$user->name" />
                                        <div class="lh-sm">
                                            <a href="{{ route('admin.users.show', $user) }}" class="fw-semibold text-body text-decoration-none">{{ $user->name }}</a>
                                            <div class="small text-body-secondary">{{ $user->email }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>{{ $user->email_accounts_count }}</td>
                                <td><x-status-badge :status="$user->status()" /></td>
                                <td class="text-body-secondary">{{ $user->created_at->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
