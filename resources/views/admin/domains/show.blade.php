@extends('layouts.admin')

@section('title', $domain->name)

@section('content')
    <div class="page-header">
        <div>
            <h1 class="d-flex flex-wrap align-items-center gap-2">
                {{ $domain->name }}
                @if ($domain->is_active)
                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle fs-6 fw-medium">Active</span>
                @else
                    <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border fs-6 fw-medium">Disabled</span>
                @endif
                @if ($domain->isVerified())
                    <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle fs-6 fw-medium"><i class="bi bi-patch-check me-1"></i>Verified</span>
                @else
                    <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle fs-6 fw-medium">Not verified</span>
                @endif
            </h1>
            <p>Mail server: {{ $domain->mail_host }} · Added {{ \App\Support\Format::local($domain->created_at)->format('d M Y') }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.domains.check', $domain) }}">
                @csrf
                <button type="submit" class="btn btn-primary"><i class="bi bi-arrow-repeat me-1"></i> Check DNS</button>
            </form>
            <a href="{{ route('admin.domains.edit', $domain) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil"></i> Edit</a>
            <form method="POST" action="{{ route('admin.domains.destroy', $domain) }}" data-confirm="Delete the domain {{ $domain->name }}?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Delete</button>
            </form>
        </div>
    </div>

    @unless (config('mailserver.connected'))
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-hdd-network"></i>
            <div>
                The mail server (Postfix + Dovecot) is not connected yet. You can already add the DNS records;
                the SSL check passes once the mail server runs. See <a href="{{ route('admin.mail-server.index') }}">Mail Server</a>.
            </div>
        </div>
    @endunless

    <div class="row g-3 mb-3">
        <div class="col-xl-5">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>DNS status</span>
                    <span class="small text-body-secondary fw-normal">
                        {{ $domain->last_checked_at ? 'Checked '.$domain->last_checked_at->diffForHumans() : 'Not checked yet' }}
                    </span>
                </div>
                <ul class="list-group list-group-flush">
                    @foreach (\App\Models\Domain::CHECKS + ['ptr' => 'PTR'] as $key => $label)
                        @php($ok = $key === 'ptr' ? ($report['ptr']['ok'] ?? null) : $domain->{$key.'_ok'})
                        <li class="list-group-item bg-transparent d-flex gap-3">
                            <div style="width: 5.5rem" class="flex-shrink-0"><x-check-badge :ok="$ok" :label="$label" /></div>
                            <div class="small text-body-secondary text-break">
                                {{ $report[$key]['message'] ?? ($key === 'ptr' ? 'Reverse DNS of the server IP (information only).' : 'Click "Check DNS" after adding the records.') }}
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div class="col-xl-7">
            <div class="card h-100">
                <div class="card-header">Mailboxes on {{ $domain->name }}</div>
                @if ($domain->emailAccounts->isEmpty())
                    <div class="empty-state">
                        <i class="bi bi-inbox"></i>
                        No mailboxes on this domain yet.
                        @if ($domain->is_active)
                            <a href="{{ route('admin.email-accounts.create', ['domain' => $domain->id]) }}">Create one</a>.
                        @endif
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Mailbox</th><th>Owner</th><th>Quota</th></tr></thead>
                            <tbody>
                                @foreach ($domain->emailAccounts as $account)
                                    <tr>
                                        <td><a href="{{ route('admin.email-accounts.edit', $account) }}" class="text-body fw-semibold text-decoration-none">{{ $account->email }}</a></td>
                                        <td><a href="{{ route('admin.users.show', $account->user) }}" class="text-decoration-none">{{ $account->user->name }}</a></td>
                                        <td class="text-nowrap">{{ \App\Support\Format::megabytes($account->quota_mb) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">DNS records to add at your domain provider</div>
        <div class="card-body border-bottom small text-body-secondary">
            Log in where you bought <strong>{{ $domain->name }}</strong> (or your DNS host, e.g. Cloudflare), open the DNS settings and add these records.
            Changes can take from a few minutes up to 24 hours. Then click <strong>Check DNS</strong>.
            @unless (config('mailserver.ip'))
                <br><i class="bi bi-info-circle"></i> Set <code>MAIL_SERVER_IP</code> in <code>.env</code> to see your real server IP below instead of YOUR_SERVER_IP.
            @endunless
        </div>
        <div class="table-responsive">
            <table class="table align-middle dns-table">
                <thead>
                    <tr><th>Type</th><th>Host / Name</th><th>Value</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @foreach ($records as $record)
                        <tr>
                            <td><span class="badge bg-secondary-subtle text-secondary-emphasis border">{{ $record['type'] }}</span></td>
                            <td>
                                <div class="d-flex align-items-start gap-2">
                                    <code class="text-break">{{ $record['host'] }}</code>
                                    <x-copy-button :value="$record['host']" />
                                </div>
                            </td>
                            <td>
                                <div class="d-flex align-items-start gap-2">
                                    <code class="text-break dns-value">{{ $record['value'] }}</code>
                                    <x-copy-button :value="$record['value']" />
                                </div>
                                @isset($record['priority'])
                                    <div class="small text-body-secondary">Priority: {{ $record['priority'] }}</div>
                                @endisset
                                <div class="small text-body-secondary">{{ $record['note'] }}</div>
                            </td>
                            <td>
                                @if ($record['check'])
                                    <x-check-badge :ok="$domain->{$record['check'].'_ok'}" :label="\App\Models\Domain::CHECKS[$record['check']]" />
                                @else
                                    <x-check-badge :ok="$report['ptr']['ok'] ?? null" label="PTR" />
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
