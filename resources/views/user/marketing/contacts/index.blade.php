@extends('layouts.user')

@section('title', 'Contacts')

@php
    $currency = config('marketing.currency_symbol', '$');
    $statusUrl = fn (?string $status) => request()->fullUrlWithQuery(['status' => $status, 'page' => null]);
    $filterUrl = fn (string $key, string $value) => request()->fullUrlWithQuery([$key => $value, 'page' => null]);
    $more = collect($filters)->only(['price_min', 'price_max', 'da_min', 'dr_min', 'spam_max', 'link_type', 'has_email'])
        ->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>Contacts</h1>
            <p>Websites you reach out to for guest posts, with their emails and SEO details.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('marketing.contacts.import') }}" class="btn btn-outline-secondary">
                <i class="bi bi-upload me-1"></i> Import
            </a>
            <a href="{{ route('marketing.contacts.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1"></i> Add contact
            </a>
        </div>
    </div>

    @if ($total === 0)
        <div class="card">
            <div class="empty-state">
                <i class="bi bi-person-lines-fill"></i>
                <div class="mb-3">No contacts yet. Add websites one by one, or fill in the sample Excel sheet and import many at once.</div>
                <div class="d-flex justify-content-center flex-wrap gap-2">
                    <a href="{{ route('marketing.contacts.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add contact</a>
                    <a href="{{ route('marketing.contacts.import') }}" class="btn btn-outline-secondary"><i class="bi bi-upload me-1"></i> Import</a>
                </div>
            </div>
        </div>
    @else
        {{-- One click: show only hot / warm / cold --}}
        <div class="contact-chips mb-3" role="group" aria-label="Status">
            <a href="{{ $statusUrl(null) }}" @class(['contact-chip', 'active' => ! $filters['status']])>
                All <span>{{ $counts->sum() }}</span>
            </a>
            @foreach (\App\Models\Contact::STATUSES as $status)
                <a href="{{ $statusUrl($status) }}" @class(['contact-chip', "contact-chip-{$status}", 'active' => $filters['status'] === $status])>
                    <i @class(['bi', 'bi-fire' => $status === 'hot', 'bi-thermometer-half' => $status === 'warm', 'bi-snow' => $status === 'cold'])></i>
                    {{ ucfirst($status) }} <span>{{ $counts[$status] ?? 0 }}</span>
                </a>
            @endforeach
        </div>

        <div class="card">
            <div class="card-body border-bottom">
                <form method="GET" action="{{ route('marketing.contacts.index') }}">
                    @if ($filters['status'])
                        <input type="hidden" name="status" value="{{ $filters['status'] }}">
                    @endif
                    <div class="row g-2 align-items-center">
                        <div class="col-md-4 col-xl-3">
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Web name, link, email" aria-label="Search">
                            </div>
                        </div>
                        <div class="col-6 col-md-3 col-xl-2">
                            <select name="post_type" class="form-select" aria-label="Type">
                                <option value="">All types</option>
                                @foreach (\App\Models\Contact::POST_TYPES as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['post_type'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-3 col-xl-2">
                            <select name="niche" class="form-select" aria-label="Niche">
                                <option value="">All niches</option>
                                @foreach ($niches as $niche)
                                    <option value="{{ $niche }}" @selected($filters['niche'] === $niche)>{{ $niche }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 col-xl-2">
                            <select name="sort" class="form-select" aria-label="Sort">
                                <option value="newest" @selected($filters['sort'] === 'newest')>Newest first</option>
                                <option value="price_asc" @selected($filters['sort'] === 'price_asc')>Price: low to high</option>
                                <option value="price_desc" @selected($filters['sort'] === 'price_desc')>Price: high to low</option>
                                <option value="da_desc" @selected($filters['sort'] === 'da_desc')>Highest DA</option>
                                <option value="dr_desc" @selected($filters['sort'] === 'dr_desc')>Highest DR</option>
                                <option value="traffic_desc" @selected($filters['sort'] === 'traffic_desc')>Most traffic</option>
                                <option value="domain" @selected($filters['sort'] === 'domain')>Website A–Z</option>
                            </select>
                        </div>
                        <div class="col-auto d-flex flex-wrap gap-1">
                            <button type="submit" class="btn btn-outline-secondary">Filter</button>
                            <button type="button" class="btn btn-link text-decoration-none" data-bs-toggle="collapse" data-bs-target="#more-filters"
                                    aria-expanded="{{ $more ? 'true' : 'false' }}" aria-controls="more-filters">
                                <i class="bi bi-sliders me-1"></i>More
                            </button>
                            @if ($filtering || $filters['status'] || $filters['sort'] !== 'newest')
                                <a href="{{ route('marketing.contacts.index') }}" class="btn btn-link text-body-secondary">Clear</a>
                            @endif
                        </div>
                    </div>

                    <div @class(['collapse', 'show' => $more]) id="more-filters">
                        <div class="row g-2 pt-3">
                            <div class="col-6 col-md-3 col-xl-2">
                                <label class="form-label small mb-1" for="f-price-min">Price from ({{ $currency }})</label>
                                <input id="f-price-min" type="number" name="price_min" min="0" step="1" value="{{ $filters['price_min'] }}" class="form-control">
                            </div>
                            <div class="col-6 col-md-3 col-xl-2">
                                <label class="form-label small mb-1" for="f-price-max">Price up to ({{ $currency }})</label>
                                <input id="f-price-max" type="number" name="price_max" min="0" step="1" value="{{ $filters['price_max'] }}" class="form-control">
                            </div>
                            <div class="col-4 col-md-2 col-xl-1">
                                <label class="form-label small mb-1" for="f-da">DA from</label>
                                <input id="f-da" type="number" name="da_min" min="0" max="100" value="{{ $filters['da_min'] }}" class="form-control">
                            </div>
                            <div class="col-4 col-md-2 col-xl-1">
                                <label class="form-label small mb-1" for="f-dr">DR from</label>
                                <input id="f-dr" type="number" name="dr_min" min="0" max="100" value="{{ $filters['dr_min'] }}" class="form-control">
                            </div>
                            <div class="col-4 col-md-2 col-xl-2">
                                <label class="form-label small mb-1" for="f-ss">Spam score up to</label>
                                <input id="f-ss" type="number" name="spam_max" min="0" max="100" value="{{ $filters['spam_max'] }}" class="form-control">
                            </div>
                            <div class="col-6 col-md-3 col-xl-2">
                                <label class="form-label small mb-1" for="f-link">Link type</label>
                                <select id="f-link" name="link_type" class="form-select">
                                    <option value="">Any</option>
                                    <option value="dofollow" @selected($filters['link_type'] === 'dofollow')>Dofollow</option>
                                    <option value="nofollow" @selected($filters['link_type'] === 'nofollow')>Nofollow</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3 col-xl-2 d-flex align-items-end">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="has_email" value="1" id="f-has-email" @checked($filters['has_email'])>
                                    <label class="form-check-label" for="f-has-email">Has an email</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            {{-- Shown when rows are ticked (contacts.js) --}}
            <form method="POST" action="{{ route('marketing.contacts.bulk') }}" id="bulk-form" class="contact-bulk card-body border-bottom d-none" data-bulk-bar>
                @csrf
                <input type="hidden" name="back" value="{{ request()->fullUrl() }}">
                <span class="fw-semibold me-2"><span data-bulk-count>0</span> selected</span>
                <button type="submit" name="action" value="hot" class="btn btn-sm btn-outline-secondary"><i class="bi bi-fire me-1"></i>Hot</button>
                <button type="submit" name="action" value="warm" class="btn btn-sm btn-outline-secondary"><i class="bi bi-thermometer-half me-1"></i>Warm</button>
                <button type="submit" name="action" value="cold" class="btn btn-sm btn-outline-secondary"><i class="bi bi-snow me-1"></i>Cold</button>
                <div class="input-group input-group-sm w-auto">
                    <select name="niche" class="form-select" aria-label="Niche for the selected contacts">
                        <option value="">No niche</option>
                        @foreach ($nicheList as $niche)
                            <option value="{{ $niche }}">{{ $niche }}</option>
                        @endforeach
                    </select>
                    <button type="submit" name="action" value="niche" class="btn btn-outline-secondary">Set niche</button>
                </div>
                <div class="input-group input-group-sm w-auto">
                    <select name="post_type" class="form-select" aria-label="Type for the selected contacts">
                        <option value="">No type</option>
                        @foreach (\App\Models\Contact::POST_TYPES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="submit" name="action" value="post_type" class="btn btn-outline-secondary">Set type</button>
                </div>
                <div class="input-group input-group-sm w-auto">
                    <select name="link_type" class="form-select" aria-label="Link for the selected contacts">
                        <option value="">No link type</option>
                        @foreach (\App\Models\Contact::LINK_TYPES as $type)
                            <option value="{{ $type }}">{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" name="action" value="link_type" class="btn btn-outline-secondary">Set link</button>
                </div>
                <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger"
                        data-confirm-click="Delete the selected contacts? This cannot be undone.">
                    <i class="bi bi-trash me-1"></i>Delete
                </button>
            </form>

            <div class="table-responsive">
                <table class="table align-middle contact-table mb-0">
                    <thead>
                        <tr>
                            <th class="contact-check">
                                <input type="checkbox" class="form-check-input" data-select-all aria-label="Select all on this page">
                            </th>
                            <th>Website</th>
                            <th>Niche / type</th>
                            <th class="text-center" title="Domain Authority (Moz)">DA</th>
                            <th class="text-center" title="Domain Rating (Ahrefs)">DR</th>
                            <th class="text-center" title="Spam Score (Moz)">SS</th>
                            <th class="text-center" title="PageSpeed performance score">Speed</th>
                            <th class="text-end">Traffic</th>
                            <th class="text-end">Price</th>
                            <th>Status</th>
                            <th class="text-end"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($contacts as $contact)
                            <tr>
                                <td class="contact-check">
                                    <input type="checkbox" class="form-check-input" name="ids[]" value="{{ $contact->id }}" form="bulk-form"
                                           data-select-row aria-label="Select {{ $contact->domain }}">
                                </td>
                                <td class="contact-site">
                                    <a href="{{ $contact->website }}" target="_blank" rel="noopener noreferrer nofollow" class="fw-semibold text-decoration-none text-break">
                                        {{ $contact->displayName() }}<i class="bi bi-box-arrow-up-right small ms-1 text-body-secondary"></i>
                                    </a>
                                    @if ($contact->site_name)
                                        <div class="small text-body-secondary text-break">{{ $contact->domain }}</div>
                                    @endif
                                    <div class="small text-body-secondary text-break">
                                        @if ($contact->emails)
                                            {{ $contact->emails[0] }}
                                            @if (count($contact->emails) > 1)
                                                <span class="badge rounded-pill bg-body-tertiary text-body border" title="{{ implode(', ', array_slice($contact->emails, 1)) }}">+{{ count($contact->emails) - 1 }}</span>
                                            @endif
                                        @else
                                            <span class="text-warning-emphasis"><i class="bi bi-exclamation-circle me-1"></i>No email</span>
                                        @endif
                                    </div>
                                    @if ($contact->contact_name)
                                        <div class="small text-body-secondary">{{ $contact->contact_name }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($contact->niche)
                                        <a href="{{ $filterUrl('niche', $contact->niche) }}" class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle text-decoration-none" title="Show only {{ $contact->niche }}">{{ $contact->niche }}</a>
                                    @endif
                                    @if ($contact->post_type)
                                        <a href="{{ $filterUrl('post_type', $contact->post_type) }}" class="d-block small text-body-secondary text-decoration-none mt-1" title="Show only {{ $contact->postTypeLabel() }}">{{ $contact->postTypeLabel() }}</a>
                                    @endif
                                    @if (! $contact->niche && ! $contact->post_type)
                                        <span class="text-body-secondary">—</span>
                                    @endif
                                </td>
                                <td class="text-center fw-semibold">{{ $contact->da ?? '—' }}</td>
                                <td class="text-center fw-semibold">{{ $contact->dr ?? '—' }}</td>
                                <td class="text-center">
                                    @if ($contact->spam_score === null)
                                        <span class="text-body-secondary">—</span>
                                    @else
                                        <span @class(['text-danger-emphasis fw-semibold' => $contact->spam_score >= 30, 'text-warning-emphasis' => $contact->spam_score >= 10 && $contact->spam_score < 30])>{{ $contact->spam_score }}%</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if ($contact->performance === null)
                                        <span class="text-body-secondary">—</span>
                                    @else
                                        <span @class(['speed-pill',
                                            'speed-good' => $contact->performance >= 90,
                                            'speed-ok' => $contact->performance >= 50 && $contact->performance < 90,
                                            'speed-poor' => $contact->performance < 50])>{{ $contact->performance }}</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">{{ $contact->traffic !== null ? \App\Support\Format::compact($contact->traffic) : '—' }}</td>
                                <td class="text-end text-nowrap">
                                    @if ($contact->price !== null)
                                        <span class="fw-semibold">{{ $currency }}{{ rtrim(rtrim(number_format((float) $contact->price, 2), '0'), '.') }}</span>
                                    @else
                                        <span class="text-body-secondary">—</span>
                                    @endif
                                    @if ($contact->link_type)
                                        <div class="small text-body-secondary">{{ ucfirst($contact->link_type) }}</div>
                                    @endif
                                </td>
                                <td>@include('user.marketing.contacts._status', ['status' => $contact->status])</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('marketing.contacts.edit', ['contact' => $contact->id, 'back' => request()->fullUrl()]) }}"
                                       class="btn btn-sm btn-outline-secondary" title="Edit {{ $contact->domain }}" aria-label="Edit {{ $contact->domain }}">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="POST" action="{{ route('marketing.contacts.destroy', $contact->id) }}" class="d-inline"
                                          data-confirm="Delete {{ $contact->domain }} from your contacts?">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="back" value="{{ request()->fullUrl() }}">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete {{ $contact->domain }}" aria-label="Delete {{ $contact->domain }}">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11">
                                    <div class="empty-state">
                                        <i class="bi bi-funnel"></i>
                                        No contact matches this filter. <a href="{{ route('marketing.contacts.index') }}">Show all</a>.
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($contacts->hasPages())
                <div class="card-body border-top">{{ $contacts->links() }}</div>
            @endif
        </div>
    @endif
@endsection

@push('scripts')
    <script src="{{ \App\Support\Asset::url('js/contacts.js') }}"></script>
@endpush
