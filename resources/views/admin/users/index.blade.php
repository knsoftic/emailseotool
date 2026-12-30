@extends('layouts.admin')

@section('title', 'Users')

@section('content')
    <div class="page-header">
        <div>
            <h1>Users</h1>
            <p>Create and manage the people who use the platform.</p>
        </div>
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary">
            <i class="bi bi-person-plus me-1"></i> Add User
        </a>
    </div>

    @if ($requester)
        <div class="alert alert-info d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-people"></i>
            <div class="me-auto">Showing the users who belong to <a href="{{ route('admin.users.show', $requester) }}" class="alert-link">{{ $requester->name }}</a>.</div>
            <a href="{{ route('admin.users.index') }}" class="btn btn-sm btn-outline-secondary">Show all users</a>
        </div>
    @endif

    <div class="card">
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('admin.users.index') }}" class="row g-2 align-items-center">
                @if ($requester)
                    <input type="hidden" name="requester" value="{{ $requester->id }}">
                @endif
                <div class="col-md-6 col-lg-5">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Search name, username, email or phone">
                    </div>
                </div>
                <div class="col-sm-6 col-md-3 col-lg-2">
                    <select name="status" class="form-select" aria-label="Status">
                        <option value="">All statuses</option>
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="suspended" @selected($status === 'suspended')>Suspended</option>
                        <option value="expired" @selected($status === 'expired')>Expired</option>
                    </select>
                </div>
                <div class="col-sm-6 col-md-3 col-lg-2">
                    <select name="role" class="form-select" aria-label="Role">
                        <option value="">All roles</option>
                        <option value="{{ \App\Models\User::ROLE_USER }}" @selected($role === \App\Models\User::ROLE_USER)>User (no role)</option>
                        @foreach ($roles as $key => $name)
                            <option value="{{ $key }}" @selected($role === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-secondary">Filter</button>
                    @if ($search || $status || $role)
                        <a href="{{ route('admin.users.index', array_filter(['requester' => $requester?->id])) }}" class="btn btn-link text-body-secondary">Clear</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Mailboxes</th>
                        <th>Storage given</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <x-avatar :name="$user->name" />
                                    <div class="lh-sm">
                                        <a href="{{ route('admin.users.show', $user) }}" class="fw-semibold text-body text-decoration-none">{{ $user->name }}</a>
                                        @if ($user->isRequester())
                                            <span class="badge text-bg-primary-subtle text-primary-emphasis ms-1"><i class="bi {{ $user->assignedRole->icon() }}"></i> {{ $user->roleLabel() }}</span>
                                        @endif
                                        <div class="small text-body-secondary">{{ '@'.$user->username }} · {{ $user->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>{{ $user->email_accounts_count }}</td>
                            <td class="text-nowrap small">
                                {{ \App\Support\Format::megabytes((int) $user->email_accounts_sum_quota_mb) }}
                                <span class="text-body-secondary">of {{ \App\Support\Format::megabytes($user->storage_limit_mb) }}</span>
                                @if ($user->plan)
                                    <div class="text-body-secondary"><i class="bi bi-box-seam me-1"></i>{{ $user->plan->name }}</div>
                                @endif
                            </td>
                            <td><x-status-badge :status="$user->status()" /></td>
                            <td class="text-body-secondary text-nowrap">{{ \App\Support\Format::local($user->created_at)->format('d M Y') }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.users.show', $user) }}" class="btn btn-sm btn-outline-secondary" title="View details">
                                    <i class="bi bi-eye"></i><span class="visually-hidden">View {{ $user->name }}</span>
                                </a>
                                <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-sm btn-outline-secondary" title="Edit">
                                    <i class="bi bi-pencil"></i><span class="visually-hidden">Edit {{ $user->name }}</span>
                                </a>
                                @if ($user->canLogIn())
                                    <form method="POST" action="{{ route('admin.users.login-as', $user) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-primary" title="Login as user">
                                            <i class="bi bi-box-arrow-in-right"></i><span class="visually-hidden">Login as {{ $user->name }}</span>
                                        </button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="d-inline"
                                      data-confirm="Delete {{ $user->name }}{{ $user->email_accounts_count ? ' and their '.$user->email_accounts_count.' mailbox(es)' : '' }}? This cannot be undone.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                        <i class="bi bi-trash"></i><span class="visually-hidden">Delete {{ $user->name }}</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-people"></i>
                                    {{ $search || $status || $requester || $role ? 'No users match this filter.' : 'No users yet.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($users->hasPages())
            <div class="card-body border-top">{{ $users->links() }}</div>
        @endif
    </div>
@endsection
