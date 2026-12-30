{{-- Header and tabs of one of the teacher's users. Expects $user and $title. Only tabs the role allows are shown. --}}
@php
    $tabs = array_filter([
        ['my-users.show', 'Overview', 'bi-person', true],
        ['my-users.emails', 'Emails', 'bi-envelope', auth()->user()->may('team.messages')],
        ['my-users.contacts', 'Contacts', 'bi-person-lines-fill', auth()->user()->may('team.contacts')],
        ['my-users.templates', 'Templates', 'bi-file-earmark-richtext', auth()->user()->may('team.templates')],
        ['my-users.campaigns', 'Campaigns', 'bi-send', auth()->user()->may('team.campaigns')],
        ['my-users.activity', 'Activity', 'bi-clock-history', auth()->user()->may('team.activity')],
        ['my-users.screen-time', 'Screen time', 'bi-display', auth()->user()->may('team.screen-time')],
    ], fn (array $tab) => $tab[3]);
@endphp

<div class="page-header">
    <div class="d-flex align-items-center gap-3">
        <x-avatar :name="$user->name" size="lg" />
        <div>
            <h1 class="d-flex flex-wrap align-items-center gap-2">{{ $title }} <x-status-badge :status="$user->status()" /></h1>
            <p>{{ $title === $user->name ? '' : $user->name.' · ' }}{{ '@'.$user->username }} · read-only</p>
        </div>
    </div>
    <a href="{{ route('my-users.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> My Users</a>
</div>

@if (count($tabs) > 1)
    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="{{ $user->name }}">
        @foreach ($tabs as [$name, $label, $icon])
            @php($here = request()->routeIs($name, $name.'.*'))
            <a href="{{ route($name, $user) }}" @class(['btn btn-sm', 'btn-primary' => $here, 'btn-outline-secondary' => ! $here]) @if ($here) aria-current="page" @endif>
                <i class="bi {{ $icon }} me-1"></i> {{ $label }}
            </a>
        @endforeach
    </nav>
@endif
