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
                            Open PageRank: a free key from openpagerank.com.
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
@endsection
