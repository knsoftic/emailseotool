@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="card">
        <h1>Welcome, {{ auth()->user()->name }} 👋</h1>
        <p class="muted">
            You are logged in as
            <span class="badge badge-{{ auth()->user()->role }}">{{ ucfirst(auth()->user()->role) }}</span>
            ({{ auth()->user()->email }}).
        </p>

        @if (auth()->user()->isAdmin())
            <p>
                Total users: <strong>{{ \App\Models\User::count() }}</strong>
                &nbsp;·&nbsp; Active: <strong>{{ \App\Models\User::where('is_active', true)->count() }}</strong>
            </p>
            <div class="actions">
                <a href="{{ route('admin.users.index') }}" class="btn">Manage Users</a>
                <a href="{{ route('admin.users.create') }}" class="btn btn-primary">+ Add User</a>
            </div>
        @endif
    </div>
@endsection
