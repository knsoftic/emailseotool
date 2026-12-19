@extends('layouts.admin')

@section('title', 'Email Accounts')

@section('content')
    <div class="page-header">
        <div>
            <h1>Email Accounts</h1>
            <p>Mailboxes on your domains. Each one belongs to a user.</p>
        </div>
        <a href="{{ route('admin.email-accounts.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> Create Mailbox
        </a>
    </div>

    @include('admin.email-accounts._server-note')

    <div class="card">
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('admin.email-accounts.index') }}" class="row g-2 align-items-center">
                <div class="col-md-5 col-lg-4">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Search mailbox or owner">
                    </div>
                </div>
                <div class="col-sm-6 col-md-3 col-lg-3">
                    <select name="domain" class="form-select" aria-label="Domain">
                        <option value="">All domains</option>
                        @foreach ($domains as $domain)
                            <option value="{{ $domain->id }}" @selected($domainId === $domain->id)>{{ $domain->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-md-2">
                    <select name="status" class="form-select" aria-label="Status">
                        <option value="">All statuses</option>
                        <option value="active" @selected($status === 'active')>Enabled</option>
                        <option value="disabled" @selected($status === 'disabled')>Disabled</option>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-secondary">Filter</button>
                    @if ($search || $domainId || $status)
                        <a href="{{ route('admin.email-accounts.index') }}" class="btn btn-link text-body-secondary">Clear</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>Mailbox</th>
                        <th>Owner</th>
                        <th>Storage</th>
                        <th>Access</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($accounts as $account)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $account->email }}</div>
                                <div class="small text-body-secondary">Created {{ \App\Support\Format::local($account->created_at)->format('d M Y') }}</div>
                            </td>
                            <td><a href="{{ route('admin.users.show', $account->user) }}" class="text-decoration-none">{{ $account->user->name }}</a></td>
                            <td style="min-width: 150px">
                                @include('partials.mailbox-usage', ['account' => $account])
                            </td>
                            <td class="text-nowrap">
                                <x-check-badge :ok="$account->imap_enabled" label="IMAP" />
                                <x-check-badge :ok="$account->smtp_enabled" label="SMTP" />
                            </td>
                            <td>
                                @if ($account->is_active)
                                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Enabled</span>
                                @else
                                    <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border">Disabled</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @include('admin.email-accounts._actions', ['account' => $account, 'from' => 'list'])
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-inbox"></i>
                                    @if ($search || $domainId || $status)
                                        No mailbox matches this filter.
                                    @else
                                        No mailboxes yet. <a href="{{ route('admin.email-accounts.create') }}">Create the first one</a>.
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($accounts->hasPages())
            <div class="card-body border-top">{{ $accounts->links() }}</div>
        @endif
    </div>
@endsection
