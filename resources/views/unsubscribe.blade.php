@extends('layouts.auth')

@section('title', 'Unsubscribe')
@section('body-class', 'panel-user panel-auth')
@section('subtitle', 'Email preferences')

@section('content')
    @if ($recipient === null)
        <h2 class="h5">This link does not work</h2>
        <p class="mb-0 text-body-secondary">The unsubscribe link is incomplete or too old. If you copied it from an email, copy the whole link and try again, or reply to the email and ask not to be emailed.</p>
    @elseif ($done)
        <div class="text-center">
            <i class="bi bi-check-circle text-success fs-1"></i>
            <h2 class="h5 mt-2">You are unsubscribed</h2>
            <p class="mb-0 text-body-secondary">
                <strong>{{ $recipient->email }}</strong> will not get more emails from
                {{ $recipient->campaign->emailAccount?->email ?? 'this sender' }}.
            </p>
        </div>
    @else
        <h2 class="h5">Unsubscribe?</h2>
        <p class="text-body-secondary">
            <strong>{{ $recipient->email }}</strong> will not get more emails from
            {{ $recipient->campaign->emailAccount?->email ?? 'this sender' }}.
        </p>
        <form method="POST" action="{{ route('marketing.unsubscribe.store', $token) }}">
            @csrf
            <button type="submit" class="btn btn-primary w-100">Unsubscribe</button>
        </form>
    @endif
@endsection

@section('footnote', 'You only need to do this once.')
