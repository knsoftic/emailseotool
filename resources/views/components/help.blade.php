{{-- A small "?" next to a field: its text shows on hover, keyboard focus or tap (app.js). --}}
@props(['text'])
<button type="button" class="help-tip" data-bs-toggle="tooltip" data-bs-title="{{ $text }}" aria-label="Help: {{ $text }}">
    <i class="bi bi-question-circle" aria-hidden="true"></i>
</button>
