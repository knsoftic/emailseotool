@extends('layouts.admin')

@section('title', 'Domains')

@section('content')
    <div class="page-header">
        <div>
            <h1>Domains</h1>
            <p>Mail domains hosted on this server and the state of their DNS.</p>
        </div>
        <a href="{{ route('admin.domains.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> Add Domain
        </a>
    </div>

    <div class="card">
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('admin.domains.index') }}" class="row g-2 align-items-center">
                <div class="col-md-6 col-lg-5">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Search domain">
                    </div>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-secondary">Search</button>
                    @if ($search)
                        <a href="{{ route('admin.domains.index') }}" class="btn btn-link text-body-secondary">Clear</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>Domain</th>
                        <th>DNS checks</th>
                        <th>Mailboxes</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($domains as $domain)
                        <tr>
                            <td>
                                <a href="{{ route('admin.domains.show', $domain) }}" class="fw-semibold text-body text-decoration-none">{{ $domain->name }}</a>
                                <div class="small text-body-secondary">Mail server: {{ $domain->mail_host }}</div>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach (\App\Models\Domain::CHECKS as $key => $label)
                                        <x-check-badge :ok="$domain->{$key.'_ok'}" :label="$label" />
                                    @endforeach
                                </div>
                                <div class="small text-body-secondary mt-1">
                                    {{ $domain->last_checked_at ? 'Checked '.$domain->last_checked_at->diffForHumans() : 'Not checked yet' }}
                                </div>
                            </td>
                            <td>{{ $domain->email_accounts_count }}</td>
                            <td>
                                @if ($domain->is_active)
                                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Active</span>
                                @else
                                    <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border">Disabled</span>
                                @endif
                                @if ($domain->isVerified())
                                    <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle">Verified</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.domains.show', $domain) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-gear"></i> DNS &amp; details</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <i class="bi bi-globe2"></i>
                                    @if ($search)
                                        No domain matches "{{ $search }}".
                                    @else
                                        No domains yet. <a href="{{ route('admin.domains.create') }}">Add your first domain</a> to create mailboxes on it.
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($domains->hasPages())
            <div class="card-body border-top">{{ $domains->links() }}</div>
        @endif
    </div>
@endsection
