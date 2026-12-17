@extends('layouts.user')

@section('title', $account->email)

@use('App\Support\Format')

@section('content')
    <div class="page-header">
        <div>
            <h1 class="d-flex flex-wrap align-items-center gap-2">
                {{ $account->email }}
                @if ($account->is_active)
                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle fs-6 fw-medium">Active</span>
                @else
                    <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border fs-6 fw-medium">Disabled</span>
                @endif
            </h1>
            <p><a href="{{ route('email-accounts.index') }}"><i class="bi bi-arrow-left"></i> My email accounts</a></p>
        </div>
    </div>

    @include('user.partials.server-note')

    @unless ($account->is_active)
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-pause-circle"></i>
            <div>This mailbox is disabled by your administrator: it cannot log in, send or receive mail.</div>
        </div>
    @endunless

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header">Usage</div>
                <div class="card-body">
                    @include('user.partials.meter', [
                        'label' => 'Storage',
                        'value' => Format::bytes($account->used_bytes).' / '.Format::megabytes($account->quota_mb),
                        'percent' => $account->usedPercent(),
                        'note' => $account->last_synced_at
                            ? 'Updated '.$account->last_synced_at->diffForHumans().'.'
                            : 'Updated once the mail server reports mailbox sizes.',
                    ])
                    <div class="d-flex justify-content-between small mt-3"><span>Inbox</span><span class="fw-semibold">@include('user.partials.inbox-count', ['account' => $account])</span></div>
                    <div class="d-flex justify-content-between small mt-1"><span>Sent today</span><span class="fw-semibold">{{ number_format($sentToday) }}</span></div>
                    <div class="d-flex justify-content-between small mt-1"><span>Total sent</span><span class="fw-semibold">{{ number_format($sentTotal) }}</span></div>
                    <div class="d-flex justify-content-between small mt-1"><span>Total received</span><span class="fw-semibold">{{ number_format($receivedTotal) }}</span></div>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header">Settings for mail apps (Outlook, Thunderbird, phone mail)</div>
                <div class="card-body">
                    <div class="row g-4">
                        @foreach ([
                            ['Incoming mail (IMAP)', $account->imap_enabled, '993', 'SSL/TLS'],
                            ['Outgoing mail (SMTP)', $account->smtp_enabled, '587 (or 465)', 'STARTTLS (SSL/TLS on port 465)'],
                        ] as [$heading, $allowed, $port, $security])
                            <div class="col-md-6">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <h2 class="h6 mb-0">{{ $heading }}</h2>
                                    <x-check-badge :ok="$allowed" :label="$allowed ? 'Allowed' : 'Turned off'" />
                                </div>
                                <dl class="row small mb-0">
                                    <dt class="col-4 fw-normal text-body-secondary">Server</dt>
                                    <dd class="col-8 text-break"><code>{{ $account->domain->mail_host }}</code> <x-copy-button :value="$account->domain->mail_host" /></dd>
                                    <dt class="col-4 fw-normal text-body-secondary">Port</dt>
                                    <dd class="col-8">{{ $port }}</dd>
                                    <dt class="col-4 fw-normal text-body-secondary">Security</dt>
                                    <dd class="col-8">{{ $security }}</dd>
                                    <dt class="col-4 fw-normal text-body-secondary">Username</dt>
                                    <dd class="col-8 text-break"><code>{{ $account->email }}</code> <x-copy-button :value="$account->email" /></dd>
                                    <dt class="col-4 fw-normal text-body-secondary">Password</dt>
                                    <dd class="col-8 mb-0">Your mailbox password (not your login password)</dd>
                                </dl>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card" style="max-width: 640px">
        <div class="card-header">Change mailbox password</div>
        <div class="card-body">
            <p class="small text-body-secondary">
                Sets a new password for <strong>{{ $account->email }}</strong>. Your mail apps will ask for the new one.
                To confirm it is you, enter your account login password.
            </p>
            <form method="POST" action="{{ route('email-accounts.password', $account->id) }}">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label for="current_password" class="form-label">Your account login password</label>
                    <input id="current_password" type="password" name="current_password" autocomplete="current-password" required
                           @class(['form-control', 'is-invalid' => $errors->has('current_password')])>
                    @error('current_password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="password" class="form-label">New mailbox password</label>
                        <input id="password" type="password" name="password" autocomplete="new-password" required minlength="10"
                               @class(['form-control', 'is-invalid' => $errors->has('password')])>
                        @error('password')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @else
                            <div class="form-text">At least 10 characters.</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="password_confirmation" class="form-label">Confirm new password</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Change mailbox password</button>
            </form>
        </div>
    </div>
@endsection
