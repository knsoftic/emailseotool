@extends('layouts.auth')

@section('title', $welcome ? 'Set your password' : 'Choose a new password')
@section('body-class', 'panel-user panel-auth')
@section('subtitle', $welcome ? 'Welcome! Choose the password for your account' : 'Choose a new password')

@section('content')
    <form method="POST" action="{{ route('password.store') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        @if ($welcome)
            <input type="hidden" name="welcome" value="1">
        @endif

        <div class="mb-3">
            <label for="email" class="form-label">Email</label>
            <div class="input-group has-validation">
                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}"
                       @class(['form-control', 'is-invalid' => $errors->has('email')])
                       required autocomplete="username" @if ($email === '') autofocus @endif>
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">New password</label>
            <div class="input-group has-validation">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input id="password" type="password" name="password"
                       @class(['form-control', 'is-invalid' => $errors->has('password')])
                       required autocomplete="new-password" @if ($email !== '') autofocus @endif>
                @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="form-text">At least 8 characters.</div>
        </div>

        <div class="mb-4">
            <label for="password_confirmation" class="form-label">Repeat the new password</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required autocomplete="new-password">
            </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">{{ $welcome ? 'Set password' : 'Change password' }}</button>
    </form>

    @if ($errors->has('email'))
        <p class="small mt-3 mb-0"><a href="{{ route('password.request') }}">Get a new link</a></p>
    @endif
@endsection

@section('footnote')
    <a href="{{ route('login') }}"><i class="bi bi-arrow-left me-1"></i>Back to login</a>
@endsection
