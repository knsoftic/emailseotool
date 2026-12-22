@extends('layouts.auth')

@section('title', 'Forgot password')
@section('body-class', 'panel-user panel-auth')
@section('subtitle', 'Choose a new password')

@section('content')
    <p class="small text-body-secondary">Enter the email you log in with. We send a link to it to choose a new password.</p>

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="email" class="form-label">Email</label>
            <div class="input-group has-validation">
                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                <input id="email" type="email" name="email" value="{{ old('email') }}"
                       @class(['form-control', 'is-invalid' => $errors->has('email')])
                       required autofocus autocomplete="username">
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Send me a link</button>
    </form>
@endsection

@section('footnote')
    <a href="{{ route('login') }}"><i class="bi bi-arrow-left me-1"></i>Back to login</a>
@endsection
