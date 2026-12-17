{{-- Expects: $label, $value (text), $percent (0-100); optional $note --}}
<div class="d-flex justify-content-between small">
    <span>{{ $label }}</span>
    <span class="fw-semibold">{{ $value }}</span>
</div>
<div class="progress mt-1" style="height: 8px" role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
    <div @class(['progress-bar', 'bg-danger' => $percent >= 90, 'bg-warning' => $percent >= 75 && $percent < 90]) style="width: {{ $percent }}%"></div>
</div>
@isset($note)
    <div class="small text-body-secondary mt-1">{{ $note }}</div>
@endisset
