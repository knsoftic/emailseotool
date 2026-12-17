@extends('layouts.base')

@section('body-class', 'panel-user')

@section('body')
    @php($user = auth()->user())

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

                    <div class="sidebar-label">Account</div>
                    <a href="{{ route('password.edit') }}" @class(['sidebar-link', 'active' => request()->routeIs('password.*')])>
                        <i class="bi bi-shield-lock"></i> Change Password
                    </a>
                </nav>

                <div class="sidebar-footer">Signed in as {{ $user->email }}</div>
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
                        'account' => $user,
                        'role' => 'User',
                        'passwordRoute' => route('password.edit'),
                        'logoutRoute' => route('logout'),
                    ])
                </div>
            </header>

            <main class="app-content">
                @include('partials.flash')
                @yield('content')
            </main>
        </div>
    </div>
@endsection
