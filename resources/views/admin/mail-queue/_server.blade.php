{{--
    Is the server open or closed, and the two buttons. While a request runs, public/js/mail-queue.js asks for
    news every two seconds; a button that needs a break counts down and comes back by itself.
--}}
@php
    $busy = $server['pending'] !== null;
    $nowAt = now()->timestamp;
    $buttons = [
        ['check', 'Check now', 'btn-primary', 'bi-arrow-repeat', $server['check_from'], null],
        ['restart', 'Restart mail server', 'btn-outline-danger', 'bi-bootstrap-reboot', $server['restart_from'],
            'Restart the mail server? Sending and receiving stop for some seconds. Waiting emails are kept.'],
    ];
@endphp

<div class="card mb-3" id="mail-server" data-queue-server data-now="{{ $nowAt }}" @if ($busy) data-queue-pending @endif>
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <div class="queue-server">
            <div class="d-flex flex-wrap gap-2">
                @foreach ([
                    ['Mail server', $server['running'] ? 'Running' : 'Stopped', $server['running'] ? 'success' : 'danger'],
                    ['Port 25', $portLabel, $portColor],
                ] as [$what, $word, $color])
                    <span class="badge rounded-pill bg-{{ $color }}-subtle text-{{ $color }}-emphasis border border-{{ $color }}-subtle">{{ $what }}: {{ $word }}</span>
                @endforeach
            </div>
            <div class="small mt-2" role="status">
                @if ($busy)
                    <span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                    {{ $server['pending'] === 'restart' ? 'Restarting the mail server…' : 'Testing port 25…' }}
                @elseif ($server['answer'] !== null)
                    <i @class(['bi me-1', 'bi-check-circle-fill text-success' => $server['answer']['ok'], 'bi-exclamation-circle-fill text-danger' => ! $server['answer']['ok']]) aria-hidden="true"></i>{{ $time($server['answer']['at'])->format('H:i:s') }}: {{ $server['answer']['text'] }}
                @elseif (! $server['running'])
                    No email goes out or comes in. Restart the mail server.
                @else
                    <span class="text-body-secondary">Last test of port 25: {{ $clock($line['checked_at']) }}.</span>
                @endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 ms-md-auto">
            @foreach ($buttons as [$action, $label, $style, $icon, $from, $question])
                <form method="POST" action="{{ route('admin.mail-queue.'.$action) }}" @if ($question) data-confirm="{{ $question }}" @endif>
                    @csrf
                    <button type="submit" class="btn {{ $style }}" id="queue-{{ $action }}" @disabled($busy || $from > $nowAt) @if (! $busy && $from > $nowAt) data-queue-from="{{ $from }}" @endif>
                        <i class="bi {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}
                        <span class="tabular" data-queue-wait>{{ ! $busy && $from > $nowAt ? '('.($from - $nowAt < 60 ? $from - $nowAt.' s' : intdiv($from - $nowAt, 60).' min '.str_pad((string) (($from - $nowAt) % 60), 2, '0', STR_PAD_LEFT).' s').')' : '' }}</span>
                    </button>
                </form>
            @endforeach
        </div>
    </div>
</div>
