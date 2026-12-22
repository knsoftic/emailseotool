@extends('layouts.user')

@section('title', 'Campaigns')

@section('content')
    <div class="page-header">
        <div>
            <h1>Campaigns</h1>
            <p>Send a template to the contacts you pick with filters, a few emails at a time, and see who got it and who replied.</p>
        </div>
        <a href="{{ route('marketing.campaigns.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> New campaign
        </a>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Campaign</th>
                        <th>Status</th>
                        <th style="min-width: 160px">Progress</th>
                        <th class="text-end">Delivered</th>
                        <th class="text-end">Replied</th>
                        <th class="text-end">Not delivered</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($campaigns as $campaign)
                        @php
                            $c = $counts->get($campaign->id, collect());
                            $total = $c->sum();
                            $pending = $c->get('pending', 0);
                            $done = $total - $pending;
                            $percent = $total > 0 ? (int) floor($done * 100 / $total) : 0;
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('marketing.campaigns.report', $campaign) }}" class="fw-semibold text-decoration-none">{{ $campaign->name }}</a>
                                <a href="{{ route('marketing.campaigns.create', ['copy' => $campaign->id]) }}" class="small text-body-secondary ms-2 text-nowrap" title="A new campaign with the same filters, template, mailboxes and speed"><i class="bi bi-copy"></i> Copy</a>
                                <div class="small text-body-secondary text-truncate" style="max-width: 320px">
                                    @php
                                        $from = $campaign->senders->isNotEmpty() ? $campaign->senders : collect(array_filter([$campaign->emailAccount]));
                                    @endphp
                                    {{ $from->first()?->email ?? 'Mailbox deleted' }}{{ $from->count() > 1 ? ' +'.($from->count() - 1).' more' : '' }} · {{ $campaign->per_hour }}/hour
                                </div>
                            </td>
                            <td>
                                @include('user.marketing.campaigns._status', ['status' => $campaign->status, 'kind' => 'campaign'])
                                @if ($campaign->status === 'scheduled' && $campaign->scheduled_at)
                                    <div class="small text-body-secondary">{{ auth()->user()->localTime($campaign->scheduled_at)->format('d M, H:i') }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 6px" role="progressbar" aria-label="Emails processed" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                                        <div class="progress-bar" style="width: {{ $percent }}%"></div>
                                    </div>
                                    <span class="small text-body-secondary text-nowrap">{{ $done }} / {{ $total }}</span>
                                </div>
                            </td>
                            <td class="text-end">{{ $c->get('delivered', 0) + $c->get('replied', 0) }}</td>
                            <td class="text-end fw-semibold text-success">{{ $c->get('replied', 0) }}</td>
                            <td class="text-end {{ $c->get('failed', 0) > 0 ? 'text-danger' : '' }}">{{ $c->get('failed', 0) }}</td>
                            <td class="small text-body-secondary text-nowrap">{{ auth()->user()->localTime($campaign->created_at)->format('d M Y, H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="bi bi-send"></i>
                                    No campaigns yet. <a href="{{ route('marketing.campaigns.create') }}">Start the first one</a>: pick contacts with filters and send them a template.
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($campaigns->hasPages())
            <div class="card-body border-top">{{ $campaigns->links() }}</div>
        @endif
    </div>
@endsection
