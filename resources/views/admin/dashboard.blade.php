@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
    <div class="page-header">
        <div>
            <h1>Welcome back, {{ auth('admin')->user()->name }}</h1>
            <p>Here is what is happening on the platform.</p>
        </div>
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary">
            <i class="bi bi-person-plus me-1"></i> Add User
        </a>
    </div>

    <div class="row g-3 mb-4">
        @foreach ([
            ['Total Users', $totalUsers, 'bi-people', 'primary'],
            ['Active Users', $activeUsers, 'bi-person-check', 'success'],
            ['Suspended Users', $suspendedUsers, 'bi-person-slash', 'danger'],
            ['New This Month', $newThisMonth, 'bi-calendar-plus', 'info'],
        ] as [$label, $value, $icon, $color])
            <div class="col-sm-6 col-xl-3">
                <div class="card stat-card h-100">
                    <div class="stat-icon bg-{{ $color }}-subtle text-{{ $color }}-emphasis"><i class="bi {{ $icon }}"></i></div>
                    <div>
                        <div class="stat-value">{{ number_format($value) }}</div>
                        <div class="stat-label">{{ $label }}</div>
                    </div>
                </div>
            </div>
        @endforeach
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
                        <tr><th>User</th><th>Status</th><th>Created</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($recentUsers as $user)
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <x-avatar :name="$user->name" />
                                        <div class="lh-sm">
                                            <a href="{{ route('admin.users.edit', $user) }}" class="fw-semibold text-body text-decoration-none">{{ $user->name }}</a>
                                            <div class="small text-body-secondary">{{ $user->email }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td><x-status-badge :active="$user->is_active" /></td>
                                <td class="text-body-secondary">{{ $user->created_at->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
