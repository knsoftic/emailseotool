{{-- The login before the current one (saved in the session at login). --}}
@php
    $previous = session('previous_login');
    $previousAt = ! empty($previous['at']) ? auth()->user()->localTime(\Illuminate\Support\Carbon::parse($previous['at'])) : null;
@endphp
@if ($previousAt)
    {{ $previousAt->format('d M Y, H:i') }}
    @if (! empty($previous['ip']))
        <div class="text-body-secondary">from {{ $previous['ip'] }}</div>
    @endif
@elseif (is_array($previous))
    This is your first login
@else
    —
@endif
