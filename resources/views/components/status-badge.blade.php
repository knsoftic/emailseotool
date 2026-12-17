@props(['active'])

@if ($active)
    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">
        <i class="bi bi-circle-fill me-1 small-dot"></i>Active
    </span>
@else
    <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">
        <i class="bi bi-circle-fill me-1 small-dot"></i>Suspended
    </span>
@endif
