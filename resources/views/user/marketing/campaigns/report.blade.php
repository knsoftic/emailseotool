@extends('layouts.user')

@section('title', $campaign->name)

@php
    $user = auth()->user();
    $total = array_sum($counts);
    $processed = $total - $counts['pending'];
    $percent = $total > 0 ? (int) floor($processed * 100 / $total) : 0;
    $tabUrl = fn (string $tab) => route('marketing.campaigns.report', array_filter(['campaign' => $campaign->id, 'tab' => $tab === 'all' ? null : $tab, 'search' => $search ?: null]));
    $tiles = [
        ['replied', 'Replied', 'bi-reply-fill', 'success', $counts['replied'], 'Answered your email'],
        ['delivered', 'Delivered', 'bi-check2-all', 'primary', $counts['delivered'], 'Reached their mail server'],
        ['sent', 'Sent', 'bi-send', 'info', $counts['sent'], 'Waiting for delivery news'],
        ['failed', 'Not delivered', 'bi-x-octagon', 'danger', $counts['failed'], 'Refused or bounced'],
        ['pending', 'Pending', 'bi-hourglass-split', 'secondary', $counts['pending'], 'Not sent yet'],
        ['unsubscribed', 'Unsubscribed', 'bi-slash-circle', 'warning', $counts['unsubscribed'], 'Asked for no more emails'],
    ];
    $tabs = [
        'all' => ['All', $total],
        'replied' => ['Replied', $counts['replied']],
        'delivered' => ['Delivered', $counts['delivered']],
        'sent' => ['Sent', $counts['sent']],
        'failed' => ['Not delivered', $counts['failed']],
        'pending' => ['Pending', $counts['pending']],
        'unsubscribed' => ['Unsubscribed', $counts['unsubscribed']],
        'cancelled' => ['Not sent', $counts['cancelled']],
    ];
@endphp

@section('content')
    <div class="page-header">
        <div class="min-w-0">
            <h1 class="d-flex flex-wrap align-items-center gap-2">
                <span class="text-break">{{ $campaign->name }}</span>
                @include('user.marketing.campaigns._status', ['status' => $campaign->status, 'kind' => 'campaign'])
            </h1>
            <p class="text-break">
                @php
                    $from = $campaign->sendingAccounts();
                @endphp
                From <strong>{{ $from->isEmpty() ? 'a deleted mailbox' : $from->pluck('email')->join(', ') }}</strong>{{ $from->count() > 1 ? ' (in turn, random order)' : '' }}
                · {{ $campaign->per_hour }} emails an hour
                · {{ $campaign->send_to === 'all' ? 'every email of a contact' : 'first email of each contact' }}
                · template: {{ $campaign->template?->name ?? 'deleted (its text was kept)' }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('marketing.campaigns.create', ['copy' => $campaign->id]) }}" class="btn btn-outline-secondary" title="A new campaign with the same filters, template, mailboxes and speed">
                <i class="bi bi-copy me-1"></i> Copy
            </a>
            <a href="{{ route('marketing.campaigns.report', ['campaign' => $campaign->id] + request()->only(['tab', 'search', 'page'])) }}" class="btn btn-outline-secondary" title="Load the latest results">
                <i class="bi bi-arrow-clockwise"></i><span class="visually-hidden">Refresh</span>
            </a>
            @if ($campaign->isActive())
                <form method="POST" action="{{ route('marketing.campaigns.pause', $campaign) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-warning"><i class="bi bi-pause-fill me-1"></i> Pause</button>
                </form>
            @elseif ($campaign->status === 'paused')
                <form method="POST" action="{{ route('marketing.campaigns.resume', $campaign) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary"><i class="bi bi-play-fill me-1"></i> Resume</button>
                </form>
            @endif
            @unless ($campaign->isFinished())
                <form method="POST" action="{{ route('marketing.campaigns.cancel', $campaign) }}"
                      data-confirm="Stop this campaign? The {{ $counts['pending'] }} emails that were not sent yet will not be sent. This cannot be undone.">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger"><i class="bi bi-stop-fill me-1"></i> Stop</button>
                </form>
            @endunless
            <a href="{{ route('marketing.campaigns.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Campaigns</a>
        </div>
    </div>

    @if ($campaign->isActive() && ! \App\Console\Commands\SendCampaigns::schedulerRuns())
        <div class="alert alert-danger d-flex gap-2">
            <i class="bi bi-exclamation-octagon"></i>
            <div>The server's scheduler has not run in the last 10 minutes, so no campaign emails are going out right now. Please ask the administrator to set up the cron job (shown on the admin dashboard). Nothing is lost: sending starts as soon as it runs.</div>
        </div>
    @endif

    @if ($campaign->notice && ! $campaign->isFinished())
        <div class="alert alert-warning d-flex gap-2"><i class="bi bi-exclamation-triangle"></i><div>{{ $campaign->notice }}</div></div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2 small">
                <span><strong>{{ $processed }}</strong> of {{ $total }} emails processed</span>
                <span class="text-body-secondary">
                    @if ($campaign->status === 'scheduled' && $campaign->scheduled_at)
                        Starts {{ $user->localTime($campaign->scheduled_at)->format('d M Y, H:i') }}
                    @elseif ($campaign->status === 'sending' && $campaign->next_send_at)
                        Next email about {{ $user->localTime($campaign->next_send_at)->format('H:i') }}
                    @elseif ($campaign->completed_at)
                        Ended {{ $user->localTime($campaign->completed_at)->format('d M Y, H:i') }}
                    @endif
                    @if ($campaign->status !== 'scheduled' && $counts['pending'] > 0 && $campaign->isActive())
                        · about {{ max(1, (int) ceil($counts['pending'] / max(1, $campaign->per_hour))) }} h left
                    @endif
                </span>
            </div>
            <div class="progress" style="height: 8px" role="progressbar" aria-label="Emails processed" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar" style="width: {{ $percent }}%"></div>
            </div>
        </div>
    </div>

    @if ($campaign->followUps->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <span class="fw-semibold"><i class="bi bi-arrow-repeat me-1"></i> Follow-ups</span>
                <span class="small text-body-secondary">to contacts who have not replied, in the same conversation</span>
                @if ($followUpStats['waiting'] > 0)
                    <form method="POST" action="{{ route('marketing.campaigns.stop-follow-ups', $campaign) }}" class="ms-auto"
                          data-confirm="Stop the follow-ups of this campaign? The {{ $followUpStats['waiting'] }} follow-ups still waiting will not be sent. This cannot be undone.">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-stop-fill me-1"></i> Stop follow-ups</button>
                    </form>
                @endif
            </div>
            <div class="card-body">
                <div class="row g-2">
                    @foreach ($campaign->followUps as $followUp)
                        <div class="col-md-6 col-xl-4">
                            <div class="border rounded p-2 h-100 small">
                                <div class="fw-semibold">Follow-up {{ $followUp->position }}</div>
                                <div class="text-body-secondary text-break">{{ $followUp->template?->name ?? 'Template deleted (its text was kept)' }}</div>
                                <div class="text-body-secondary">{{ $followUp->wait_days }} {{ \Illuminate\Support\Str::plural('day', $followUp->wait_days) }} after the email before</div>
                                <div class="mt-1"><strong>{{ $followUpStats['sent'][$followUp->position] ?? 0 }}</strong> sent</div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="small text-body-secondary mt-2">
                    @if ($followUpStats['waiting'] > 0)
                        <strong class="text-body">{{ $followUpStats['waiting'] }}</strong> {{ \Illuminate\Support\Str::plural('contact', $followUpStats['waiting']) }} waiting for a follow-up{{ $followUpStats['next'] ? ', the next one about '.$user->localTime($followUpStats['next'])->format('d M, H:i') : '' }}.
                        @unless ($campaign->followUpsRun()) <span class="text-warning-emphasis">Paused with the campaign.</span> @endunless
                    @else
                        No follow-ups waiting.
                    @endif
                    @foreach ($followUpStats['stopped'] as $reason => $n)
                        · {{ \App\Models\CampaignRecipient::FOLLOW_UP_STOPS[$reason] ?? $reason }}: {{ $n }}
                    @endforeach
                    · Each follow-up counts toward your daily sending limit.
                </div>
            </div>
        </div>
    @endif

    <div class="row g-3 mb-4">
        @foreach ($tiles as [$key, $label, $icon, $color, $value, $sub])
            <div class="col-6 col-md-4 col-xxl-2">
                <div @class(['card stat-card campaign-tile h-100 position-relative', 'active' => $tab === $key])>
                    <div class="stat-icon bg-{{ $color }}-subtle text-{{ $color }}-emphasis"><i class="bi {{ $icon }}"></i></div>
                    <div class="min-w-0">
                        <div class="stat-label">{{ $label }}</div>
                        <div class="stat-value">{{ $value }}</div>
                        <div class="small text-body-secondary text-truncate" title="{{ $sub }}">{{ $sub }}</div>
                    </div>
                    <a href="{{ $tabUrl($key) }}" class="stretched-link" aria-label="Show {{ $label }}"></a>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-body border-bottom d-flex flex-wrap align-items-center gap-2">
            <ul class="nav nav-pills flex-wrap gap-1 me-auto">
                @foreach ($tabs as $key => [$label, $count])
                    @if ($key === 'all' || $count > 0 || $tab === $key)
                        <li class="nav-item">
                            <a href="{{ $tabUrl($key) }}" @class(['nav-link py-1 px-3', 'active' => $tab === $key])>
                                {{ $label }} <span class="badge text-bg-light ms-1">{{ $count }}</span>
                            </a>
                        </li>
                    @endif
                @endforeach
            </ul>
            <form method="GET" action="{{ route('marketing.campaigns.report', $campaign) }}" class="d-flex gap-2">
                @if ($tab !== 'all')
                    <input type="hidden" name="tab" value="{{ $tab }}">
                @endif
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Website or email" aria-label="Search">
                <button type="submit" class="btn btn-sm btn-outline-secondary">Search</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Website</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>When</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recipients as $r)
                        <tr>
                            <td class="min-w-0">
                                <div class="fw-semibold text-break">{{ $r->site_name ?: $r->domain }}</div>
                                <div class="small text-body-secondary">
                                    {{ $r->site_name ? $r->domain : '' }}
                                    @if ($r->contact)
                                        {{ $r->contact->niche ? '· '.$r->contact->niche : '' }}
                                        {{ $r->contact->da !== null ? '· DA '.$r->contact->da : '' }}
                                    @endif
                                </div>
                            </td>
                            <td class="text-break small">
                                {{ $r->email }}
                                @if ($from->count() > 1 && $r->emailAccount)
                                    <div class="text-body-secondary">from {{ $r->emailAccount->email }}</div>
                                @endif
                            </td>
                            <td>
                                @include('user.marketing.campaigns._status', ['status' => $r->status])
                                @if ($r->status === 'replied' && $r->reply_subject)
                                    <div class="small text-body-secondary text-break mt-1">“{{ $r->reply_subject }}”</div>
                                @elseif ($r->error)
                                    <div @class(['small text-break mt-1', 'text-danger' => $r->status === 'failed', 'text-body-secondary' => $r->status !== 'failed'])>{{ $r->error }}</div>
                                @endif
                                @if ($campaign->followUps->isNotEmpty() && ($r->follow_ups_sent > 0 || $r->next_follow_up_at || $r->follow_up_stopped))
                                    <div class="small text-body-secondary mt-1">
                                        <i class="bi bi-arrow-repeat"></i>
                                        {{ $r->follow_ups_sent }} of {{ $campaign->followUps->count() }} follow-ups sent
                                        @if ($r->next_follow_up_at)
                                            · next {{ $user->localTime($r->next_follow_up_at)->format('d M') }}
                                        @elseif ($r->follow_up_stopped && $r->follow_up_stopped !== $r->status)
                                            · ended: {{ \App\Models\CampaignRecipient::FOLLOW_UP_STOPS[$r->follow_up_stopped] ?? $r->follow_up_stopped }}
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="small text-body-secondary text-nowrap">
                                @php
                                    $at = $r->replied_at ?? $r->unsubscribed_at ?? $r->delivered_at ?? $r->sent_at;
                                @endphp
                                {{ $at ? $user->localTime($at)->format('d M, H:i') : '–' }}
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($r->status === 'replied' && $r->reply_uid && ($r->email_account_id ?? $campaign->email_account_id))
                                    <a href="{{ route('mail.show', ['account' => $r->email_account_id ?? $campaign->email_account_id, 'uid' => $r->reply_uid, 'folder' => 'INBOX']) }}" class="btn btn-sm btn-success">
                                        <i class="bi bi-envelope-open me-1"></i> Read reply
                                    </a>
                                @endif
                                @if ($r->contact)
                                    <a href="{{ route('marketing.contacts.edit', ['contact' => $r->contact_id, 'back' => request()->fullUrl()]) }}" class="btn btn-sm btn-outline-secondary" title="Update this contact (price, status, notes)">
                                        <i class="bi bi-pencil"></i><span class="visually-hidden">Edit contact {{ $r->domain }}</span>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <i class="bi bi-inbox"></i>
                                    {{ $search !== '' ? 'Nothing matches this search.' : 'No emails with this status yet.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($recipients->hasPages())
            <div class="card-body border-top">{{ $recipients->links() }}</div>
        @endif

        <div class="card-body border-top small text-body-secondary">
            <strong>Sent</strong>: your mail server took the email. <strong>Delivered</strong>: the receiving server accepted it.
            <strong>Replied</strong>: an answer came to {{ $from->count() === 1 ? $from->first()->email : 'the mailbox that sent the email' }} (automatic out-of-office answers do not count).
            Delivery and replies are checked every few minutes.
        </div>
    </div>
@endsection
