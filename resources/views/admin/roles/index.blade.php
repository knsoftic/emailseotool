@extends('layouts.admin')

@section('title', 'Roles')

@section('content')
    <div class="page-header">
        <div>
            <h1>Roles</h1>
            <p>What people who lead other users, such as a teacher, may do and see. They only ever see the users who belong to them.</p>
        </div>
        <a href="{{ route('admin.roles.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> New role
        </a>
    </div>

    <div class="row g-3">
        @foreach ($roles as $role)
            <div class="col-xl-6">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div class="min-w-0">
                                <h2 class="h5 mb-1"><i class="bi {{ $role->icon() }} me-1" aria-hidden="true"></i>{{ $role->name }}</h2>
                                @if ($role->description)
                                    <div class="small text-body-secondary text-break">{{ $role->description }}</div>
                                @endif
                                <a href="{{ route('admin.users.index', ['role' => $role->key]) }}" class="small">{{ number_format($role->users_count) }} {{ \Illuminate\Support\Str::plural('user', $role->users_count) }}</a>
                            </div>
                            <div class="d-flex gap-2">
                                <a href="{{ route('admin.roles.edit', $role) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-sliders me-1"></i> Change<span class="visually-hidden"> {{ $role->name }}</span></a>
                                @unless ($role->isBuiltIn())
                                    <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" data-confirm="Delete the role &quot;{{ $role->name }}&quot;?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete {{ $role->name }}">
                                            <i class="bi bi-trash"></i><span class="visually-hidden">Delete {{ $role->name }}</span>
                                        </button>
                                    </form>
                                @endunless
                            </div>
                        </div>

                        @foreach (\App\Models\Role::PERMISSIONS as $group => $permissions)
                            <div class="small fw-semibold mt-3 mb-1">{{ $group }}</div>
                            <ul class="role-list">
                                @foreach ($permissions as $permission => [$title])
                                    @php($allowed = $role->allows($permission))
                                    <li @class(['text-body-tertiary' => ! $allowed])>
                                        <i @class(['bi', 'bi-check-circle-fill text-success' => $allowed, 'bi-dash-circle' => ! $allowed]) aria-hidden="true"></i>
                                        {{ $title }}<span class="visually-hidden">: {{ $allowed ? 'yes' : 'no' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <p class="small text-body-secondary mt-3 mb-0">
        Everybody else ({{ number_format($ordinary) }}) is an ordinary user and sees only their own account.
        Give somebody a role on their page under <a href="{{ route('admin.users.index') }}">Users</a>; there you also choose which teacher a user belongs to.
    </p>
@endsection
