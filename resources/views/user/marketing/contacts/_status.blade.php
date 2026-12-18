@php
    [$class, $icon] = match ($status) {
        'hot' => ['bg-danger-subtle text-danger-emphasis border-danger-subtle', 'bi-fire'],
        'warm' => ['bg-warning-subtle text-warning-emphasis border-warning-subtle', 'bi-thermometer-half'],
        default => ['bg-info-subtle text-info-emphasis border-info-subtle', 'bi-snow'],
    };
@endphp
<span class="badge rounded-pill border {{ $class }}"><i class="bi {{ $icon }} me-1"></i>{{ ucfirst($status) }}</span>
