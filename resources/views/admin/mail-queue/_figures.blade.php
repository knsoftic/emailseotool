@use('App\Support\Format')
@use('Illuminate\Support\Carbon')

@php
    $time = fn (?int $at) => $at ? Format::local(Carbon::createFromTimestamp($at)) : null;
    $clock = fn (?int $at) => ($t = $time($at)) === null ? '—' : ($t->isSameDay(Format::local(now())) ? $t->format('H:i') : $t->format('d M H:i'));
@endphp

@if ($status !== null)
    @php
        $line = $status['line'];
        $sent = $status['sent'];
        $total = $status['queue']['total'];
        $change = $status['queue']['change_hour'];

        [$portLabel, $portColor, $portIcon] = match ($line['port']) {
            'open' => ['Open', 'success', 'bi-check-circle'],
            'closed' => ['Closed', 'danger', 'bi-x-octagon'],
            default => ['Not known yet', 'secondary', 'bi-question-circle'],
        };
        $portText = match (true) {
            $line['paused_by'] === 'agent' => 'No answer since '.$clock($line['paused_since']).'. Sending is paused and port 25 is tested again at '.$clock($line['next_test']).'.',
            $line['paused_by'] === 'hand' => 'Sending is paused on the server.',
            $line['port'] === 'closed' && $line['next_test'] !== null => 'No answer at '.$clock($line['checked_at']).'. Tested again at '.$clock($line['next_test']).'.',
            $line['port'] === 'open' && $line['last_sent'] !== null => 'Last email accepted at '.$clock($line['last_sent']['at']).' by '.$line['last_sent']['host'].'.',
            $line['checked_at'] !== null => 'Checked at '.$clock($line['checked_at']).'.',
            default => 'Checked with the first email that goes out.',
        };
        $totalText = match (true) {
            $total === 0 => 'Everything has gone out.',
            $change === null => 'Oldest waiting since '.$clock($status['queue']['messages'][0]['at'] ?? null),
            $change > 0 => number_format($change).' more than an hour ago',
            $change < 0 => number_format(-$change).' fewer than an hour ago',
            default => 'The same as an hour ago',
        };
        $speed = $status['speed']['per_minute'];
    @endphp

    @if ($stale)
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-exclamation-triangle"></i>
            <div>These figures are from {{ $time($status['at'])->format('d M H:i') }}. The server no longer updates them: run <code>deploy/mail-queue-install.sh</code> again as root.</div>
        </div>
    @endif

    @includeWhen($server !== null, 'admin.mail-queue._server')

    <div class="row g-3 mb-3">
        @foreach ([
            ['Waiting to go out', number_format($total), $totalText, 'bi-hourglass-split', $total > 0 ? 'warning' : 'success'],
            ['Port 25 (outgoing)', $portLabel, $portText, $portIcon, $portColor],
            ['Speed', $speed === null ? 'No limit' : $speed.'/min',
                $speedPending ? 'The new speed starts within a minute.' : ($minutesLeft !== null
                    ? ($triedBefore > 0 ? 'New emails are out in about ' : 'Empty in about ').Format::duration($minutesLeft * 60).', if no more come.'
                    : number_format($sent['ten_minutes']).' went out in the last 10 minutes'), 'bi-speedometer2', 'info'],
            ['Sent in the last hour', number_format($sent['hour']), 'Today: '.number_format($sent['today']), 'bi-send', 'primary'],
        ] as [$label, $value, $sub, $icon, $color])
            <div class="col-sm-6 col-xl-3">
                <div class="card stat-card h-100">
                    <div class="stat-icon bg-{{ $color }}-subtle text-{{ $color }}-emphasis"><i class="bi {{ $icon }}"></i></div>
                    <div class="min-w-0">
                        <div class="stat-label">{{ $label }}</div>
                        <div class="stat-value">{{ $value }}</div>
                        <div class="small text-body-secondary text-break">{{ $sub }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @include('admin.mail-queue._progress')
@endif
