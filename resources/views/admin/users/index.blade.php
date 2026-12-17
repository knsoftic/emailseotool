@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <div class="page-head">
        <h1>Users</h1>
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary">+ Add User</a>
    </div>

    <div class="card">
        <form method="GET" action="{{ route('admin.users.index') }}" class="search">
            <input type="search" name="search" value="{{ $search }}" placeholder="Search name or email…">
            <button type="submit" class="btn">Search</button>
            @if ($search)
                <a href="{{ route('admin.users.index') }}" class="btn">Clear</a>
            @endif
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td>
                                {{ $user->name }}
                                @if ($user->is(auth()->user())) <span class="muted">(you)</span> @endif
                            </td>
                            <td>{{ $user->email }}</td>
                            <td><span class="badge badge-{{ $user->role }}">{{ ucfirst($user->role) }}</span></td>
                            <td>
                                <span class="badge {{ $user->is_active ? 'badge-active' : 'badge-inactive' }}">
                                    {{ $user->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="muted">{{ $user->created_at->format('d M Y') }}</td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-sm">Edit</a>
                                    @unless ($user->is(auth()->user()))
                                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                              onsubmit="return confirm('Delete {{ addslashes($user->name) }}? This cannot be undone.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">No users found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $users->links('pagination::default') }}
    </div>
@endsection
