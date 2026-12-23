@extends('layouts.user')

@section('title', 'New campaign')

@php
    $currency = config('marketing.currency_symbol', '$');
    $f = old('filters') ? app(\App\Services\Marketing\CampaignAudience::class)->filters(old('filters')) : $filters;
    $checked = fn (string $key, string $value) => in_array($value, (array) ($f[$key] ?? []), true);
    $previewBase = route('marketing.templates.index');
@endphp

@section('content')
    <div class="page-header">
        <div>
            <h1>New campaign</h1>
            <p>Pick the contacts with filters, choose the template and the mailbox, and the emails go out a few at a time.</p>
        </div>
        <a href="{{ route('marketing.campaigns.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Campaigns</a>
    </div>

    @if ($copyOf)
        <div class="alert alert-info d-flex gap-2">
            <i class="bi bi-copy"></i>
            <div>A copy of <strong>{{ $copyOf->name }}</strong>: the same filters, template, mailboxes and speed. Change what you like, then start it. Contacts are picked again with these filters.</div>
        </div>
    @endif

    @if ($contactsTotal === 0)
        <div class="alert alert-info">
            You have no contacts yet. <a href="{{ route('marketing.contacts.import') }}">Import your contacts</a> first, then come back here.
        </div>
    @endif

    <form method="POST" action="{{ route('marketing.campaigns.store') }}" id="campaign-form"
          data-audience-url="{{ route('marketing.campaigns.audience') }}" data-preview-base="{{ $previewBase }}" novalidate>
        @csrf

        <div class="row g-4">
            <div class="col-xl-7">
                {{-- 1. Who --}}
                <div class="card mb-4">
                    <div class="card-header fw-semibold"><span class="step-number">1</span> Who gets it</div>
                    <div class="card-body">
                        @if ($savedAudiences->isNotEmpty())
                            <div class="saved-audiences mb-3" role="group" aria-label="Saved filters">
                                <span class="small text-body-secondary me-1"><i class="bi bi-bookmark me-1"></i>Saved filters:</span>
                                @foreach ($savedAudiences as $saved)
                                    <span @class(['saved-audience', 'active' => $chosenAudience?->id === $saved->id])>
                                        <a href="{{ route('marketing.campaigns.create', array_filter(['audience' => $saved->id, 'template' => $chosenTemplate])) }}" title="Use these filters">{{ $saved->name }}</a>
                                        <button type="submit" form="audience-delete-{{ $saved->id }}" class="saved-audience-delete" aria-label="Delete saved filters {{ $saved->name }}"><i class="bi bi-x"></i></button>
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        @error('filters')
                            <div class="alert alert-danger py-2">{{ $message }}</div>
                        @enderror

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="f-outreach">Emailed before?</label>
                                <x-help text="Picks contacts by your earlier campaign emails to them. Contacts who replied are left out unless you choose them, so nobody gets the same pitch twice." />
                                <select id="f-outreach" name="filters[outreach]" class="form-select" data-filter>
                                    @foreach (\App\Services\Marketing\CampaignAudience::OUTREACH as $value => $label)
                                        <option value="{{ $value }}" @selected($f['outreach'] === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Contacts who replied are kept apart unless you choose them.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="f-search">Search</label>
                                <input id="f-search" type="search" name="filters[search]" value="{{ $f['search'] }}" class="form-control" placeholder="Web name, domain, email, notes" data-filter>
                            </div>

                            <div class="col-12">
                                <div class="form-label mb-1">Niche</div>
                                @if ($niches === [])
                                    <div class="small text-body-secondary">No niches yet (the admin adds them; contacts get them on import or edit).</div>
                                @else
                                    <div class="filter-pills">
                                        @foreach ($niches as $niche)
                                            <label class="filter-pill">
                                                <input type="checkbox" name="filters[niches][]" value="{{ $niche }}" @checked($checked('niches', $niche)) data-filter>
                                                <span>{{ $niche }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <div class="form-text">None ticked = every niche.</div>
                                @endif
                            </div>

                            <div class="col-md-6">
                                <div class="form-label mb-1">Type</div>
                                <div class="filter-pills">
                                    @foreach (\App\Models\Contact::POST_TYPES as $value => $label)
                                        <label class="filter-pill">
                                            <input type="checkbox" name="filters[post_types][]" value="{{ $value }}" @checked($checked('post_types', $value)) data-filter>
                                            <span>{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-label mb-1">Status <x-help text="Hot, warm and cold are your own marks for how promising a contact is. None ticked = every status." /></div>
                                <div class="filter-pills">
                                    @foreach (\App\Models\Contact::STATUSES as $status)
                                        <label class="filter-pill">
                                            <input type="checkbox" name="filters[statuses][]" value="{{ $status }}" @checked($checked('statuses', $status)) data-filter>
                                            <span>{{ ucfirst($status) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label" for="f-price">Price</label>
                                <x-help text="The guest post price saved on each contact. Choose a range, or only contacts with no price yet." />
                                <select id="f-price" name="filters[price]" class="form-select" data-filter>
                                    @foreach (\App\Services\Marketing\CampaignAudience::PRICE as $value => $label)
                                        <option value="{{ $value }}" @selected($f['price'] === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6 col-md-4" data-price-range>
                                <label class="form-label" for="f-price-min">Price from ({{ $currency }})</label>
                                <input id="f-price-min" type="number" min="0" step="1" name="filters[price_min]" value="{{ $f['price_min'] }}" class="form-control" data-filter>
                            </div>
                            <div class="col-6 col-md-4" data-price-range>
                                <label class="form-label" for="f-price-max">Price up to ({{ $currency }})</label>
                                <input id="f-price-max" type="number" min="0" step="1" name="filters[price_max]" value="{{ $f['price_max'] }}" class="form-control" data-filter>
                            </div>

                            <div class="col-6 col-md-4">
                                <label class="form-label" for="f-traffic-min">Traffic from</label>
                                <x-help text="Monthly visitors of the site, as saved on the contact (from your sheet or SEO tool). Empty = any." />
                                <input id="f-traffic-min" type="number" min="0" name="filters[traffic_min]" value="{{ $f['traffic_min'] }}" class="form-control" placeholder="e.g. 1000" data-filter>
                            </div>
                            <div class="col-6 col-md-4">
                                <label class="form-label" for="f-traffic-max">Traffic up to</label>
                                <input id="f-traffic-max" type="number" min="0" name="filters[traffic_max]" value="{{ $f['traffic_max'] }}" class="form-control" data-filter>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="f-speed">Site speed from</label>
                                <x-help text="The PageSpeed (performance) score, 0–100: how fast the site loads. Higher is better." />
                                <input id="f-speed" type="number" min="0" max="100" name="filters[speed_min]" value="{{ $f['speed_min'] }}" class="form-control" placeholder="0–100" data-filter>
                            </div>

                            @foreach ([
                                ['da', 'DA', 'Domain Authority (Moz), 0–100: how strong the site is in Google. Higher is better.'],
                                ['dr', 'DR', 'Domain Rating (Ahrefs), 0–100: how strong the links to the site are. Higher is better.'],
                            ] as [$key, $label, $help])
                                <div class="col-6 col-md-3">
                                    <label class="form-label" for="f-{{ $key }}-min">{{ $label }} from</label>
                                    <x-help :text="$help" />
                                    <input id="f-{{ $key }}-min" type="number" min="0" max="100" name="filters[{{ $key }}_min]" value="{{ $f[$key.'_min'] }}" class="form-control" data-filter>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label" for="f-{{ $key }}-max">{{ $label }} up to</label>
                                    <input id="f-{{ $key }}-max" type="number" min="0" max="100" name="filters[{{ $key }}_max]" value="{{ $f[$key.'_max'] }}" class="form-control" data-filter>
                                </div>
                            @endforeach

                            <div class="col-6 col-md-4">
                                <label class="form-label" for="f-spam">Spam score up to</label>
                                <x-help text="Moz Spam Score, 0–100%: how much the site looks like sites Google penalised. Up to about 10% is usually safe." />
                                <input id="f-spam" type="number" min="0" max="100" name="filters[spam_max]" value="{{ $f['spam_max'] }}" class="form-control" placeholder="e.g. 10" data-filter>
                            </div>
                            <div class="col-6 col-md-4">
                                <label class="form-label" for="f-link">Link</label>
                                <x-help text="Dofollow links pass SEO value to your site; nofollow links pass little or none." />
                                <select id="f-link" name="filters[link_type]" class="form-select" data-filter>
                                    <option value="">Dofollow or nofollow</option>
                                    @foreach (\App\Models\Contact::LINK_TYPES as $type)
                                        <option value="{{ $type }}" @selected($f['link_type'] === $type)>{{ ucfirst($type) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="f-limit">At most</label>
                                <x-help text="The most contacts this campaign takes (up to 500). The others stay for a next campaign." />
                                <div class="input-group">
                                    <input id="f-limit" type="number" min="1" max="{{ \App\Models\Campaign::MAX_RECIPIENTS }}" name="filters[limit]" value="{{ $f['limit'] }}" class="form-control" placeholder="{{ \App\Models\Campaign::MAX_RECIPIENTS }}" data-filter>
                                    <span class="input-group-text">contacts</span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="f-order">Take first</label>
                                <x-help text="When more contacts match than “At most”, these are taken first." />
                                <select id="f-order" name="filters[order]" class="form-select" data-filter>
                                    @foreach (\App\Services\Marketing\CampaignAudience::ORDERS as $value => [, , $label])
                                        <option value="{{ $value }}" @selected($f['order'] === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <label class="form-label small mb-1" for="audience-name">Save these filters to use them again</label>
                        <div class="input-group input-group-sm" style="max-width: 420px">
                            <input id="audience-name" type="text" name="audience_name" maxlength="80" value="{{ old('audience_name', $chosenAudience?->name) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('audience_name')]) placeholder="e.g. Tech sites DA 30+">
                            <button type="submit" class="btn btn-outline-secondary" formaction="{{ route('marketing.audiences.store') }}" formnovalidate>
                                <i class="bi bi-bookmark-plus me-1"></i> Save filters
                            </button>
                        </div>
                        @error('audience_name')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
                        <div class="form-text">The same name again updates them.</div>
                    </div>
                </div>

                {{-- 2. What and from --}}
                <div class="card mb-4">
                    <div class="card-header fw-semibold"><span class="step-number">2</span> What and from which mailbox</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="c-name">Campaign name</label>
                                <input id="c-name" type="text" name="name" maxlength="120" value="{{ old('name', $defaults['name'] ?? 'Outreach '.auth()->user()->localTime(now())->format('d M')) }}"
                                       @class(['form-control', 'is-invalid' => $errors->has('name')]) required>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text">Only you see it.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="c-template">Template</label>
                                @if ($templates->isEmpty())
                                    <div class="alert alert-warning py-2 mb-0">No templates yet. <a href="{{ route('marketing.templates.create') }}">Write one</a> first.</div>
                                @else
                                    <select id="c-template" name="email_template_id" @class(['form-select', 'is-invalid' => $errors->has('email_template_id')]) required>
                                        <option value="">Choose a template…</option>
                                        @foreach ($templates as $template)
                                            <option value="{{ $template->id }}" data-subject="{{ $template->subject }}" @selected((int) old('email_template_id', $chosenTemplate) === $template->id)>{{ $template->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('email_template_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text" id="template-subject"></div>
                                    <div class="d-flex flex-wrap gap-3">
                                        <a href="#" class="small d-none" id="template-preview" target="_blank" rel="noopener"><i class="bi bi-eye me-1"></i>Preview with the first contact</a>
                                        @if ($accounts->isNotEmpty())
                                            <button type="button" class="btn btn-link btn-sm p-0 small d-none" id="template-test"
                                                    title="Sends this template, filled in for the first contact, to {{ auth()->user()->email }}">
                                                <i class="bi bi-send-check me-1"></i>Send a test to me
                                            </button>
                                        @endif
                                    </div>
                                    <div class="small mt-1" id="template-test-result" aria-live="polite"></div>
                                @endif
                            </div>
                            <div class="col-md-6">
                                <div class="form-label" id="c-account-label">Send from <x-help text="Tick several mailboxes to share the sending: each email goes from one of them, in turn. Replies come to the mailbox that sent the email." /></div>
                                @if ($accounts->isEmpty())
                                    <div class="alert alert-warning py-2 mb-0">None of your mailboxes can send email (disabled or SMTP off). Please ask the administrator.</div>
                                @else
                                    @php
                                        $chosen = array_map('intval', (array) old('email_account_ids', $defaults['accounts'] ?? $accounts->modelKeys()));
                                    @endphp
                                    <div role="group" aria-labelledby="c-account-label" @class(['border rounded px-3 py-2', 'border-danger' => $errors->has('email_account_ids')])>
                                        @foreach ($accounts as $account)
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="email_account_ids[]" value="{{ $account->id }}" id="c-account-{{ $account->id }}" @checked(in_array($account->id, $chosen, true))>
                                                <label class="form-check-label text-break" for="c-account-{{ $account->id }}">{{ $account->email }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                    @error('email_account_ids')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
                                    <div class="form-text">
                                        @if ($accounts->count() > 1)
                                            With several mailboxes, each email goes from one of them, in turn, in random order: they share the work. Replies come to the mailbox that sent the email and are found automatically.
                                        @else
                                            Replies come to this mailbox and are found automatically.
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 3. Follow-ups --}}
                @php
                    $followUpRows = array_values(array_filter((array) old('follow_ups', $defaults['follow_ups'] ?? []), 'is_array'));
                @endphp
                <div class="card mb-4">
                    <div class="card-header fw-semibold"><span class="step-number">3</span> Follow-ups <span class="fw-normal small text-body-secondary">(optional)</span></div>
                    <div class="card-body">
                        <p class="small text-body-secondary mb-3">
                            When a contact does not reply, another of your templates goes to them a few days later, in the same conversation (as an answer to your email, "Re: …").
                            Follow-ups stop by themselves when the contact replies, the email bounces or they unsubscribe. Each one counts toward your daily limit.
                        </p>
                        @error('follow_ups')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                        <div id="follow-ups" data-max="{{ \App\Models\CampaignFollowUp::MAX }}">
                            @foreach ($followUpRows as $i => $row)
                                @include('user.marketing.campaigns._follow-up-row', ['index' => $i, 'row' => $row])
                            @endforeach
                        </div>
                        <template id="follow-up-row">
                            @include('user.marketing.campaigns._follow-up-row', ['index' => '__INDEX__', 'row' => []])
                        </template>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="follow-up-add" @disabled($templates->isEmpty())>
                            <i class="bi bi-plus-lg me-1"></i> Add follow-up
                        </button>
                        <span class="small text-body-secondary ms-2">Up to {{ \App\Models\CampaignFollowUp::MAX }}, each after 1–{{ \App\Models\CampaignFollowUp::MAX_WAIT_DAYS }} days without a reply.</span>
                    </div>
                </div>

                {{-- 4. How and when --}}
                <div class="card mb-4">
                    <div class="card-header fw-semibold"><span class="step-number">4</span> How and when</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="form-label mb-1">Contacts with several emails <x-help text="A contact can have several addresses (for example editor@ and ads@). Send to the first one only, or to each of them." /></div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="send_to" id="send-first" value="first" @checked(old('send_to', $defaults['send_to'] ?? 'first') === 'first') data-filter>
                                    <label class="form-check-label" for="send-first">Only the first email</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="send_to" id="send-all" value="all" @checked(old('send_to', $defaults['send_to'] ?? 'first') === 'all') data-filter>
                                    <label class="form-check-label" for="send-all">Every email of the contact</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="c-speed">Speed</label>
                                <x-help text="Emails an hour for this campaign (all its mailboxes together). Slow and steady keeps a new domain out of spam folders." />
                                <select id="c-speed" name="per_hour" @class(['form-select', 'is-invalid' => $errors->has('per_hour')])>
                                    @foreach (\App\Models\Campaign::SPEEDS as $speed)
                                        <option value="{{ $speed }}" @selected((int) old('per_hour', $defaults['per_hour'] ?? 20) === $speed)>{{ $speed }} emails an hour</option>
                                    @endforeach
                                </select>
                                <div class="form-text">A new domain stays out of spam better at 10–30 an hour.</div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-label mb-1">Start</div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="when" id="when-now" value="now" @checked(old('when', 'now') === 'now')>
                                    <label class="form-check-label" for="when-now">Now</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="when" id="when-later" value="later" @checked(old('when') === 'later')>
                                    <label class="form-check-label" for="when-later">At a date and time</label>
                                </div>
                            </div>
                            <div class="col-md-6" id="schedule-box">
                                <label class="form-label" for="c-at">Date and time</label>
                                <input id="c-at" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}"
                                       @class(['form-control', 'is-invalid' => $errors->has('scheduled_at')])>
                                @error('scheduled_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text">Your time ({{ $timezone }}).</div>
                            </div>
                            <div class="col-12">
                                <div class="small text-body-secondary">
                                    <i class="bi bi-info-circle me-1"></i>
                                    Your daily limit is {{ $dailyLimit }} emails (all your mailboxes together). When it is used up, the campaign waits and continues the next day.
                                    Every email gets an unsubscribe link at the bottom; contacts who unsubscribe are never emailed again.
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input @class(['form-check-input', 'is-invalid' => $errors->has('confirm_consent')]) type="checkbox" name="confirm_consent" id="c-consent" value="1" @checked(old('confirm_consent'))>
                                    <label class="form-check-label" for="c-consent">These are business contacts who may be emailed about this (for example, emails the site publishes for guest posts).</label>
                                    @error('confirm_consent')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer d-flex flex-wrap align-items-center gap-2">
                        <button type="submit" class="btn btn-primary" id="campaign-submit" @disabled($templates->isEmpty() || $accounts->isEmpty())>
                            <i class="bi bi-send me-1"></i> <span>Start campaign</span>
                        </button>
                        <span class="small text-body-secondary" id="submit-note"></span>
                    </div>
                </div>
            </div>

            {{-- Live result of the filters --}}
            <div class="col-xl-5">
                <div class="card audience-card">
                    <div class="card-header fw-semibold d-flex align-items-center">
                        <i class="bi bi-people me-2"></i> Matching contacts
                        <span class="spinner-border spinner-border-sm ms-auto d-none" id="audience-loading" role="status" aria-label="Counting"></span>
                    </div>
                    <div class="card-body">
                        <div class="audience-count" aria-live="polite">
                            <span id="audience-count">{{ $matching }}</span>
                            <small>contacts match</small>
                        </div>
                        <div class="small text-body-secondary" id="audience-detail"></div>
                        <div class="alert alert-danger py-2 small mt-2 d-none" id="audience-error"></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead>
                                <tr><th>Website</th><th class="text-end">DA / DR</th><th class="text-end">Traffic</th><th class="text-end">Price</th></tr>
                            </thead>
                            <tbody id="audience-rows">
                                <tr><td colspan="4" class="text-body-secondary">Loading…</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-body border-top small text-body-secondary">
                        Unsubscribed contacts, contacts without an email and contacts still waiting in another campaign are left out.
                    </div>
                </div>
            </div>
        </div>
    </form>

    {{-- Outside the campaign form: deleting saved filters. --}}
    @foreach ($savedAudiences as $saved)
        <form method="POST" action="{{ route('marketing.audiences.destroy', $saved) }}" id="audience-delete-{{ $saved->id }}" class="d-none"
              data-confirm="Delete the saved filters &quot;{{ $saved->name }}&quot;? Campaigns made with them stay as they are.">
            @csrf
            @method('DELETE')
        </form>
    @endforeach
@endsection

@push('scripts')
    <script src="{{ \App\Support\Asset::url('js/campaign-builder.js') }}"></script>
    <script src="{{ \App\Support\Asset::url('js/campaign-follow-ups.js') }}"></script>
@endpush
