{{-- Expects: $traffic = list of ['date' => Carbon, 'out' => int, 'in' => int] --}}
@php
    $peak = max(collect($traffic)->max('out'), collect($traffic)->max('in'));
    // Round the axis top up to 1, 2 or 5 × 10^n.
    $magnitude = $peak > 0 ? 10 ** floor(log10($peak)) : 1;
    $axisMax = $peak > 0 ? collect([1, 2, 5, 10])->map(fn ($s) => $s * $magnitude)->first(fn ($v) => $v >= $peak) : 1;
@endphp

<div class="viz traffic-chart">
    <div class="viz-legend small text-body-secondary mb-2">
        <span><span class="legend-swatch fill-s1"></span>Sent</span>
        <span><span class="legend-swatch fill-s2"></span>Received</span>
    </div>

    <div class="viz-plot" role="group" aria-label="Emails sent and received per day, last {{ count($traffic) }} days. Peak {{ number_format($peak) }} in one day.">
        <div class="viz-grid" aria-hidden="true">
            <span style="bottom: 100%"><em>{{ number_format($axisMax) }}</em></span>
            <span style="bottom: 50%"><em>{{ number_format($axisMax / 2, $axisMax % 2 ? 1 : 0) }}</em></span>
            <span class="baseline" style="bottom: 0"><em>0</em></span>
        </div>
        <div class="viz-cols">
            @foreach ($traffic as $day)
                <div class="viz-group" tabindex="0" aria-label="{{ $day['date']->format('D, d M Y') }}: {{ number_format($day['out']) }} sent, {{ number_format($day['in']) }} received"
                     data-tip-title="{{ $day['date']->format('D, d M Y') }}"
                     data-tip-rows="{{ json_encode([['Sent', number_format($day['out']), 's1'], ['Received', number_format($day['in']), 's2']]) }}">
                    @if ($day['out'] > 0)
                        <span class="viz-col fill-s1" style="height: {{ round($day['out'] / $axisMax * 100, 2) }}%"></span>
                    @else
                        <span class="viz-col viz-col-empty"></span>
                    @endif
                    @if ($day['in'] > 0)
                        <span class="viz-col fill-s2" style="height: {{ round($day['in'] / $axisMax * 100, 2) }}%"></span>
                    @else
                        <span class="viz-col viz-col-empty"></span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    <div class="viz-xaxis small text-body-secondary" aria-hidden="true">
        @foreach ($traffic as $i => $day)
            <span @class(['d-none d-md-block' => $i % 2 === 1, 'd-none d-sm-block' => $i % 2 === 0 && $i !== 0 && $i !== count($traffic) - 1])>{{ $day['date']->format('d M') }}</span>
        @endforeach
    </div>

    <details class="mt-3 small">
        <summary class="text-body-secondary">Show as table</summary>
        <div class="table-responsive mt-2">
            <table class="table table-sm mb-0">
                <thead><tr><th>Date</th><th class="text-end">Sent</th><th class="text-end">Received</th></tr></thead>
                <tbody>
                    @foreach (array_reverse($traffic) as $day)
                        <tr>
                            <td>{{ $day['date']->format('D, d M Y') }}</td>
                            <td class="text-end tabular">{{ number_format($day['out']) }}</td>
                            <td class="text-end tabular">{{ number_format($day['in']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</div>
