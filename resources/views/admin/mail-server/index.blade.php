@extends('layouts.admin')

@section('title', 'Mail Server')

@section('content')
    <div class="page-header">
        <div>
            <h1>Mail Server</h1>
            <p>Live checks of Postfix, Dovecot and the background jobs, and the latest emails.</p>
        </div>
        <a href="{{ route('admin.mail-server.index', request()->query()) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-repeat me-1"></i> Check again
        </a>
    </div>

    @unless (config('mailserver.connected'))
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-hdd-network"></i>
            <div>
                The mail server is not installed on this server yet. Run <code>deploy/mailserver-install.sh</code> as root
                (see <code>docs/INSTALLATION.md</code>, part B). The checks below turn green once it runs.
            </div>
        </div>
    @endunless

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header">Health checks</div>
                <ul class="list-group list-group-flush">
                    @foreach ($checks as $check)
                        <li class="list-group-item bg-transparent d-flex gap-3 align-items-start">
                            <div class="flex-shrink-0 pt-1">
                                @if ($check['ok'] === true)
                                    <i class="bi bi-check-circle-fill text-success" title="OK"></i><span class="visually-hidden">OK</span>
                                @elseif ($check['ok'] === false)
                                    <i class="bi bi-x-circle-fill text-danger" title="Problem"></i><span class="visually-hidden">Problem</span>
                                @else
                                    <i class="bi bi-dash-circle text-body-secondary" title="Not set up"></i><span class="visually-hidden">Not set up</span>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <div class="fw-semibold small">{{ $check['label'] }}</div>
                                <div class="small text-body-secondary text-break">{{ $check['detail'] }}</div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header">Settings</div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-5 fw-normal text-body-secondary">Status</dt>
                        <dd class="col-7">
                            @if (config('mailserver.connected'))
                                <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Connected</span>
                            @else
                                <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border">Not installed</span>
                            @endif
                        </dd>
                        <dt class="col-5 fw-normal text-body-secondary">Mail host</dt>
                        <dd class="col-7 text-break">{{ config('mailserver.hostname') ?: '—' }}</dd>
                        <dt class="col-5 fw-normal text-body-secondary">Server IP</dt>
                        <dd class="col-7">{{ config('mailserver.ip') ?: '—' }}</dd>
                        <dt class="col-5 fw-normal text-body-secondary">Active domains</dt>
                        <dd class="col-7"><a href="{{ route('admin.domains.index') }}">{{ number_format($activeDomains) }}</a></dd>
                        <dt class="col-5 fw-normal text-body-secondary">Mailboxes</dt>
                        <dd class="col-7"><a href="{{ route('admin.email-accounts.index') }}">{{ number_format($mailboxes) }}</a></dd>
                        <dt class="col-5 fw-normal text-body-secondary">Mail apps</dt>
                        <dd class="col-7 mb-0">
                            IMAP {{ config('mailserver.ports.imaps') }} (SSL)<br>
                            SMTP {{ config('mailserver.ports.submission') }} (STARTTLS) or {{ config('mailserver.ports.submissions') }} (SSL)
                        </dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <span>Email activity</span>
            <form method="GET" action="{{ route('admin.mail-server.index') }}" class="d-flex flex-wrap gap-2">
                <select name="direction" class="form-select form-select-sm w-auto" aria-label="Direction" onchange="this.form.submit()">
                    <option value="">Sent and received</option>
                    <option value="out" @selected($direction === 'out')>Sent</option>
                    <option value="in" @selected($direction === 'in')>Received</option>
                </select>
                <select name="status" class="form-select form-select-sm w-auto" aria-label="Status" onchange="this.form.submit()">
                    <option value="">Any status</option>
                    @foreach (['sent' => 'Delivered', 'received' => 'Received', 'queued' => 'Queued (retrying)', 'bounced' => 'Bounced', 'failed' => 'Failed'] as $value => $label)
                        <option value="{{ $value }}" @selected($logStatus === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">Filter</button></noscript>
            </form>
        </div>

        @if ($logs->isEmpty())
            <div class="empty-state">
                <i class="bi bi-envelope-paper"></i>
                No emails recorded yet. Every email sent from or received by a mailbox shows up here within a minute.
            </div>
        @else
            @php
                $badgeFor = fn (string $status) => match ($status) {
                    'sent', 'received' => 'success',
                    'queued' => 'warning',
                    default => 'danger',
                };
            @endphp

            {{-- Phones: one block per email. --}}
            <ul class="list-group list-group-flush d-md-none">
                @foreach ($logs as $log)
                    @php($badge = $badgeFor($log->status))
                    <li class="list-group-item small">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <span class="text-break">
                                <i class="bi {{ $log->direction === 'in' ? 'bi-box-arrow-in-down text-success' : 'bi-send text-primary' }}" title="{{ $log->direction === 'in' ? 'Received' : 'Sent' }}"></i>
                                {{ $log->emailAccount?->email ?? 'deleted mailbox' }}
                            </span>
                            <span class="badge rounded-pill bg-{{ $badge }}-subtle text-{{ $badge }}-emphasis border border-{{ $badge }}-subtle">{{ ucfirst($log->status) }}</span>
                        </div>
                        <div class="text-break mt-1">
                            {{ $log->direction === 'in' ? 'from '.($log->from_email ?: '—') : 'to '.($log->to_email ?: '—') }}
                        </div>
                        <div class="text-break fw-medium">{{ $log->subject ?: '—' }}</div>
                        @if ($log->smtp_response && $log->status !== 'received')
                            <div class="text-body-secondary text-break mt-1">{{ \Illuminate\Support\Str::limit($log->smtp_response, 160) }}</div>
                        @endif
                        <div class="text-body-secondary mt-1">{{ \App\Support\Format::local($log->created_at)?->format('d M H:i') }}</div>
                    </li>
                @endforeach
            </ul>

            {{-- Tablets and computers: table. --}}
            <div class="table-responsive d-none d-md-block">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr><th>Time</th><th>Mailbox</th><th>From / To</th><th>Subject</th><th>Result</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            @php($badge = $badgeFor($log->status))
                            <tr>
                                <td class="text-nowrap small">{{ \App\Support\Format::local($log->created_at)?->format('d M H:i') }}</td>
                                <td class="small text-break">
                                    <i class="bi {{ $log->direction === 'in' ? 'bi-box-arrow-in-down text-success' : 'bi-send text-primary' }}" title="{{ $log->direction === 'in' ? 'Received' : 'Sent' }}"></i>
                                    {{ $log->emailAccount?->email ?? 'deleted mailbox' }}
                                </td>
                                <td class="small text-break">
                                    {{ $log->direction === 'in' ? 'from '.($log->from_email ?: '—') : 'to '.($log->to_email ?: '—') }}
                                </td>
                                <td class="small text-break">{{ $log->subject ?: '—' }}</td>
                                <td class="small">
                                    <span class="badge rounded-pill bg-{{ $badge }}-subtle text-{{ $badge }}-emphasis border border-{{ $badge }}-subtle">{{ ucfirst($log->status) }}</span>
                                    @if ($log->smtp_response && $log->status !== 'received')
                                        <div class="text-body-secondary text-break mt-1" style="max-width: 22rem">{{ \Illuminate\Support\Str::limit($log->smtp_response, 160) }}</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($logs->hasPages())
                <div class="card-body border-top">{{ $logs->links() }}</div>
            @endif
        @endif
    </div>
@endsection
