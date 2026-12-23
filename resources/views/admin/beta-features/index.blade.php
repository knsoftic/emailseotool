@extends('layouts.admin')

@section('title', 'Beta Features')

@section('content')
    <div class="page-header">
        <div>
            <h1>Beta Features</h1>
            <p>New tools start in beta: only the users you make beta testers see them. When testing is done, make a feature public and every user gets it.</p>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header fw-semibold"><i class="bi bi-rocket-takeoff me-1"></i> Features</div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Feature</th>
                        <th>Status</th>
                        <th>Who sees it</th>
                        <th class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($features as $feature)
                        <tr>
                            <td>
                                <div class="fw-semibold"><i class="bi {{ $feature['icon'] }} me-1"></i>{{ $feature['name'] }}</div>
                                <div class="small text-body-secondary">{{ $feature['description'] }}</div>
                            </td>
                            <td>
                                @if ($feature['public'])
                                    <span class="badge rounded-pill text-bg-success">Public</span>
                                @else
                                    <span class="badge rounded-pill text-bg-warning">Beta</span>
                                @endif
                            </td>
                            <td class="small">
                                {{ $feature['public'] ? 'All users' : $testers->count().' beta '.($testers->count() === 1 ? 'tester' : 'testers') }}
                            </td>
                            <td class="text-end">
                                <form method="POST" action="{{ route('admin.beta-features.update', $feature['key']) }}"
                                      data-confirm="{{ $feature['public'] ? 'Put '.$feature['name'].' back in beta? Only beta testers will see it.' : 'Make '.$feature['name'].' public? Every user will see it in their menu.' }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="public" value="{{ $feature['public'] ? 0 : 1 }}">
                                    @if ($feature['public'])
                                        <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>Back to beta</button>
                                    @else
                                        <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-globe2 me-1"></i>Make public</button>
                                    @endif
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-6">
            <div class="card h-100" id="beta-testers">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold"><i class="bi bi-person-check me-1"></i> Beta testers</span>
                    <span class="small text-body-secondary">{{ $testers->count() }}</span>
                </div>
                <div class="card-body border-bottom">
                    <form method="POST" action="{{ route('admin.beta-features.testers.store') }}">
                        @csrf
                        <label for="user_id" class="form-label fw-semibold">Add a beta tester</label>
                        <div class="input-group has-validation">
                            <select id="user_id" name="user_id" @class(['form-select', 'is-invalid' => $errors->has('user_id')]) required @disabled($candidates->isEmpty())>
                                <option value="">Choose a user…</option>
                                @foreach ($candidates as $candidate)
                                    <option value="{{ $candidate->id }}">{{ $candidate->name }} ({{ $candidate->email }})</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-primary" @disabled($candidates->isEmpty())><i class="bi bi-plus-lg me-1"></i>Add</button>
                            @error('user_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-text">Beta testers see every feature that is still in beta. You can also switch it on a user's page.</div>
                    </form>
                </div>
                @if ($testers->isEmpty())
                    <div class="empty-state">
                        <i class="bi bi-person-check"></i>
                        No beta testers yet.
                    </div>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($testers as $tester)
                            <li class="list-group-item d-flex align-items-center gap-2">
                                <x-avatar :name="$tester->name" />
                                <div class="me-auto text-truncate">
                                    <a href="{{ route('admin.users.show', $tester) }}" class="fw-semibold">{{ $tester->name }}</a>
                                    <div class="small text-body-secondary text-truncate">{{ $tester->email }}</div>
                                </div>
                                <form method="POST" action="{{ route('admin.beta-features.testers.destroy', $tester) }}" data-confirm="Remove {{ $tester->name }} from the beta testers? They stop seeing beta features.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card h-100" id="seo-keys">
                <div class="card-header fw-semibold"><i class="bi bi-key me-1"></i> Domain authority checker: API keys</div>
                <div class="card-body">
                    <p class="small text-body-secondary">DA and DR are Moz's and Ahrefs' own scores, so they come from their APIs. Add the keys you have; each one adds its columns. Keys are stored encrypted and never shown again.</p>
                    <form method="POST" action="{{ route('admin.beta-features.keys') }}" autocomplete="off">
                        @csrf
                        @method('PUT')
                        @foreach ($settings as $key => $setting)
                            @php($field = \App\Http\Controllers\Admin\BetaFeatureController::field($key))
                            <div class="mb-2">
                                <label for="{{ $field }}" class="form-label small fw-semibold mb-1">{{ $setting['label'] }}
                                    @if ($setting['saved'])
                                        <span class="badge text-bg-success-subtle text-success-emphasis ms-1">Saved</span>
                                    @endif
                                </label>
                                <div class="input-group input-group-sm">
                                    <input id="{{ $field }}" type="password" name="{{ $field }}" maxlength="500" autocomplete="new-password"
                                           placeholder="{{ $setting['saved'] ? 'Leave empty to keep the saved key' : 'Not set' }}"
                                           @class(['form-control', 'is-invalid' => $errors->has($field)])>
                                    @if ($setting['saved'])
                                        <span class="input-group-text">
                                            <input class="form-check-input mt-0 me-1" type="checkbox" name="remove[]" value="{{ $field }}" id="remove-{{ $field }}">
                                            <label for="remove-{{ $field }}" class="small mb-0">Remove</label>
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        <div class="form-text mb-3">
                            Moz: an Access ID and Secret Key, or a Moz API token (moz.com/api). Ahrefs: an API key from a plan with API access.
                            Open PageRank: a free key from keywordseverywhere.com (Open Page Rank tab).
                            RapidAPI: one key for every RapidAPI source below (rapidapi.com &gt; Apps &gt; Authorization).
                        </div>
                        <label for="daily_limit" class="form-label small fw-semibold mb-1">Checks per user per day</label>
                        <input id="daily_limit" type="number" name="daily_limit" min="1" max="10000" value="{{ old('daily_limit', $dailyLimit) }}"
                               @class(['form-control', 'form-control-sm', 'w-auto', 'is-invalid' => $errors->has('daily_limit')]) required>
                        @error('daily_limit') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Save</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('admin.beta-features.keys.test') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary btn-sm" @disabled(! in_array(true, $sources, true))>
                            <i class="bi bi-plug me-1"></i>Test the keys with moz.com
                        </button>
                        <span class="small text-body-secondary ms-1">Uses one credit per source.</span>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3" id="rapidapi">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-semibold"><i class="bi bi-shuffle me-1"></i> RapidAPI sources: DA, PA, Spam, DR (taking turns)</span>
            <span class="d-flex flex-wrap align-items-center gap-2">
                <span class="small text-body-secondary">
                    On: {{ $providers->where('enabled', true)->count() }} of {{ $providers->count() }}
                    · About {{ number_format($monthly['da']) }} DA and {{ number_format($monthly['dr']) }} DR checks a month
                </span>
                <a href="{{ route('admin.beta-features.api-list') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-list-ul me-1"></i>All APIs with links</a>
            </span>
        </div>
        <div class="card-body border-bottom small">
            <ol class="mb-2 ps-3">
                <li>Open an API's link, go to <strong>Pricing</strong> and press <strong>Start Free Plan</strong> (on rapidapi.com).</li>
                <li>Save your RapidAPI key once in the API keys card above @if ($rapidKey)<span class="badge text-bg-success-subtle text-success-emphasis">Saved</span>@else<span class="badge text-bg-warning-subtle text-warning-emphasis">Not saved yet</span>@endif.</li>
                <li>Press <strong>Test</strong>, then switch the API on.</li>
            </ol>
            <div class="text-body-secondary">
                The checker picks a switched-on API at random for each website, more often the ones with more requests left, so the load is shared.
                When an API's limit for the day or month is used up, it pauses and starts again by itself the next day or month.
                Used only for scores whose Moz or Ahrefs key is not set. Results are kept 7 days, so a website is not asked again.
            </div>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 3.5rem">On</th>
                        <th>API</th>
                        <th>Free limit</th>
                        <th>Used</th>
                        <th>Status</th>
                        <th class="text-end"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($providers as $provider)
                        @php($pct = $provider->quota > 0 ? min(100, (int) round($provider->used * 100 / $provider->quota)) : 0)
                        <tr>
                            <td>
                                <form method="POST" action="{{ route('admin.beta-features.rapidapi.update', $provider) }}" data-switch-form
                                      data-confirm="{{ $provider->enabled ? 'Switch off '.$provider->name.'? The checker stops using it.' : 'Switch on '.$provider->name.'? Start its free plan on RapidAPI first, or its requests will fail.' }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="toggle" value="1">
                                    <div class="form-check form-switch form-switch-lg mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" name="enabled" value="1" @checked($provider->enabled)
                                               aria-label="{{ $provider->name }}: {{ $provider->enabled ? 'on, click to turn off' : 'off, click to turn on' }}">
                                    </div>
                                    <noscript><button type="submit" class="btn btn-sm btn-outline-secondary mt-1">Save</button></noscript>
                                </form>
                            </td>
                            <td>
                                <div class="fw-semibold">
                                    @if ($provider->link)
                                        <a href="{{ $provider->link }}" target="_blank" rel="noopener noreferrer">{{ $provider->name }} <i class="bi bi-box-arrow-up-right small"></i></a>
                                    @else
                                        {{ $provider->name }}
                                    @endif
                                </div>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    @foreach ((array) $provider->metrics as $metric)
                                        <span class="badge rounded-pill text-bg-light border">{{ \App\Models\SeoApiProvider::METRICS[$metric] ?? $metric }}</span>
                                    @endforeach
                                </div>
                                <div class="small text-body-tertiary text-truncate" style="max-width: 13rem" title="{{ $provider->method }} {{ $provider->host }}{{ $provider->path }}">{{ $provider->method }} {{ $provider->host }}{{ $provider->path }}</div>
                            </td>
                            <td>
                                <form method="POST" action="{{ route('admin.beta-features.rapidapi.update', $provider) }}" class="d-flex gap-1 align-items-center">
                                    @csrf
                                    @method('PATCH')
                                    <input type="number" name="quota" min="1" max="10000000" value="{{ $provider->quota }}" class="form-control form-control-sm px-2" style="width: 4.6rem" aria-label="{{ $provider->name }} free limit">
                                    <select name="quota_period" class="form-select form-select-sm" style="width: 6rem" aria-label="{{ $provider->name }} limit period">
                                        @foreach (\App\Models\SeoApiProvider::PERIODS as $value => $label)
                                            <option value="{{ $value }}" @selected($provider->quota_period === $value)>/ {{ $value }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Save the limit"><i class="bi bi-check-lg"></i><span class="visually-hidden">Save the limit</span></button>
                                </form>
                            </td>
                            <td style="min-width: 5.5rem">
                                <div class="small">{{ number_format($provider->used) }} / {{ number_format($provider->quota) }}</div>
                                <div class="progress" style="height: 5px" role="progressbar" aria-label="{{ $provider->name }} used" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                                    <div @class(['progress-bar', 'bg-danger' => $pct >= 100, 'bg-warning' => $pct >= 80 && $pct < 100]) style="width: {{ $pct }}%"></div>
                                </div>
                            </td>
                            <td class="small">
                                @php($status = $provider->statusLabel())
                                <span @class([
                                    'badge rounded-pill',
                                    'text-bg-success' => $status === 'Ready',
                                    'text-bg-secondary' => $status === 'Off',
                                    'text-bg-warning' => ! in_array($status, ['Ready', 'Off'], true),
                                ])>{{ $status }}</span>
                                @if ($provider->last_error)
                                    <div class="text-danger mt-1">{{ $provider->last_error }}</div>
                                @elseif ($provider->last_ok_at)
                                    <div class="text-body-tertiary mt-1">Last worked {{ $provider->last_ok_at->diffForHumans() }}</div>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-flex flex-wrap justify-content-end gap-1">
                                <form method="POST" action="{{ route('admin.beta-features.rapidapi.test', $provider) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-primary" @disabled(! $rapidKey) title="One request with moz.com"><i class="bi bi-plug me-1"></i>Test</button>
                                </form>
                                @if ($provider->isPaused())
                                    <form method="POST" action="{{ route('admin.beta-features.rapidapi.resume', $provider) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Resume</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.beta-features.rapidapi.destroy', $provider) }}" data-confirm="Remove {{ $provider->name }} from the list?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Remove"><i class="bi bi-trash"></i><span class="visually-hidden">Remove {{ $provider->name }}</span></button>
                                </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-body border-top">
            <details @if ($errors->hasAny(['name', 'host', 'path', 'query_param', 'body_field', 'metrics', 'quota'])) open @endif>
                <summary class="fw-semibold">Add another RapidAPI API</summary>
                <form method="POST" action="{{ route('admin.beta-features.rapidapi.store') }}" class="row g-2 mt-2">
                    @csrf
                    <div class="col-md-4">
                        <label for="rp-name" class="form-label small fw-semibold mb-1">Name</label>
                        <input id="rp-name" name="name" value="{{ old('name') }}" maxlength="100" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('name')])>
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-8">
                        <label for="rp-link" class="form-label small fw-semibold mb-1">RapidAPI page link</label>
                        <input id="rp-link" name="link" value="{{ old('link') }}" placeholder="https://rapidapi.com/…" @class(['form-control form-control-sm', 'is-invalid' => $errors->has('link')])>
                        @error('link') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="rp-host" class="form-label small fw-semibold mb-1">Host (X-RapidAPI-Host)</label>
                        <input id="rp-host" name="host" value="{{ old('host') }}" placeholder="some-api.p.rapidapi.com" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('host')])>
                        @error('host') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-2">
                        <label for="rp-method" class="form-label small fw-semibold mb-1">Method</label>
                        <select id="rp-method" name="method" class="form-select form-select-sm">
                            <option @selected(old('method') !== 'POST')>GET</option>
                            <option @selected(old('method') === 'POST')>POST</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="rp-path" class="form-label small fw-semibold mb-1">Path</label>
                        <input id="rp-path" name="path" value="{{ old('path', '/') }}" placeholder="/metrics or /domain/{domain}" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('path')])>
                        @error('path') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="rp-query" class="form-label small fw-semibold mb-1">Website as query parameter</label>
                        <input id="rp-query" name="query_param" value="{{ old('query_param') }}" placeholder="url or domain" @class(['form-control form-control-sm', 'is-invalid' => $errors->has('query_param')])>
                        @error('query_param') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="rp-body" class="form-label small fw-semibold mb-1">or as JSON body field (POST)</label>
                        <input id="rp-body" name="body_field" value="{{ old('body_field') }}" placeholder="q or domains" @class(['form-control form-control-sm', 'is-invalid' => $errors->has('body_field')])>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" name="body_list" value="1" id="rp-list" @checked(old('body_list'))>
                            <label class="form-check-label small" for="rp-list">Send it as a list: ["example.com"]</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <span class="form-label small fw-semibold mb-1 d-block">It gives</span>
                        @foreach (\App\Models\SeoApiProvider::METRICS as $value => $label)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="metrics[]" value="{{ $value }}" id="rp-m-{{ $value }}" @checked(in_array($value, (array) old('metrics', []), true))>
                                <label class="form-check-label small" for="rp-m-{{ $value }}">{{ $label }}</label>
                            </div>
                        @endforeach
                        @error('metrics') <div class="text-danger small">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="rp-quota" class="form-label small fw-semibold mb-1">Free limit</label>
                        <div class="input-group input-group-sm">
                            <input id="rp-quota" type="number" name="quota" min="1" value="{{ old('quota', 25) }}" required @class(['form-control', 'is-invalid' => $errors->has('quota')])>
                            <select name="quota_period" class="form-select" aria-label="Limit period">
                                @foreach (\App\Models\SeoApiProvider::PERIODS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('quota_period', 'month') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add API</button>
                        <span class="small text-body-secondary ms-1">Scores are found by their names in the answer (domain_authority, mozDA, page_authority, spam_score, domain_rating, ahrefsDR, …).</span>
                    </div>
                </form>
            </details>
        </div>
    </div>
@endsection
