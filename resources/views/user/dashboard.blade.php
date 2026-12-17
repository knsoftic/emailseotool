@extends('layouts.user')

@section('title', 'Dashboard')

@section('content')
    <div class="page-header">
        <div>
            <h1>Welcome, {{ $user->name }}</h1>
            <p>Your account at a glance.</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-body p-4 d-flex align-items-center gap-3">
                    <x-avatar :name="$user->name" size="lg" />
                    <div class="min-w-0">
                        <div class="h5 mb-1">{{ $user->name }}</div>
                        <div class="text-body-secondary text-break">{{ $user->email }}</div>
                    </div>
                </div>
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between bg-transparent">
                        <span class="text-body-secondary">Account status</span>
                        <x-status-badge :active="$user->is_active" />
                    </div>
                    <div class="list-group-item d-flex justify-content-between bg-transparent">
                        <span class="text-body-secondary">Member since</span>
                        <span>{{ $user->created_at->format('d M Y') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-body p-4">
                    <div class="stat-icon bg-warning-subtle text-warning-emphasis mb-3"><i class="bi bi-shield-lock"></i></div>
                    <h2 class="h6 fw-semibold">Security</h2>
                    <p class="text-body-secondary small">If your administrator set your password, change it to one only you know.</p>
                    <a href="{{ route('password.edit') }}" class="btn btn-primary btn-sm">Change password</a>
                </div>
            </div>
        </div>
    </div>
@endsection
