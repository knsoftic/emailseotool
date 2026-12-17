{{-- Use :status="$user->status()" (active / suspended / expired) or :active="bool" --}}
@props(['status' => null, 'active' => null])

@php($status ??= $active ? 'active' : 'suspended')

@switch($status)
    @case('active')
        <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">
            <i class="bi bi-circle-fill me-1 small-dot"></i>Active
        </span>
        @break
    @case('expired')
        <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">
            <i class="bi bi-clock-history me-1"></i>Expired
        </span>
        @break
    @default
        <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">
            <i class="bi bi-circle-fill me-1 small-dot"></i>Suspended
        </span>
@endswitch
