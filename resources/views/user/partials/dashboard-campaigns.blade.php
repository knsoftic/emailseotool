{{-- Dashboard: email campaigns at a glance (DashboardController::campaigns). --}}
<div class="row g-3 mb-3">
    @foreach ([
        ['Campaign emails today', number_format($campaignSentToday), 'Since midnight', 'bi-send-check', 'primary', route('marketing.campaigns.index')],
        ['Replies today', number_format($repliesToday), 'To campaign emails', 'bi-reply-fill', 'success', null],
        ['Reply rate', $replyRate === null ? '—' : $replyRate.'%', $replyRate === null ? 'Last 30 days' : number_format($replied30).' of '.number_format($sent30).' · 30 days', 'bi-graph-up-arrow', 'info', null],
        ['Running campaigns', number_format($runningCount), $pausedCount > 0 ? $pausedCount.' paused' : 'Sending or scheduled', 'bi-broadcast', 'warning', route('marketing.campaigns.index')],
    ] as [$label, $value, $sub, $icon, $color, $href])
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card h-100 position-relative">
                <div class="stat-icon bg-{{ $color }}-subtle text-{{ $color }}-emphasis"><i class="bi {{ $icon }}"></i></div>
                <div class="min-w-0">
                    <div class="stat-label">{{ $label }}</div>
                    <div class="stat-value">{{ $value }}</div>
                    <div class="small text-body-secondary text-truncate" title="{{ $sub }}">{{ $sub }}</div>
                </div>
                @if ($href)
                    <a href="{{ $href }}" class="stretched-link" aria-label="{{ $label }}: open"></a>
                @endif
            </div>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Running campaigns</span>
                <a href="{{ route('marketing.campaigns.create') }}" class="small fw-semibold text-decoration-none"><i class="bi bi-plus-lg"></i> New campaign</a>
            </div>
            @if ($runningCampaigns->isEmpty())
                <div class="empty-state">
                    <i class="bi bi-send"></i>
                    {{ $hasCampaigns ? 'No campaign is running right now.' : 'You have not sent a campaign yet.' }}
                    <div class="mt-3">
                        <a href="{{ route('marketing.campaigns.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-send me-1"></i> Start a campaign</a>
                    </div>
                </div>
            @else
                <ul class="list-group list-group-flush">
                    @foreach ($runningCampaigns as $campaign)
                        @php
                            $done = $campaign->total_count - $campaign->pending_count;
                            $percent = $campaign->total_count > 0 ? (int) round($done / $campaign->total_count * 100) : 0;
                        @endphp
                        <li class="list-group-item position-relative">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <a href="{{ route('marketing.campaigns.report', $campaign) }}" class="fw-semibold text-body text-decoration-none text-break stretched-link me-auto">{{ $campaign->name }}</a>
                                @include('user.marketing.campaigns._status', ['status' => $campaign->status, 'kind' => 'campaign'])
                            </div>
                            <div class="progress" style="height: 6px" role="progressbar" aria-label="{{ $campaign->name }}: emails processed" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar" style="width: {{ $percent }}%"></div>
                            </div>
                            <div class="small text-body-secondary mt-1">
                                {{ number_format($done) }} of {{ number_format($campaign->total_count) }} processed · {{ number_format($campaign->replied_count) }} {{ \Illuminate\Support\Str::plural('reply', $campaign->replied_count) }}
                                @if ($campaign->status === \App\Models\Campaign::STATUS_SCHEDULED && $campaign->scheduled_at?->isFuture())
                                    · starts {{ $user->localTime($campaign->scheduled_at)->format('d M, H:i') }}
                                @endif
                            </div>
                            @if ($campaign->status === \App\Models\Campaign::STATUS_PAUSED && $campaign->notice)
                                <div class="small text-warning-emphasis text-break mt-1">{{ $campaign->notice }}</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="col-xl-6">
        <div class="card h-100">
            <div class="card-header">Latest replies</div>
            @if ($latestReplies->isEmpty())
                <div class="empty-state">
                    <i class="bi bi-reply"></i>
                    No replies yet. Answers to your campaign emails show up here.
                </div>
            @else
                <ul class="list-group list-group-flush">
                    @foreach ($latestReplies as $reply)
                        @php
                            $box = $reply->email_account_id ?? $reply->campaign?->email_account_id;
                        @endphp
                        <li class="list-group-item d-flex align-items-center gap-3">
                            <div class="min-w-0 me-auto">
                                <div class="fw-semibold text-break">{{ $reply->site_name ?: $reply->domain }}</div>
                                <div class="small text-body-secondary text-break">
                                    {{ $reply->email }}{{ $reply->reply_subject ? ' · “'.$reply->reply_subject.'”' : '' }}
                                </div>
                                <div class="small text-body-secondary">
                                    {{ $reply->replied_at ? $user->localTime($reply->replied_at)->format('d M, H:i') : '' }}
                                    @if ($reply->campaign)
                                        · <a href="{{ route('marketing.campaigns.report', $reply->campaign_id) }}" class="text-body-secondary">{{ $reply->campaign->name }}</a>
                                    @endif
                                </div>
                            </div>
                            @if ($reply->reply_uid && $box)
                                <a href="{{ route('mail.show', ['account' => $box, 'uid' => $reply->reply_uid, 'folder' => 'INBOX']) }}" class="btn btn-sm btn-success text-nowrap">
                                    <i class="bi bi-envelope-open me-1"></i> Read
                                </a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
