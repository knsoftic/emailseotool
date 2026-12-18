@php
    $badges = [
        'pending' => ['secondary', 'bi-hourglass-split', 'Pending'],
        'sent' => ['info', 'bi-send', 'Sent'],
        'delivered' => ['primary', 'bi-check2-all', 'Delivered'],
        'replied' => ['success', 'bi-reply-fill', 'Replied'],
        'failed' => ['danger', 'bi-x-octagon', 'Not delivered'],
        'unsubscribed' => ['warning', 'bi-slash-circle', 'Unsubscribed'],
        'cancelled' => ['secondary', 'bi-dash-circle', 'Not sent'],
        // campaign statuses
        'scheduled' => ['info', 'bi-calendar-event', 'Scheduled'],
        'sending' => ['primary', 'bi-send', 'Sending'],
        'paused' => ['warning', 'bi-pause-circle', 'Paused'],
        'completed' => ['success', 'bi-check-circle', 'Finished'],
    ];
    [$color, $icon, $label] = $badges[$status] ?? ['secondary', 'bi-circle', ucfirst($status)];
    if (($kind ?? 'recipient') === 'campaign' && $status === 'cancelled') {
        $label = 'Stopped';
    }
@endphp
<span class="badge rounded-pill text-bg-{{ $color }} bg-opacity-75 fw-semibold"><i class="bi {{ $icon }} me-1"></i>{{ $label }}</span>
