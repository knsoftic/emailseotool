@extends('layouts.user')

@section('title', $q !== '' ? 'Search: '.$q : 'Search')

@php
    $sections = [
        'contacts' => ['Contacts', 'bi-person-lines-fill', route('marketing.contacts.index', ['search' => $q])],
        'campaigns' => ['Campaigns', 'bi-send', null],
        'templates' => ['Templates', 'bi-file-earmark-richtext', null],
        'mailboxes' => ['My mailboxes', 'bi-envelope-at', null],
    ];
@endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>Search</h1>
            <p>Find a contact, website, email address, campaign, template or mailbox.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('search') }}" class="mb-4" role="search">
        <div class="input-group input-group-lg" style="max-width: 640px">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="search" name="q" value="{{ $q }}" class="form-control" placeholder="e.g. techtoday.com, editor@, Spring outreach" aria-label="Search" maxlength="100" autofocus>
            <button type="submit" class="btn btn-primary">Search</button>
        </div>
    </form>

    @if ($q === '')
        <p class="text-body-secondary">Type at least 2 letters. Tip: press <kbd>/</kbd> on any page to jump to the search box.</p>
    @elseif ($groups === null)
        <div class="alert alert-info">Type at least 2 letters.</div>
    @elseif ($total === 0)
        <div class="card">
            <div class="empty-state">
                <i class="bi bi-search"></i>
                Nothing found for “{{ $q }}”. Check the spelling, or search a part of it (e.g. the domain without www).
            </div>
        </div>
    @else
        <p class="text-body-secondary">{{ number_format($total) }} {{ \Illuminate\Support\Str::plural('result', $total) }} for “{{ $q }}”.</p>
        <div class="row g-3">
            @foreach ($sections as $key => [$label, $icon, $moreUrl])
                @php
                    [$count, $items] = $groups[$key];
                @endphp
                @continue($count === 0)
                <div class="col-xl-6">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi {{ $icon }} me-1"></i> {{ $label }} <span class="badge rounded-pill text-bg-secondary bg-opacity-75 ms-1">{{ number_format($count) }}</span></span>
                            @if ($moreUrl && $count > $perGroup)
                                <a href="{{ $moreUrl }}" class="small fw-semibold text-decoration-none">See all {{ number_format($count) }} <i class="bi bi-arrow-right"></i></a>
                            @endif
                        </div>
                        <ul class="list-group list-group-flush">
                            @foreach ($items as $item)
                                <li class="list-group-item position-relative">
                                    @if ($key === 'contacts')
                                        <a href="{{ route('marketing.contacts.edit', ['contact' => $item->id, 'back' => request()->fullUrl()]) }}" class="fw-semibold text-decoration-none stretched-link text-break">{{ $item->site_name ?: $item->domain }}</a>
                                        <div class="small text-body-secondary text-break">
                                            {{ $item->site_name ? $item->domain.' · ' : '' }}{{ collect($item->emails)->first() ?? 'no email' }}{{ $item->niche ? ' · '.$item->niche : '' }} · {{ ucfirst($item->status) }}
                                        </div>
                                    @elseif ($key === 'campaigns')
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <a href="{{ route('marketing.campaigns.report', $item) }}" class="fw-semibold text-decoration-none stretched-link text-break me-auto">{{ $item->name }}</a>
                                            @include('user.marketing.campaigns._status', ['status' => $item->status, 'kind' => 'campaign'])
                                        </div>
                                        <div class="small text-body-secondary text-break">Subject: {{ $item->subject }} · {{ auth()->user()->localTime($item->created_at)->format('d M Y') }}</div>
                                    @elseif ($key === 'templates')
                                        <a href="{{ route('marketing.templates.edit', $item) }}" class="fw-semibold text-decoration-none stretched-link text-break">{{ $item->name }}</a>
                                        <div class="small text-body-secondary text-break">Subject: {{ $item->subject }}</div>
                                    @else
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="fw-semibold text-break me-auto">{{ $item->email }}</span>
                                            @if ($item->is_active)
                                                <a href="{{ route('mail.index', $item->id) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-envelope-open"></i> Open</a>
                                            @endif
                                            <a href="{{ route('email-accounts.show', $item->id) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-gear"></i> Settings</a>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
