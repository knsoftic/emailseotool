{{-- Emails sent per hour, last 24 hours. Expects $status and $time (admin.mail-queue._list). --}}
@php
    $hours = $status['hours'] ?? [];
    $peak = collect($hours)->max('sent') ?? 0;
    // Round the axis top up to 1, 2 or 5 × 10^n.
    $magnitude = $peak > 0 ? 10 ** floor(log10($peak)) : 1;
    $axisMax = $peak > 0 ? collect([1, 2, 5, 10])->map(fn ($s) => $s * $magnitude)->first(fn ($v) => $v >= $peak) : 1;
    $label = fn (array $h) => $time($h['at'])->format('H:i').' to '.$time($h['at'] + 3600)->format('H:i');
@endphp

@if ($hours !== [])
    <div class="card mb-3">
        <div class="card-header">Sent per hour <span class="fw-normal text-body-secondary small">last 24 hours, {{ number_format(collect($hours)->sum('sent')) }} in all</span></div>
        <div class="card-body viz">
            <div class="viz-plot queue-hours" role="group" aria-label="Emails sent per hour, last 24 hours. Peak {{ number_format($peak) }} in one hour.">
                <div class="viz-grid" aria-hidden="true">
                    <span style="bottom: 100%"><em>{{ number_format($axisMax) }}</em></span>
                    <span style="bottom: 50%"><em>{{ number_format($axisMax / 2, $axisMax % 2 ? 1 : 0) }}</em></span>
                    <span class="baseline" style="bottom: 0"><em>0</em></span>
                </div>
                <div class="viz-cols">
                    @foreach ($hours as $h)
                        <div class="viz-group" tabindex="0" aria-label="{{ $label($h) }}: {{ number_format($h['sent']) }} sent, {{ number_format($h['closed']) }} tries without an answer"
                             data-tip-title="{{ $label($h) }}"
                             data-tip-rows="{{ json_encode([['Sent', number_format($h['sent']), 's1'], ['No answer', number_format($h['closed']), 'critical']]) }}">
                            @if ($h['sent'] > 0)
                                <span class="viz-col fill-s1" style="height: {{ round($h['sent'] / $axisMax * 100, 2) }}%"></span>
                            @else
                                <span class="viz-col viz-col-empty"></span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="viz-xaxis small text-body-secondary" aria-hidden="true">
                @foreach ($hours as $i => $h)
                    <span>@if ($i % 6 === 5 || $i === 0)<span class="queue-hour">{{ $time($h['at'])->format('H:i') }}</span>@endif</span>
                @endforeach
            </div>

            <details class="mt-3 small" id="queue-hours-table">
                <summary class="text-body-secondary">Show as table</summary>
                <div class="table-responsive mt-2">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Hour</th><th class="text-end">Sent</th><th class="text-end">Tries without an answer</th></tr></thead>
                        <tbody>
                            @foreach (array_reverse($hours) as $h)
                                <tr>
                                    <td>{{ $time($h['at'])->format('d M') }}, {{ $label($h) }}</td>
                                    <td class="text-end tabular">{{ number_format($h['sent']) }}</td>
                                    <td class="text-end tabular">{{ number_format($h['closed']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>
@endif
