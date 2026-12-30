@use('App\Support\Format')

{{--
    The line at work: when the next email goes or is tried again (times from Postfix, by
    deploy/mail-queue-agent.py), or while port 25 is closed, when it is tested again.
    The server renders the state; public/js/mail-queue.js moves the bar and the times every second.
--}}
@php
    $latest = $status['latest'] ?? [];
    $now = now()->timestamp;
    $sending = $nextTries !== [];
    $waiting = ! $stale && $line['port'] === 'closed' && $line['next_test'] !== null;

    $from = $sending ? min($latest[0]['at'] ?? $now, $now) : ($line['wait_from'] ?? $line['paused_since'] ?? $now);
    $until = $sending ? $nextTries[0]['at'] : ($line['next_test'] ?? $now);
    $again = $sending && $nextTries[0]['again'];
    $left = max(0, $until - $now);
    $percent = $until > $from ? min(100, max(0, round(($now - $from) / ($until - $from) * 100, 1))) : 100;
    $span = fn (int $s) => $s < 60 ? $s.' s' : ($s < 3600 ? intdiv($s, 60).' min '.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT).' s' : Format::duration($s));
    $doneToday = $sent['today'] + $total > 0 ? round($sent['today'] / ($sent['today'] + $total) * 100, 1) : 100;
@endphp

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-body queue-progress" @if ($sending || $waiting) data-queue-run="{{ $sending ? 'send' : 'test' }}" data-now="{{ $now }}" data-from="{{ $from }}" data-until="{{ $until }}" @endif>
                <div class="d-flex justify-content-between align-items-baseline gap-3 mb-2">
                    <span class="fw-semibold">
                        @if ($sending)
                            <span class="queue-dot" aria-hidden="true"></span>{{ $again ? 'Next try' : 'Sending: next email' }}
                        @elseif ($waiting)
                            Port 25 is closed: next test
                        @elseif ($total === 0)
                            Nothing to send
                        @else
                            Not sending now
                        @endif
                    </span>
                    @if ($sending || $waiting)
                        <span class="queue-left tabular" data-queue-left>{{ $left > 0 ? 'in '.$span($left) : ($sending ? 'trying now' : 'any moment now') }}</span>
                    @endif
                </div>

                @if ($sending || $waiting)
                    <div class="progress queue-bar" role="progressbar" aria-label="{{ $sending ? ($again ? 'Time to the next try' : 'Time to the next email') : 'Time to the next test of port 25' }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) $percent }}">
                        <div @class(['progress-bar', 'bg-warning' => $waiting]) data-queue-bar style="width: {{ $percent }}%"></div>
                    </div>
                @endif

                @if ($sending)
                    @if (count($nextTries) > 1)
                        <ol class="queue-steps" aria-label="The emails after it">
                            @foreach (array_slice($nextTries, 1, 4) as $try)
                                @php($n = $loop->iteration + 1)
                                <li><span class="text-body-secondary">{{ $n === 2 ? '2nd' : ($n === 3 ? '3rd' : $n.'th') }}</span>
                                    <span class="tabular" data-queue-step="{{ $try['at'] }}">in {{ $span(max(0, $try['at'] - $now)) }}</span></li>
                            @endforeach
                        </ol>
                    @endif
                    <div @class(['small text-body-secondary', 'mt-2' => count($nextTries) === 1])>
                        @if ($triedBefore < $total)
                            About one email every {{ $span($pace) }}, measured on the last ones.
                        @endif
                        @if ($triedBefore > 0)
                            {{ $triedBefore === $total ? ($total === 1 ? 'The receiving server has not taken this email yet.' : 'The receiving servers have not taken these emails yet.') : number_format($triedBefore).' waiting '.($triedBefore === 1 ? 'email was' : 'emails were').' not taken at the first try.' }}
                            The server keeps trying by itself and gives up after 5 days.
                        @endif
                    </div>
                @elseif ($waiting)
                    <div class="small text-body-secondary mt-2">The emails are safe in the line. As soon as the test gets an answer, they go out again by themselves.</div>
                @elseif (! $sending && $total > 0)
                    <div class="small text-body-secondary">{{ $stale ? 'The server has not reported for some minutes.' : 'Sending is paused on the server. The emails are safe in the line.' }}</div>
                @endif

                <div class="queue-day">
                    <div class="d-flex justify-content-between gap-3 small mb-1">
                        <span>Today: {{ number_format($sent['today']) }} sent, {{ number_format($total) }} waiting</span>
                        <span class="tabular">{{ $doneToday }}%</span>
                    </div>
                    <div class="progress queue-bar-thin" role="progressbar" aria-label="Part of today's emails that is sent" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) $doneToday }}">
                        <div class="progress-bar bg-success" style="width: {{ $doneToday }}%"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header">Last tries</div>
            @if ($latest === [])
                <div class="card-body small text-body-secondary">No email was tried yet.</div>
            @else
                <ul class="list-group list-group-flush queue-latest">
                    @foreach (array_slice($latest, 0, 5) as $try)
                        @php([$icon, $color, $word] = match ($try['kind']) {
                            'sent' => ['bi-check-circle-fill', 'text-success', 'Sent'],
                            'closed' => ['bi-x-circle-fill', 'text-danger', 'No answer'],
                            default => ['bi-dash-circle', 'text-body-secondary', 'Not taken'],
                        })
                        <li class="list-group-item bg-transparent small d-flex align-items-center gap-2">
                            <i class="bi {{ $icon }} {{ $color }}" aria-hidden="true"></i>
                            <span class="flex-shrink-0">{{ $word }}</span>
                            <span class="text-body-secondary text-truncate min-w-0" title="{{ $try['host'] }}">{{ $try['host'] === 'none' ? '' : $try['host'] }}</span>
                            <span class="ms-auto tabular text-body-secondary flex-shrink-0">{{ $time($try['at'])->format('H:i:s') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
