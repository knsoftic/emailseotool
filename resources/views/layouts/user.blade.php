@extends('layouts.base')

@php
    $user = auth()->user();
    // Read by layouts/base: the saved theme and where the theme button saves it.
    $themePreference = $user->settings->theme;
    $themeSaveUrl = route('profile.theme');
    // Set when an admin opened this account with "Login as user".
    $impersonator = \App\Support\Impersonation::admin();
@endphp

@section('body-class', 'panel-user')

@section('body')
    <div class="app-shell">
        <aside class="app-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" aria-label="Main menu">
            <div class="sidebar-inner">
                <div class="d-flex align-items-center">
                    <a href="{{ route('dashboard') }}" class="sidebar-brand">
                        <span class="brand-mark"><i class="bi bi-envelope-paper-fill"></i></span>
                        <span>{{ config('app.name') }}<small>My Account</small></span>
                    </a>
                    <button type="button" class="btn-close ms-auto d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close menu"></button>
                </div>

                <nav class="sidebar-nav">
                    <div class="sidebar-label">Overview</div>
                    <a href="{{ route('dashboard') }}" @class(['sidebar-link', 'active' => request()->routeIs('dashboard')])>
                        <i class="bi bi-house"></i> Dashboard
                    </a>

                    <div class="sidebar-label">Email</div>
                    <a href="{{ route('mail.start') }}" @class(['sidebar-link', 'active' => request()->routeIs('mail.*')])>
                        <i class="bi bi-envelope-open"></i> Webmail
                        <span class="badge rounded-pill text-bg-primary ms-auto" data-mail-unread hidden></span>
                    </a>
                    <a href="{{ route('email-accounts.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('email-accounts.*')])>
                        <i class="bi bi-envelope-at"></i> My Email Accounts
                    </a>
                    <a href="{{ route('storage') }}" @class(['sidebar-link', 'active' => request()->routeIs('storage')])>
                        <i class="bi bi-hdd"></i> Storage
                    </a>

                    <div class="sidebar-label">Marketing</div>
                    <a href="{{ route('marketing.contacts.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('marketing.contacts.*')])>
                        <i class="bi bi-person-lines-fill"></i> Contacts
                    </a>
                    <a href="{{ route('marketing.templates.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('marketing.templates.*')])>
                        <i class="bi bi-file-earmark-richtext"></i> Templates
                    </a>
                    <a href="{{ route('marketing.campaigns.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('marketing.campaigns.*')])>
                        <i class="bi bi-send"></i> Campaigns
                    </a>

                    @php($userFeatures = \App\Support\Features::forUser($user))
                    @if ($userFeatures)
                        <div class="sidebar-label">SEO Tools</div>
                        @foreach ($userFeatures as $feature)
                            <a href="{{ route($feature['route']) }}" @class(['sidebar-link', 'active' => request()->routeIs(str_replace('.index', '.*', $feature['route']))])>
                                <i class="bi {{ $feature['icon'] }}"></i> {{ $feature['name'] }}
                                @unless ($feature['public'])
                                    <span class="badge rounded-pill text-bg-warning ms-auto">Beta</span>
                                @endunless
                            </a>
                        @endforeach
                    @endif

                    @if ($user->isRequester())
                        <div class="sidebar-label">{{ $user->roleLabel() }}</div>
                        <a href="{{ route('my-users.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('my-users.*')])>
                            <i class="bi bi-people"></i> My Users
                        </a>
                        @can('request-accounts')
                            <a href="{{ route('account-requests.index') }}" @class(['sidebar-link', 'active' => request()->routeIs('account-requests.*')])>
                                <i class="bi bi-person-plus"></i> Account Requests
                            </a>
                        @endcan
                    @endif

                    <div class="sidebar-label">Account</div>
                    <a href="{{ route('profile.edit') }}" @class(['sidebar-link', 'active' => request()->routeIs('profile.*')])>
                        <i class="bi bi-person-circle"></i> Profile &amp; Settings
                    </a>
                    <a href="{{ route('password.edit') }}" @class(['sidebar-link', 'active' => request()->routeIs('password.*')])>
                        <i class="bi bi-shield-lock"></i> Change Password
                    </a>
                    <a href="{{ route('two-factor.show') }}" @class(['sidebar-link', 'active' => request()->routeIs('two-factor.*')])>
                        <i class="bi bi-shield-check"></i> Two-factor login
                    </a>
                </nav>

                <div class="sidebar-footer">Signed in as {{ $user->email }}</div>
            </div>
        </aside>

        <div class="app-main">
            @if ($impersonator)
                <div class="impersonation-bar" role="status">
                    <div class="me-auto"><i class="bi bi-person-badge me-1"></i> Admin view: you are in <strong>{{ $user->name }}</strong>'s account ({{ $user->email }}).</div>
                    <form method="POST" action="{{ route('impersonation.leave') }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-dark"><i class="bi bi-arrow-left me-1"></i> Back to admin</button>
                    </form>
                </div>
            @endif
            <header class="app-topbar">
                <button type="button" class="btn-icon d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Open menu">
                    <i class="bi bi-list"></i>
                </button>
                <div class="topbar-title">@yield('title')</div>

                <form method="GET" action="{{ route('search') }}" class="topbar-search ms-auto d-none d-md-flex" role="search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}" maxlength="100"
                           placeholder="Search contacts, campaigns…" aria-label="Search contacts, campaigns, templates and mailboxes" data-search-box>
                    <kbd class="d-none d-lg-inline" title="Press / to search">/</kbd>
                </form>

                <div class="ms-auto ms-md-0 d-flex align-items-center gap-2">
                    <a href="{{ route('search') }}" class="btn-icon d-md-none" aria-label="Search"><i class="bi bi-search"></i></a>
                    @include('user.partials.notification-bell')
                    @include('partials.theme-toggle')
                    @include('partials.account-menu', [
                        'account' => $user,
                        'role' => $user->roleLabel(),
                        'passwordRoute' => route('password.edit'),
                        'logoutRoute' => route('logout'),
                    ])
                </div>
            </header>

            <main @class(['app-content', 'app-content-wide' => request()->routeIs('mail.*', 'marketing.contacts.index')])>
                @include('partials.flash')
                @yield('content')
            </main>

            {{-- Screen time: public/js/screen-time.js reports time on screen and with mouse/keyboard. --}}
            @if ($screenTimeView ?? null)
                <div id="screen-time" hidden data-url="{{ route('screen-time.ping', $screenTimeView) }}"
                     data-idle="{{ (int) config('screentime.idle_after_seconds') }}" data-every="{{ (int) config('screentime.report_every_seconds') }}"></div>
            @endif

            {{-- New-mail notifications (public/js/webmail.js asks every minute). --}}
            <div class="toast-container position-fixed bottom-0 end-0 p-3" id="mail-toasts"
                 data-unread-url="{{ route('mail.unread') }}" data-interval="{{ (int) config('webmail.notify_interval') }}"></div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ \App\Support\Asset::url('js/screen-time.js') }}"></script>
    <script src="{{ \App\Support\Asset::url('js/mail-alerts.js') }}"></script>
    <script src="{{ \App\Support\Asset::url('js/webmail.js') }}"></script>
    <script src="{{ \App\Support\Asset::url('js/notification-bell.js') }}"></script>
@endpush
