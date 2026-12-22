@extends('layouts.admin')

@section('title', 'Screen time · '.$student->name)

@use('App\Support\Format')

@php
    $percent = fn (int $part, int $whole) => $whole > 0 ? round($part * 100 / $whole) : 0;
@endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>Screen time: {{ $student->name }}</h1>
            <p>
                Time the user panel was on {{ $student->name }}'s screen (tab in front, window focused), and how much of it with mouse or keyboard.
                Idle = on screen, but no mouse or keyboard for {{ $idleAfter }} seconds. Times are {{ Format::displayTimezone() }}.
            </p>
        </div>
        <a href="{{ route('admin.activity.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Student Activity</a>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div class="btn-group" role="group" aria-label="Period">
            @foreach ($ranges as $value => $label)
                <a href="{{ route('admin.activity.screen-time', ['user' => $student, 'days' => $value]) }}"
                   @class(['btn btn-sm', 'btn-primary' => $days === $value, 'btn-outline-secondary' => $days !== $value])
                   @if ($days === $value) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <span class="small text-body-secondary">
            Last seen in the panel:
            @if ($lastSeen)
                @php($seen = \Illuminate\Support\Carbon::parse($lastSeen))
                <span title="{{ Format::local($seen)->format('d M Y, H:i') }}">{{ $seen->diffForHumans() }}</span>
            @else
                never
            @endif
        </span>
    </div>

    <div class="row g-3 mb-3">
        @foreach ([
            ['On screen', Format::duration($totals['screen']), 'The panel in front of the student', 'bi-display', 'primary'],
            ['Active', Format::duration($totals['active']), $percent($totals['active'], $totals['screen']).'% of screen time: mouse or keyboard', 'bi-mouse', 'success'],
            ['Idle', Format::duration($totals['idle']), 'On screen, nobody moving', 'bi-cup-hot', 'warning'],
            ['Pages opened', number_format($totals['pages']), 'In the user panel', 'bi-window-stack', 'info'],
        ] as [$label, $value, $sub, $icon, $color])
            <div class="col-sm-6 col-xl-3">
                <div class="card stat-card h-100">
                    <div class="stat-icon bg-{{ $color }}-subtle text-{{ $color }}-emphasis"><i class="bi {{ $icon }}"></i></div>
                    <div class="min-w-0">
                        <div class="stat-label">{{ $label }}</div>
                        <div class="stat-value">{{ $value }}</div>
                        <div class="small text-body-secondary text-truncate" title="{{ $sub }}">{{ $sub }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-xxl-6">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-calendar3 me-1"></i> By day</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Day</th>
                                <th class="text-end">On screen</th>
                                <th class="text-end">Active</th>
                                <th class="text-end">Idle</th>
                                <th class="text-end">Pages</th>
                                <th>First – last</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($byDay as $day)
                                <tr @class(['text-body-secondary' => $day['pages'] === 0])>
                                    <td class="text-nowrap">{{ $day['date']->format('D, d M') }}</td>
                                    <td class="text-end fw-semibold">{{ Format::duration($day['screen']) }}</td>
                                    <td class="text-end">{{ Format::duration($day['active']) }}</td>
                                    <td class="text-end">{{ Format::duration(max(0, $day['screen'] - $day['active'])) }}</td>
                                    <td class="text-end">{{ number_format($day['pages']) }}</td>
                                    <td class="text-nowrap small">
                                        {{ $day['first'] ? Format::local($day['first'])->format('H:i').' – '.Format::local($day['last'])->format('H:i') : '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xxl-6">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-window me-1"></i> By page</div>
                @if ($byPage->isEmpty())
                    <div class="empty-state"><i class="bi bi-display"></i>No time in the panel in this period.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Page</th>
                                    <th class="text-end">Opened</th>
                                    <th class="text-end">On screen</th>
                                    <th class="text-end">Active</th>
                                    <th class="text-end">Idle</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($byPage as $page)
                                    <tr>
                                        <td>{{ $page['label'] }}</td>
                                        <td class="text-end">{{ number_format($page['views']) }}</td>
                                        <td class="text-end fw-semibold">{{ Format::duration($page['screen']) }}</td>
                                        <td class="text-end">{{ Format::duration($page['active']) }}</td>
                                        <td class="text-end">{{ Format::duration(max(0, $page['screen'] - $page['active'])) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-12">
            <div class="card">
                <div class="card-header"><i class="bi bi-clock-history me-1"></i> Latest pages</div>
                @if ($latest->isEmpty())
                    <div class="empty-state"><i class="bi bi-clock-history"></i>Nothing recorded in this period. Time is recorded while {{ $student->name }} has the panel open; "Login as user" visits by admins are not counted.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Opened</th>
                                    <th>Page</th>
                                    <th class="text-end">On screen</th>
                                    <th class="text-end">Active</th>
                                    <th class="text-end">Idle</th>
                                    <th class="text-end" title="From opening the page to the last report, including time in the background">Open for</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($latest as $view)
                                    <tr>
                                        <td class="text-nowrap small">{{ Format::local($view->started_at)->format('d M, H:i') }}</td>
                                        <td>{{ $view->label() }}</td>
                                        <td class="text-end fw-semibold">{{ Format::duration($view->visible_seconds) }}</td>
                                        <td class="text-end">{{ Format::duration($view->active_seconds) }}</td>
                                        <td class="text-end">{{ Format::duration($view->idleSeconds()) }}</td>
                                        <td class="text-end text-body-secondary">{{ Format::duration($view->openSeconds()) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
