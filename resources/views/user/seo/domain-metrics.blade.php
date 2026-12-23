@extends('layouts.user')

@section('title', 'Domain authority checker')

@php
    // 0–100 score => colour of its pill.
    $tone = fn (?float $v, float $max = 100) => $v === null ? 'none' : (($v / $max) >= 0.6 ? 'high' : (($v / $max) >= 0.3 ? 'mid' : 'low'));
    $missing = ['moz' => 'Moz is not connected', 'ahrefs' => 'Ahrefs is not connected', 'opr' => 'Open PageRank is not connected'];
@endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>Domain authority checker
                @unless ($isPublic)
                    <span class="badge rounded-pill text-bg-warning align-middle fs-6 ms-1">Beta</span>
                @endunless
            </h1>
            <p>See how strong a website is before you pitch it: Domain Authority, Page Authority and Spam Score from Moz, Domain Rating from Ahrefs, and the free Open PageRank score.</p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-body p-4">
                    <form method="POST" action="{{ route('seo.domain-metrics.check') }}">
                        @csrf
                        <label for="domains" class="form-label fw-semibold">Websites to check</label>
                        <textarea id="domains" name="domains" rows="4" maxlength="3000" placeholder="example.com&#10;https://www.another-site.com/blog"
                                  @class(['form-control', 'font-monospace', 'is-invalid' => $errors->has('domains')]) required>{{ old('domains') }}</textarea>
                        @error('domains') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text">One per line, up to {{ $max }} at a time. A full link is fine: only the domain is checked.</div>
                        <button type="submit" class="btn btn-primary mt-3" @disabled(! in_array(true, $sources, true))>
                            <i class="bi bi-speedometer2 me-1"></i> Check
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-body p-4 small">
                    <div class="fw-semibold mb-2">Score sources</div>
                    <ul class="list-unstyled mb-3">
                        @foreach (['moz' => 'Moz: DA, PA, Spam Score', 'ahrefs' => 'Ahrefs: DR', 'opr' => 'Open PageRank: 0–10'] as $key => $label)
                            <li class="mb-1">
                                @if ($sources[$key])
                                    <i class="bi bi-check-circle-fill text-success me-1"></i> {{ $label }}
                                @else
                                    <i class="bi bi-dash-circle text-body-tertiary me-1"></i> <span class="text-body-secondary">{{ $label }} (not connected)</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @unless (in_array(true, $sources, true))
                        <div class="alert alert-info small mb-3">No source is connected yet. Your administrator adds the API keys.</div>
                    @endunless
                    <div class="fw-semibold mb-1">Today</div>
                    <div class="text-body-secondary">{{ $usedToday }} of {{ $dailyLimit }} checks used. Scores are kept for 7 days.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Your checks</span>
            <span class="small text-body-secondary">Newest first</span>
        </div>
        @if ($checks->isEmpty())
            <div class="empty-state">
                <i class="bi bi-speedometer2"></i>
                No checks yet. Enter a website above to see its scores.
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0 seo-table">
                    <thead>
                        <tr>
                            <th>Website</th>
                            <th class="text-center" title="Moz Domain Authority, 0–100">DA</th>
                            <th class="text-center" title="Moz Page Authority of the home page, 0–100">PA</th>
                            <th class="text-center" title="Moz Spam Score: lower is better">Spam</th>
                            <th class="text-center" title="Ahrefs Domain Rating, 0–100">DR</th>
                            <th class="text-center" title="Open PageRank, 0–10">OPR</th>
                            <th class="text-end">Checked</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($checks as $check)
                            @php($m = $check->metric)
                            <tr @class(['table-active' => in_array($m->domain, $highlight, true) && $loop->index < count($highlight)])>
                                <td>
                                    <a href="https://{{ $m->domain }}" target="_blank" rel="noopener noreferrer nofollow" class="fw-semibold text-reset">{{ $m->domain }}</a>
                                    @foreach ((array) $m->errors as $error)
                                        <div class="small text-danger-emphasis"><i class="bi bi-exclamation-circle me-1"></i>{{ $error }}</div>
                                    @endforeach
                                </td>
                                @foreach ([['moz_da', 'moz', 100], ['moz_pa', 'moz', 100]] as [$field, $source, $scale])
                                    <td class="text-center">
                                        @if ($m->{$field} !== null)
                                            <span class="score-pill score-{{ $tone($m->{$field}, $scale) }}">{{ $m->{$field} }}</span>
                                        @else
                                            <span class="text-body-tertiary" title="{{ $sources[$source] ? 'No score' : $missing[$source] }}">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="text-center">
                                    @if ($m->moz_spam_score !== null)
                                        <span @class(['score-pill', 'score-high' => $m->moz_spam_score < 30, 'score-mid' => $m->moz_spam_score >= 30 && $m->moz_spam_score < 60, 'score-low' => $m->moz_spam_score >= 60])>{{ $m->moz_spam_score }}%</span>
                                    @else
                                        <span class="text-body-tertiary" title="{{ $sources['moz'] ? 'No score' : $missing['moz'] }}">—</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if ($m->ahrefs_dr !== null)
                                        <span class="score-pill score-{{ $tone($m->ahrefs_dr) }}">{{ rtrim(rtrim(number_format($m->ahrefs_dr, 1), '0'), '.') }}</span>
                                    @else
                                        <span class="text-body-tertiary" title="{{ $sources['ahrefs'] ? 'No score' : $missing['ahrefs'] }}">—</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if ($m->opr_score !== null)
                                        <span class="score-pill score-{{ $tone($m->opr_score, 10) }}">{{ rtrim(rtrim(number_format($m->opr_score, 2), '0'), '.') }}</span>
                                        @if ($m->opr_rank)
                                            <div class="small text-body-secondary">#{{ number_format($m->opr_rank) }}</div>
                                        @endif
                                    @else
                                        <span class="text-body-tertiary" title="{{ $sources['opr'] ? 'No score' : $missing['opr'] }}">—</span>
                                    @endif
                                </td>
                                <td class="text-end small text-body-secondary text-nowrap">
                                    {{ $user->localTime($check->created_at)->format('d M, H:i') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($checks->hasPages())
                <div class="card-footer bg-transparent">{{ $checks->links() }}</div>
            @endif
        @endif
    </div>
@endsection
