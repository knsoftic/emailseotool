@extends('layouts.user')

@section('title', $member->name)

@use('App\Support\Format')

@php
    $me = auth()->user();
    $counts = array_filter([
        ['my-users.contacts', 'Contacts', $contacts],
        ['my-users.templates', 'Templates', $templates],
        ['my-users.campaigns', 'Campaigns', $campaigns],
    ], fn (array $row) => $row[2] !== null);
@endphp

@section('content')
    @include('user.my-users._header', ['user' => $member, 'title' => $member->name])

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-person-vcard me-1"></i> Details</div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-5 fw-normal text-body-secondary">Name</dt>
                        <dd class="col-7 text-break">{{ $member->name }}</dd>
                        @if ($me->may('team.email'))
                            <dt class="col-5 fw-normal text-body-secondary">Login email</dt>
                            <dd class="col-7 text-break">{{ $member->email }}</dd>
                            <dt class="col-5 fw-normal text-body-secondary">Phone</dt>
                            <dd class="col-7">{{ $member->phone ?: '—' }}</dd>
                        @endif
                        @if ($me->may('team.plan'))
                            <dt class="col-5 fw-normal text-body-secondary">Plan</dt>
                            <dd class="col-7">{{ $member->plan?->name ?? 'None' }}</dd>
                            <dt class="col-5 fw-normal text-body-secondary">Storage</dt>
                            <dd class="col-7">{{ Format::megabytes($member->storage_limit_mb) }}</dd>
                            <dt class="col-5 fw-normal text-body-secondary">Emails a day</dt>
                            <dd class="col-7">{{ number_format($member->daily_send_limit) }}</dd>
                            <dt class="col-5 fw-normal text-body-secondary">Account ends</dt>
                            <dd class="col-7">{{ $member->expires_at?->format('d M Y') ?? 'Never' }}</dd>
                        @endif
                        @if ($me->may('team.activity'))
                            <dt class="col-5 fw-normal text-body-secondary">Last login</dt>
                            <dd class="col-7">{{ $member->last_login_at ? $member->last_login_at->diffForHumans() : 'Never' }}</dd>
                        @endif
                        <dt class="col-5 fw-normal text-body-secondary">Since</dt>
                        <dd class="col-7 mb-0">{{ Format::local($member->created_at)->format('d M Y') }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        @if ($numbers !== null || $counts !== [])
            <div class="col-lg-7">
                <div class="card h-100">
                    <div class="card-header"><i class="bi bi-bar-chart me-1"></i> Numbers</div>
                    <ul class="list-group list-group-flush">
                        @if ($numbers !== null)
                            @foreach ([
                                ['Emails sent today', $me->may('team.plan') ? number_format($numbers['today']).' of '.number_format($member->daily_send_limit) : number_format($numbers['today'])],
                                ['Emails sent in all', number_format($numbers['sent'])],
                                ['Emails received', number_format($numbers['received'])],
                            ] as [$label, $value])
                                <li class="list-group-item d-flex justify-content-between small"><span>{{ $label }}</span><span class="fw-semibold">{{ $value }}</span></li>
                            @endforeach
                        @endif
                        @foreach ($counts as [$name, $label, $value])
                            <li class="list-group-item d-flex justify-content-between small"><a href="{{ route($name, $member) }}" class="text-decoration-none">{{ $label }}</a><span class="fw-semibold">{{ number_format($value) }}</span></li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        @if ($me->may('team.mailboxes'))
            <div @class(['col-lg-7' => $numbers === null && $counts === [], 'col-12' => $numbers !== null || $counts !== []])>
                <div class="card h-100">
                    <div class="card-header"><i class="bi bi-envelope-at me-1"></i> Mailboxes ({{ $member->emailAccounts->count() }})</div>
                    @if ($member->emailAccounts->isEmpty())
                        <div class="empty-state"><i class="bi bi-envelope-at"></i>No mailboxes yet.</div>
                    @else
                        <ul class="list-group list-group-flush">
                            @foreach ($member->emailAccounts as $account)
                                <li class="list-group-item d-flex flex-wrap justify-content-between gap-2 small">
                                    <span class="text-break">
                                        {{ $account->email }}
                                        @unless ($account->is_active)
                                            <span class="badge text-bg-secondary ms-1">Off</span>
                                        @endunless
                                    </span>
                                    <span class="text-body-secondary">
                                        {{ Format::bytes((int) $account->used_bytes) }} of {{ Format::megabytes($account->quota_mb) }}
                                        @if ($me->may('team.messages'))
                                            <a href="{{ route('my-users.emails', [$member, $account->id]) }}" class="ms-2 fw-semibold">Emails<span class="visually-hidden"> of {{ $account->email }}</span></a>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        @endif

        @if ($recentActivity !== null)
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-clock-history me-1"></i> Recent activity</span>
                        <a href="{{ route('my-users.activity', $member) }}" class="small fw-semibold text-decoration-none">All activity <i class="bi bi-arrow-right"></i></a>
                    </div>
                    @if ($recentActivity->isEmpty())
                        <div class="empty-state"><i class="bi bi-moon"></i>Nothing recorded yet.</div>
                    @else
                        <ul class="list-group list-group-flush">
                            @foreach ($recentActivity as $log)
                                @include('admin.activity._feed', ['log' => $log, 'showUser' => false])
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection
