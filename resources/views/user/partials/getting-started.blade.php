{{-- Dashboard: the steps to the first campaign, ticked from what the user did (App\Services\GettingStarted). --}}
@php
    $total = count($steps);
    $percent = (int) round($done / max(1, $total) * 100);
    $next = collect($steps)->first(fn ($s) => ! $s['done'] && $s['url'] !== null);
@endphp
<div class="card guide-card mb-3">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <span class="fw-semibold"><i class="bi bi-signpost-split me-1"></i> Getting started</span>
        <span class="small text-body-secondary">{{ $done }} of {{ $total }} done</span>
        <form method="POST" action="{{ route('profile.guide') }}" class="ms-auto">
            @csrf
            @method('PATCH')
            <input type="hidden" name="hidden" value="1">
            <button type="submit" class="btn btn-sm btn-link text-body-secondary p-0">Hide this list</button>
        </form>
    </div>
    <div class="progress rounded-0" style="height: 4px" role="progressbar" aria-label="Getting started" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
        <div class="progress-bar" style="width: {{ $percent }}%"></div>
    </div>
    <ol class="guide-steps list-unstyled mb-0">
        @foreach ($steps as $i => $step)
            <li @class(['guide-step', 'done' => $step['done'], 'next' => $next !== null && $next['key'] === $step['key']])>
                <span class="guide-mark" aria-hidden="true">
                    @if ($step['done'])
                        <i class="bi bi-check-lg"></i>
                    @else
                        {{ $i + 1 }}
                    @endif
                </span>
                <div class="min-w-0 me-auto">
                    <div class="guide-title">
                        {{ $step['title'] }}
                        <span class="visually-hidden">{{ $step['done'] ? '(done)' : '(to do)' }}</span>
                    </div>
                    <div class="small text-body-secondary">{{ $step['text'] }}</div>
                </div>
                @if (! $step['done'] && $step['url'] !== null)
                    <a href="{{ $step['url'] }}" @class(['btn btn-sm text-nowrap', 'btn-primary' => $next !== null && $next['key'] === $step['key'], 'btn-outline-secondary' => $next === null || $next['key'] !== $step['key']])>
                        {{ $step['action'] }} <i class="bi bi-arrow-right"></i>
                    </a>
                @endif
            </li>
        @endforeach
    </ol>
</div>
