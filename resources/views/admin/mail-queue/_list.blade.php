@use('App\Support\Format')
@use('Illuminate\Support\Carbon')

@php
    $time = fn (?int $at) => $at ? Format::local(Carbon::createFromTimestamp($at)) : null;
    $clock = fn (?int $at) => ($t = $time($at)) === null ? '—' : ($t->isSameDay(Format::local(now())) ? $t->format('H:i') : $t->format('d M H:i'));
    $nextTry = fn (array $m) => ($m['tried'] ? 'Next try' : 'Goes out').' about '.$clock($m['next']->timestamp).'.';
@endphp

@if ($status !== null)
    @include('admin.mail-queue._hours')

    <div class="card">
        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <span>Waiting emails <span class="fw-normal text-body-secondary small">oldest first, as of {{ $clock($status['at']) }}</span></span>
            @if (count($byDomain['domains']) > 1)
                <form method="GET" action="{{ route('admin.mail-queue.index') }}" class="d-flex gap-2">
                    <select name="domain" class="form-select form-select-sm w-auto" aria-label="Domain" onchange="this.form.submit()">
                        <option value="">All domains ({{ number_format(array_sum($byDomain['domains'])) }})</option>
                        @foreach ($byDomain['domains'] as $name => $count)
                            <option value="{{ $name }}" @selected($domain === $name)>{{ $name }} ({{ number_format($count) }})</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">Filter</button></noscript>
                </form>
            @endif
        </div>

        @if ($messages->isEmpty())
            <div class="empty-state">
                <i class="bi bi-check2-circle"></i>
                No emails of this panel are waiting.
            </div>
        @else
            {{-- Phones: one block per email. --}}
            <ul class="list-group list-group-flush d-md-none">
                @foreach ($messages as $m)
                    <li class="list-group-item small">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <span class="fw-medium text-break">{{ ($subjects[$m['id']] ?? null) ?: '(no subject)' }}</span>
                            <span class="text-body-secondary text-nowrap">{{ Format::local($m['at'])->format('d M H:i') }}</span>
                        </div>
                        <div class="text-break mt-1">{{ $m['from'] }}</div>
                        <div class="text-break">to {{ implode(', ', $m['to']) }}@if ($m['recipients'] > count($m['to'])) and {{ $m['recipients'] - count($m['to']) }} more @endif</div>
                        <div class="text-body-secondary mt-1">{{ $m['reason'] }}@if ($m['next']) {{ $nextTry($m) }}@endif</div>
                    </li>
                @endforeach
            </ul>

            {{-- Tablets and computers: table. --}}
            <div class="table-responsive d-none d-md-block">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr><th>Waiting since</th><th style="min-width: 12rem">From</th><th style="min-width: 12rem">To</th><th>Subject</th><th>Why it waits</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($messages as $m)
                            <tr>
                                <td class="text-nowrap small">{{ Format::local($m['at'])->format('d M H:i') }}</td>
                                <td class="small text-break">{{ $m['from'] }}</td>
                                <td class="small text-break">{{ implode(', ', $m['to']) }}@if ($m['recipients'] > count($m['to'])) <span class="text-body-secondary">and {{ $m['recipients'] - count($m['to']) }} more</span>@endif</td>
                                <td class="small text-break">{{ ($subjects[$m['id']] ?? null) ?: '(no subject)' }}</td>
                                <td class="small text-body-secondary">{{ $m['reason'] }}@if ($m['next']) <span class="d-block text-nowrap">{{ $nextTry($m) }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($messages->hasPages())
                <div class="card-body border-top">{{ $messages->links() }}</div>
            @endif
        @endif

        @if ($byDomain['others'] > 0)
            <div class="card-footer small text-body-secondary">
                {{ number_format($byDomain['others']) }} more {{ \Illuminate\Support\Str::plural('email', $byDomain['others']) }} from other websites on this server wait in the same line.
            </div>
        @endif
    </div>
@endif
