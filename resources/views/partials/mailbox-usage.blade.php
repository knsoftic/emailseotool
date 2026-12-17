{{-- Expects: $account --}}
@php($percent = $account->usedPercent())
<div class="small d-flex justify-content-between gap-2">
    <span>{{ \App\Support\Format::bytes($account->used_bytes) }}</span>
    <span class="text-body-secondary">of {{ \App\Support\Format::megabytes($account->quota_mb) }}</span>
</div>
<div class="progress mt-1" style="height: 6px" role="progressbar" aria-label="Storage used" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
    <div @class(['progress-bar', 'bg-danger' => $percent >= 90, 'bg-warning' => $percent >= 75 && $percent < 90]) style="width: {{ $percent }}%"></div>
</div>
