@extends('layouts.base')

@section('body')
    <div class="auth-wrap">
        <div class="auth-theme">@include('partials.theme-toggle')</div>

        <div class="auth-card">
            <div class="text-center mb-4">
                <span class="brand-mark brand-mark-lg mb-3"><i class="bi bi-envelope-paper-fill"></i></span>
                <h1 class="auth-title">{{ config('app.name') }}</h1>
                <p class="text-body-secondary mb-0">@yield('subtitle')</p>
            </div>

            @if (session('status'))
                <div class="alert alert-success small" role="status"><i class="bi bi-check-circle me-1"></i>{{ session('status') }}</div>
            @endif

            <div class="card">
                <div class="card-body p-4">
                    @yield('content')
                </div>
            </div>

            <p class="text-center text-body-secondary small mt-3 mb-0">@yield('footnote')</p>
        </div>
    </div>
@endsection
