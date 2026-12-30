@extends('layouts.base')

@section('body-class', 'panel-admin')

@section('body')
    @php($admin = auth('admin')->user())

    <div class="app-shell">
        <aside class="app-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" data-bs-theme="dark" aria-label="Admin menu">
            <div class="sidebar-inner">
                <div class="d-flex align-items-center">
                    <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
                        <span class="brand-mark"><i class="bi bi-envelope-paper-fill"></i></span>
                        <span>{{ config('app.name') }}<small>Admin Panel</small></span>
                    </a>
                    <button type="button" class="btn-close ms-auto d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close menu"></button>
                </div>

                <nav class="sidebar-nav">
                    <div class="sidebar-label">Overview</div>
                    <a href="{{ route('admin.dashboard') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.dashboard')])>
                        <i class="bi bi-grid-1x2"></i> Dashboard
                    </a>

                    <div class="sidebar-label">Management</div>
                    <a href="{{ route('admin.users.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.users.*')])>
                        <i class="bi bi-people"></i> Users
                    </a>
                    @php($pendingRequests = \App\Models\AccountRequest::pending()->count())
                    <a href="{{ route('admin.roles.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.roles.*')])>
                        <i class="bi bi-person-gear"></i> Roles
                    </a>
                    <a href="{{ route('admin.account-requests.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.account-requests.*')])>
                        <i class="bi bi-person-plus"></i> Account Requests
                        @if ($pendingRequests > 0)
                            <span class="badge rounded-pill text-bg-warning ms-auto" title="{{ $pendingRequests }} waiting for approval">{{ $pendingRequests }}</span>
                        @endif
                    </a>
                    <a href="{{ route('admin.plans.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.plans.*')])>
                        <i class="bi bi-box-seam"></i> Plans
                    </a>
                    <a href="{{ route('admin.activity.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.activity.*')])>
                        <i class="bi bi-activity"></i> Student Activity
                    </a>
                    <a href="{{ route('admin.niches.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.niches.*')])>
                        <i class="bi bi-tags"></i> Niches
                    </a>
                    <a href="{{ route('admin.email-accounts.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.email-accounts.*')])>
                        <i class="bi bi-envelope-at"></i> Email Accounts
                    </a>
                    <a href="{{ route('admin.domains.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.domains.*')])>
                        <i class="bi bi-globe2"></i> Domains
                    </a>
                    <a href="{{ route('admin.mail-server.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.mail-server.*')])>
                        <i class="bi bi-hdd-network"></i> Mail Server
                    </a>
                    @php($mailQueue = app(\App\Services\Mail\MailQueue::class))
                    <a href="{{ route('admin.mail-queue.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.mail-queue.*')])>
                        <i class="bi bi-hourglass-split"></i> Email Queue
                        @if ($mailQueue->waiting())
                            <span @class(['badge rounded-pill ms-auto', 'text-bg-danger' => $mailQueue->portIsClosed(), 'text-bg-secondary' => ! $mailQueue->portIsClosed()])
                                title="{{ $mailQueue->waiting() }} waiting to go out{{ $mailQueue->portIsClosed() ? ', port 25 is closed' : '' }}">{{ $mailQueue->waiting() }}</span>
                        @endif
                    </a>

                    <div class="sidebar-label">Beta</div>
                    <a href="{{ route('admin.beta-features.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.beta-features.*') && ! request()->routeIs('admin.beta-features.api-list')])>
                        <i class="bi bi-rocket-takeoff"></i> Beta Features
                    </a>
                    <a href="{{ route('admin.beta-features.api-list') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.beta-features.api-list')])>
                        <i class="bi bi-list-ul"></i> SEO API list
                    </a>

                    <div class="sidebar-label">Account</div>
                    <a href="{{ route('admin.password.edit') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.password.*')])>
                        <i class="bi bi-shield-lock"></i> Change Password
                    </a>
                    <a href="{{ route('admin.two-factor.show') }}" @class(['sidebar-link', 'active' => request()->routeIs('admin.two-factor.*')])>
                        <i class="bi bi-shield-check"></i> Two-factor login
                    </a>
                </nav>

                <div class="sidebar-footer">Signed in as {{ $admin->email }}</div>
            </div>
        </aside>

        <div class="app-main">
            <header class="app-topbar">
                <button type="button" class="btn-icon d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Open menu">
                    <i class="bi bi-list"></i>
                </button>
                <div class="topbar-title">@yield('title')</div>

                <div class="ms-auto d-flex align-items-center gap-2">
                    @include('partials.theme-toggle')
                    @include('partials.account-menu', [
                        'account' => $admin,
                        'role' => 'Administrator',
                        'passwordRoute' => route('admin.password.edit'),
                        'logoutRoute' => route('admin.logout'),
                    ])
                </div>
            </header>

            <main class="app-content">
                @include('partials.flash')
                @include('partials.generated-password')
                @yield('content')
            </main>
        </div>
    </div>
@endsection
