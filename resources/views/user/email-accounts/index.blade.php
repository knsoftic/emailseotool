@extends('layouts.user')

@section('title', 'My Email Accounts')

@section('content')
    <div class="page-header">
        <div>
            <h1>My Email Accounts</h1>
            <p>Your mailboxes, their storage and the settings for mail apps.</p>
        </div>
    </div>

    @include('user.partials.server-note')

    @if ($accounts->isEmpty())
        <div class="card">
            <div class="empty-state">
                <i class="bi bi-envelope-at"></i>
                Your administrator has not created an email account for you yet.
            </div>
        </div>
    @else
        <div class="row g-3">
            @foreach ($accounts as $account)
                <div class="col-md-6 col-xl-4">
                    <div class="card h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
                                <div class="min-w-0">
                                    <div class="fw-semibold text-break">{{ $account->email }}</div>
                                    <div class="small text-body-secondary">Created {{ auth()->user()->localTime($account->created_at)->format('d M Y') }}</div>
                                </div>
                                @if ($account->is_active)
                                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Active</span>
                                @else
                                    <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border">Disabled</span>
                                @endif
                            </div>

                            @include('partials.mailbox-usage', ['account' => $account])

                            <div class="d-flex justify-content-between small mt-3"><span>Inbox</span><span>@include('user.partials.inbox-count', ['account' => $account])</span></div>

                            <div class="d-flex gap-1 mt-3">
                                <x-check-badge :ok="$account->imap_enabled" label="IMAP" />
                                <x-check-badge :ok="$account->smtp_enabled" label="SMTP" />
                            </div>
                        </div>
                        <div class="card-footer bg-transparent d-flex flex-wrap gap-2">
                            @if ($account->is_active)
                                <a href="{{ route('mail.index', $account->id) }}" class="btn btn-sm btn-primary">
                                    <i class="bi bi-envelope-open me-1"></i> Open webmail
                                </a>
                            @endif
                            <a href="{{ route('email-accounts.show', $account->id) }}" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-gear me-1"></i> Settings &amp; password
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
