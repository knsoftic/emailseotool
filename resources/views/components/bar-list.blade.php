{{--
    Horizontal bar list: label | bar | value at the tip.
    items: list of ['label' => string, 'value' => int, 'status' => good|warning|serious|critical (optional), 'icon' => bi-* (optional), 'href' => url (optional)]
--}}
@props(['items', 'unit' => ''])

@php
    $max = max(1, collect($items)->max('value'));
    $sum = max(1, collect($items)->sum('value'));
@endphp

<ul {{ $attributes->class(['viz bar-list list-unstyled mb-0']) }}>
    @foreach ($items as $item)
        @php($pct = round($item['value'] / $max * 100, 2))
        <li class="bar-row" tabindex="0" aria-label="{{ $item['label'] }}: {{ number_format($item['value']) }}{{ $unit ? ' '.$unit : '' }}"
            data-tip-title="{{ $item['label'] }}"
            data-tip="{{ number_format($item['value']) }}{{ $unit ? ' '.$unit : '' }} · {{ round($item['value'] / $sum * 100) }}% of total">
            <span class="bar-label text-truncate">
                @isset($item['icon'])
                    <i class="bi {{ $item['icon'] }} status-{{ $item['status'] ?? 'good' }}" aria-hidden="true"></i>
                @endisset
                @isset($item['href'])
                    <a href="{{ $item['href'] }}" class="text-body text-decoration-none">{{ $item['label'] }}</a>
                @else
                    {{ $item['label'] }}
                @endisset
            </span>
            <span class="bar-track" aria-hidden="true">
                @if ($item['value'] > 0)
                    <span class="bar-fill {{ isset($item['status']) ? 'fill-'.$item['status'] : 'fill-s1' }}" style="width: {{ $pct }}%"></span>
                @endif
            </span>
            <span class="bar-value">{{ number_format($item['value']) }}</span>
        </li>
    @endforeach
</ul>
