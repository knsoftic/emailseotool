@props(['ok', 'label'])

@if ($ok === true)
    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle" title="{{ $label }} OK"><i class="bi bi-check-lg me-1"></i>{{ $label }}</span>
@elseif ($ok === false)
    <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle" title="{{ $label }} failed"><i class="bi bi-x-lg me-1"></i>{{ $label }}</span>
@else
    <span class="badge rounded-pill bg-body-tertiary text-body-secondary border" title="{{ $label }} not checked yet"><i class="bi bi-dash-lg me-1"></i>{{ $label }}</span>
@endif
