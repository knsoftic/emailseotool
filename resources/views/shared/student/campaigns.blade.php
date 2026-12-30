{{-- A user's campaigns with their results, read-only. Expects $user, $campaigns, $counts and $showMailboxes. --}}
@use('App\Support\Format')

<div class="card">
    @if ($campaigns->isEmpty())
        <div class="empty-state"><i class="bi bi-send"></i>{{ $user->name }} has not made any campaigns yet.</div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Campaign</th>
                        <th>Status</th>
                        <th class="text-end">Emails</th>
                        <th class="text-end">Delivered</th>
                        <th class="text-end">Replied</th>
                        <th class="text-end">Not delivered</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($campaigns as $campaign)
                        @php
                            $c = $counts->get($campaign->id, collect());
                            $from = $campaign->senders->isNotEmpty() ? $campaign->senders : collect(array_filter([$campaign->emailAccount]));
                        @endphp
                        <tr>
                            <td class="text-break">
                                <div class="fw-semibold">{{ $campaign->name }}</div>
                                @if ($showMailboxes)
                                    <div class="small text-body-secondary">{{ $from->first()?->email ?? 'Mailbox deleted' }}{{ $from->count() > 1 ? ' +'.($from->count() - 1).' more' : '' }} · {{ $campaign->per_hour }}/hour</div>
                                @endif
                            </td>
                            <td>@include('user.marketing.campaigns._status', ['status' => $campaign->status, 'kind' => 'campaign'])</td>
                            <td class="text-end text-nowrap">{{ number_format($c->sum() - $c->get('pending', 0)) }} / {{ number_format($c->sum()) }}</td>
                            <td class="text-end">{{ number_format($c->get('delivered', 0) + $c->get('replied', 0)) }}</td>
                            <td class="text-end fw-semibold text-success">{{ number_format($c->get('replied', 0)) }}</td>
                            <td @class(['text-end', 'text-danger' => $c->get('failed', 0) > 0])>{{ number_format($c->get('failed', 0)) }}</td>
                            <td class="small text-body-secondary text-nowrap">{{ Format::local($campaign->created_at)->format('d M Y, H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($campaigns->hasPages())
            <div class="card-body border-top">{{ $campaigns->links() }}</div>
        @endif
    @endif
</div>
