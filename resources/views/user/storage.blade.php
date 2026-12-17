@extends('layouts.user')

@section('title', 'Storage')

@use('App\Support\Format')

@section('content')
    <div class="page-header">
        <div>
            <h1>Storage</h1>
            <p>Your storage limit is shared by all your mailboxes. Your administrator sets the limits.</p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card stat-card h-100">
                <div class="stat-icon bg-primary-subtle text-primary-emphasis"><i class="bi bi-hdd-stack"></i></div>
                <div>
                    <div class="stat-label">Storage limit</div>
                    <div class="stat-value">{{ Format::megabytes($user->storage_limit_mb) }}</div>
                    <div class="small text-body-secondary">{{ Format::megabytes($freeMb) }} not given to a mailbox</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card h-100">
                <div class="stat-icon bg-info-subtle text-info-emphasis"><i class="bi bi-envelope-at"></i></div>
                <div>
                    <div class="stat-label">Given to mailboxes</div>
                    <div class="stat-value">{{ Format::megabytes($allocatedMb) }}</div>
                    <div class="small text-body-secondary">{{ $accounts->count() }} {{ \Illuminate\Support\Str::plural('mailbox', $accounts->count()) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card h-100">
                <div class="stat-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-hdd"></i></div>
                <div>
                    <div class="stat-label">Used by your mail</div>
                    <div class="stat-value">{{ Format::bytes($usedBytes) }}</div>
                    <div class="small text-body-secondary">{{ $usedPercent }}% of your mailbox quotas</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header">Storage per mailbox</div>
                @if ($accounts->isEmpty())
                    <div class="empty-state">
                        <i class="bi bi-hdd"></i>
                        You have no mailbox yet, so no storage is in use.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Mailbox</th><th>Used of quota</th><th class="text-end">Quota</th></tr></thead>
                            <tbody>
                                @foreach ($accounts as $account)
                                    <tr>
                                        <td><a href="{{ route('email-accounts.show', $account->id) }}" class="fw-semibold text-body text-decoration-none">{{ $account->email }}</a></td>
                                        <td style="min-width: 180px">@include('partials.mailbox-usage', ['account' => $account])</td>
                                        <td class="text-end text-nowrap">{{ Format::megabytes($account->quota_mb) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header">Limits</div>
                <div class="card-body">
                    <div class="mb-4">
                        @include('user.partials.meter', [
                            'label' => 'Storage given to mailboxes',
                            'value' => Format::megabytes($allocatedMb).' / '.Format::megabytes($user->storage_limit_mb),
                            'percent' => $allocatedPercent,
                        ])
                    </div>
                    <div class="mb-4">
                        @include('user.partials.meter', [
                            'label' => 'Emails sent today',
                            'value' => number_format($sentToday).' / '.number_format($user->daily_send_limit),
                            'percent' => $sendPercent,
                            'note' => 'The count starts again at midnight.',
                        ])
                    </div>
                    <p class="small text-body-secondary mb-0">
                        <i class="bi bi-info-circle"></i>
                        A full mailbox cannot receive new mail. To get more storage or a higher sending limit, contact your administrator.
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
