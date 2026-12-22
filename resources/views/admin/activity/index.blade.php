@extends('layouts.admin')

@section('title', 'Student Activity')

@section('content')
    <div class="page-header">
        <div>
            <h1>Student Activity</h1>
            <p>Who is working on their outreach and who is not: time in the panel, contacts, templates, emails and every recorded action.</p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach ([
            ['Students', number_format($totals['students']), 'All users', 'bi-people', 'primary'],
            ['Active', number_format($totals['active']), 'Did something in the last '.$activeDays.' days', 'bi-lightning-charge', 'success'],
            ['No activity yet', number_format($totals['never']), 'Never added or changed anything', 'bi-moon', 'warning'],
            ['Contacts / templates', number_format($totals['contacts']).' / '.number_format($totals['templates']), 'Saved by all students', 'bi-person-lines-fill', 'info'],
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

    <div class="card mb-3">
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('admin.activity.index') }}" class="row g-2 align-items-center">
                <div class="col-md-6 col-lg-5">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Search a student by name, username or email" maxlength="100">
                    </div>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-secondary">Search</button>
                    @if ($search !== '')
                        <a href="{{ route('admin.activity.index') }}" class="btn btn-link text-body-secondary">Clear</a>
                    @endif
                </div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th class="text-end">Contacts</th>
                        <th class="text-end">Hot</th>
                        <th class="text-end">Templates</th>
                        <th class="text-end" title="Emails sent in the last {{ $activeDays }} days">Sent ({{ $activeDays }}d)</th>
                        <th class="text-end" title="Actions in the last {{ $activeDays }} days">Actions ({{ $activeDays }}d)</th>
                        <th class="text-end" title="Time the panel was on the student's screen in the last {{ $activeDays }} days, and how much of it with mouse or keyboard">Screen / active ({{ $activeDays }}d)</th>
                        <th>Last activity</th>
                        <th class="text-end">Open</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($students as $student)
                        @php($last = $student->last_activity_at ? \Illuminate\Support\Carbon::parse($student->last_activity_at) : null)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <x-avatar :name="$student->name" />
                                    <div class="lh-sm min-w-0">
                                        <a href="{{ route('admin.users.show', $student) }}" class="fw-semibold text-body text-decoration-none">{{ $student->name }}</a>
                                        <div class="small text-body-secondary text-truncate">{{ '@'.$student->username }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-end fw-semibold">{{ number_format($student->contacts_count) }}</td>
                            <td class="text-end">{{ number_format($student->hot_contacts_count) }}</td>
                            <td class="text-end">{{ number_format($student->email_templates_count) }}</td>
                            <td class="text-end">{{ number_format($sentRecently[$student->id] ?? 0) }}</td>
                            <td class="text-end">{{ number_format($student->recent_activity_count) }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.activity.screen-time', $student) }}" class="text-body text-decoration-none" title="Open {{ $student->name }}'s screen time">
                                    <span class="fw-semibold">{{ \App\Support\Format::duration((int) $student->screen_seconds) }}</span>
                                    <span class="text-body-secondary">/ {{ \App\Support\Format::duration((int) $student->active_seconds) }}</span>
                                </a>
                            </td>
                            <td class="text-nowrap">
                                @if ($last === null)
                                    <span class="badge text-bg-warning">No activity yet</span>
                                @elseif ($last->lt(now()->subDays($activeDays)))
                                    <span class="text-warning-emphasis" title="{{ \App\Support\Format::local($last)->format('d M Y, H:i') }}"><i class="bi bi-moon me-1"></i>{{ $last->diffForHumans() }}</span>
                                @else
                                    <span class="text-success-emphasis" title="{{ \App\Support\Format::local($last)->format('d M Y, H:i') }}"><i class="bi bi-lightning-charge me-1"></i>{{ $last->diffForHumans() }}</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.users.contacts', $student) }}" class="btn btn-sm btn-outline-secondary" title="Contacts">
                                    <i class="bi bi-person-lines-fill"></i><span class="visually-hidden">{{ $student->name }}'s contacts</span>
                                </a>
                                <a href="{{ route('admin.users.templates', $student) }}" class="btn btn-sm btn-outline-secondary" title="Templates">
                                    <i class="bi bi-file-earmark-richtext"></i><span class="visually-hidden">{{ $student->name }}'s templates</span>
                                </a>
                                <a href="{{ route('admin.activity.screen-time', $student) }}" class="btn btn-sm btn-outline-secondary" title="Screen time">
                                    <i class="bi bi-display"></i><span class="visually-hidden">{{ $student->name }}'s screen time</span>
                                </a>
                                <a href="{{ route('admin.activity.index', ['user' => $student->id]) }}#activity" class="btn btn-sm btn-outline-secondary" title="Activity">
                                    <i class="bi bi-clock-history"></i><span class="visually-hidden">{{ $student->name }}'s activity</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><div class="empty-state"><i class="bi bi-people"></i>No students found.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($students->hasPages())
            <div class="card-body border-top">{{ $students->links() }}</div>
        @endif
    </div>

    <div class="card" id="activity">
        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <span>
                <i class="bi bi-clock-history me-1"></i> Recent activity
                @if ($feedUser)
                    of <strong>{{ $feedUser->name }}</strong>
                @endif
            </span>
            <div class="d-flex flex-wrap gap-1">
                @foreach (['' => 'All'] + \App\Models\ActivityLog::GROUPS as $key => $label)
                    <a href="{{ route('admin.activity.index', array_filter(['user' => $feedUser?->id, 'type' => $key ?: null, 'search' => $search ?: null])) }}#activity"
                       @class(['btn btn-sm', 'btn-primary' => ($type ?? '') === $key, 'btn-outline-secondary' => ($type ?? '') !== $key])>{{ $label }}</a>
                @endforeach
                @if ($feedUser)
                    <a href="{{ route('admin.activity.index', array_filter(['type' => $type, 'search' => $search ?: null])) }}#activity" class="btn btn-sm btn-link text-body-secondary">All students</a>
                @endif
            </div>
        </div>
        @if ($feed->isEmpty())
            <div class="empty-state">
                <i class="bi bi-clock-history"></i>
                Nothing recorded yet. Logins and changes to contacts and templates appear here.
            </div>
        @else
            <ul class="list-group list-group-flush">
                @foreach ($feed as $log)
                    @include('admin.activity._feed', ['log' => $log, 'showUser' => $feedUser === null])
                @endforeach
            </ul>
            @if ($feed->hasPages())
                <div class="card-body border-top">{{ $feed->fragment('activity')->links() }}</div>
            @endif
        @endif
    </div>
@endsection
