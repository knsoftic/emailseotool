@extends('layouts.auth')

@section('title', 'Confirm your email')
@section('body-class', 'panel-user panel-auth')
@section('subtitle', 'One more step: confirm your email address')

@section('content')
    <div class="text-center mb-3">
        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary-emphasis" style="width:56px;height:56px;font-size:1.6rem">
            <i class="bi bi-envelope-check"></i>
        </span>
    </div>
    <p>We sent a link to <strong>{{ $user->email }}</strong>. Open that email and click <strong>Confirm email address</strong>; then this panel opens.</p>
    <p class="small text-body-secondary">Not there after a few minutes? Look in the spam folder, or send a new link. If the email address is wrong, ask your administrator to correct it.</p>

    <form method="POST" action="{{ route('verification.send') }}" class="mb-2">
        @csrf
        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold"><i class="bi bi-send me-1"></i>Send a new link</button>
    </form>
    <a href="{{ route('verification.notice') }}" class="btn btn-outline-secondary w-100">I have confirmed it</a>

    <form method="POST" action="{{ route('logout') }}" class="text-center mt-3">
        @csrf
        <button type="submit" class="btn btn-link btn-sm p-0">Log out</button>
    </form>
@endsection
