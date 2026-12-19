@extends('layouts.auth')

@section('title', 'Two-factor login')
@section('body-class', ($admin ? 'panel-admin' : 'panel-user').' panel-auth')
@section('subtitle', 'One more step')

@section('content')
    <form method="POST" action="{{ $action }}" novalidate>
        @csrf

        <p class="small text-body-secondary">
            Open your authenticator app (Google Authenticator, Microsoft Authenticator or similar) and enter the 6-digit code for {{ config('app.name') }}.
        </p>

        <div class="mb-3">
            <label for="code" class="form-label">Code</label>
            <div class="input-group has-validation">
                <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                <input id="code" type="text" name="code" inputmode="numeric" maxlength="32" placeholder="123456"
                       @class(['form-control', 'is-invalid' => $errors->has('code')])
                       required autofocus autocomplete="one-time-code">
                @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="form-text">Lost your phone? Enter one of your recovery codes (like k7m2p-x9q4r) instead.</div>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Verify and sign in</button>
    </form>
@endsection

@section('footnote')
    <a href="{{ $loginUrl }}" class="text-body-secondary">Back to sign in</a>
@endsection
