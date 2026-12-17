@props(['name', 'size' => null])

@php
    $initials = collect(preg_split('/\s+/', trim((string) $name)))
        ->filter()
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->take(2)
        ->implode('');
@endphp

<span {{ $attributes->class(['avatar', 'avatar-lg' => $size === 'lg']) }} aria-hidden="true">{{ $initials }}</span>
