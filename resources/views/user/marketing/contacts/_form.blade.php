@php
    $currency = config('marketing.currency_symbol', '$');
    $emailsValue = old('emails', implode("\n", $contact->emails ?? []));
@endphp

<input type="hidden" name="back" value="{{ $back }}">

<div class="row g-3">
    <div class="col-lg-6">
        <label for="website" class="form-label">Web link <span class="text-danger">*</span></label>
        <input id="website" type="text" name="website" value="{{ old('website', $contact->website) }}" placeholder="example.com or https://example.com/blog"
               @class(['form-control', 'is-invalid' => $errors->has('website')]) required maxlength="255" autocomplete="off" autofocus>
        @error('website') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-lg-6">
        <label for="site_name" class="form-label">Web name</label>
        <input id="site_name" type="text" name="site_name" value="{{ old('site_name', $contact->site_name) }}" placeholder="Tech Today"
               @class(['form-control', 'is-invalid' => $errors->has('site_name')]) maxlength="120" autocomplete="off">
        @error('site_name')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">The site's own name. Empty: the domain is shown.</div>
        @enderror
    </div>

    <div class="col-lg-8">
        <label for="emails" class="form-label">Emails</label>
        <textarea id="emails" name="emails" rows="3" placeholder="editor@example.com&#10;ads@example.com&#10;owner@example.com"
                  @class(['form-control', 'is-invalid' => $errors->has('emails')])>{{ $emailsValue }}</textarea>
        @error('emails')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">Add as many as the site has (up to {{ \App\Models\Contact::MAX_EMAILS }}): one per line, or separated by commas.</div>
        @enderror
    </div>
    <div class="col-lg-4">
        <label for="contact_name" class="form-label">Contact name</label>
        <input id="contact_name" type="text" name="contact_name" value="{{ old('contact_name', $contact->contact_name) }}" placeholder="Sara Khan"
               @class(['form-control', 'is-invalid' => $errors->has('contact_name')]) maxlength="120">
        @error('contact_name')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">Used for <code>@{{name}}</code> in templates.</div>
        @enderror
    </div>

    <div class="col-md-6">
        <label for="post_type" class="form-label">Type</label>
        <select id="post_type" name="post_type" @class(['form-select', 'is-invalid' => $errors->has('post_type')])>
            <option value="">Not known</option>
            @foreach (\App\Models\Contact::POST_TYPES as $value => $label)
                <option value="{{ $value }}" @selected(old('post_type', $contact->post_type) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('post_type')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">What the site sells: a guest post, a link in an existing post, or both.</div>
        @enderror
    </div>
    <div class="col-md-6">
        @php
            $currentNiche = old('niche', $contact->niche);
            $oldNiche = $contact->niche !== null && ! in_array($contact->niche, $niches, true) ? $contact->niche : null;
        @endphp
        <label for="niche" class="form-label">Niche</label>
        <select id="niche" name="niche" @class(['form-select', 'is-invalid' => $errors->has('niche')])>
            <option value="">Not set</option>
            @foreach ($niches as $niche)
                <option value="{{ $niche }}" @selected($currentNiche === $niche)>{{ $niche }}</option>
            @endforeach
            @if ($oldNiche)
                <option value="{{ $oldNiche }}" @selected($currentNiche === $oldNiche)>{{ $oldNiche }} (no longer in the list)</option>
            @endif
        </select>
        @error('niche')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">{{ $niches === [] ? 'No niches yet: your admin adds them.' : 'The niche list is kept by your admin.' }}</div>
        @enderror
    </div>

    @foreach ([
        ['da', 'DA', 'Domain Authority (Moz), 0–100'],
        ['dr', 'DR', 'Domain Rating (Ahrefs), 0–100'],
        ['spam_score', 'Spam score', 'Moz Spam Score in %, 0–100'],
        ['performance', 'Performance', 'PageSpeed score, 0–100'],
    ] as [$field, $label, $hint])
        <div class="col-6 col-md-3">
            <label for="{{ $field }}" class="form-label">{{ $label }}</label>
            <input id="{{ $field }}" type="number" name="{{ $field }}" min="0" max="100" step="1" value="{{ old($field, $contact->{$field}) }}"
                   @class(['form-control', 'is-invalid' => $errors->has($field)])>
            @error($field)
                <div class="invalid-feedback">{{ $message }}</div>
            @else
                <div class="form-text">{{ $hint }}</div>
            @enderror
        </div>
    @endforeach

    <div class="col-md-4">
        <label for="traffic" class="form-label">Monthly traffic</label>
        <x-help text="Visitors a month, from the site's media kit or an SEO tool (Ahrefs, Semrush, Similarweb)." />
        <input id="traffic" type="number" name="traffic" min="0" step="1" value="{{ old('traffic', $contact->traffic) }}" placeholder="25000"
               @class(['form-control', 'is-invalid' => $errors->has('traffic')])>
        @error('traffic') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="price" class="form-label">Guest post price</label>
        <div class="input-group has-validation">
            <span class="input-group-text">{{ $currency }}</span>
            <input id="price" type="number" name="price" min="0" step="0.01" value="{{ old('price', $contact->price !== null ? (float) $contact->price : null) }}" placeholder="120"
                   @class(['form-control', 'is-invalid' => $errors->has('price')])>
            @error('price') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    </div>
    <div class="col-md-4">
        <label for="link_type" class="form-label">Link type</label>
        <x-help text="Dofollow links pass SEO value to your site; nofollow links pass little or none." />
        <select id="link_type" name="link_type" @class(['form-select', 'is-invalid' => $errors->has('link_type')])>
            <option value="">Not known</option>
            <option value="dofollow" @selected(old('link_type', $contact->link_type) === 'dofollow')>Dofollow</option>
            <option value="nofollow" @selected(old('link_type', $contact->link_type) === 'nofollow')>Nofollow</option>
        </select>
        @error('link_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-12">
        <span class="form-label d-block">Status <x-help text="Your own mark: hot = ready to deal, warm = interested, cold = not yet. Campaigns can pick contacts by it." /></span>
        <div class="btn-group" role="group" aria-label="Status">
            @foreach (\App\Models\Contact::STATUSES as $status)
                <input type="radio" class="btn-check" name="status" id="status-{{ $status }}" value="{{ $status }}" autocomplete="off"
                       @checked(old('status', $contact->status ?? 'cold') === $status)>
                <label class="btn btn-outline-secondary" for="status-{{ $status }}">
                    <i @class(['bi me-1', 'bi-fire text-danger' => $status === 'hot', 'bi-thermometer-half text-warning' => $status === 'warm', 'bi-snow text-info' => $status === 'cold'])></i>{{ ucfirst($status) }}
                </label>
            @endforeach
        </div>
        @error('status') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        <div class="form-text">Hot: ready to work with you. Warm: talking. Cold: not contacted yet.</div>
    </div>

    <div class="col-12">
        <label for="notes" class="form-label">Notes</label>
        <textarea id="notes" name="notes" rows="3" maxlength="2000" placeholder="Anything worth remembering: guidelines, payment method, replies…"
                  @class(['form-control', 'is-invalid' => $errors->has('notes')])>{{ old('notes', $contact->notes) }}</textarea>
        @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    @php
        $extraRows = old('extra_names') !== null
            ? collect(old('extra_names', []))->map(fn ($name, $i) => [$name, old('extra_values')[$i] ?? ''])->values()->all()
            : collect($contact->extraFields())->map(fn ($value, $name) => [$name, $value])->values()->all();
    @endphp
    <div class="col-12">
        <span class="form-label d-block mb-0">Your own fields</span>
        <div class="form-text mt-0 mb-2">Anything else you track for this site, for example "Payment" → "PayPal" or "Turnaround" → "3 days". Up to {{ \App\Models\Contact::MAX_EXTRA }}.</div>
        <div data-extra-fields>
            @foreach ($extraRows as [$name, $value])
                @include('user.marketing.contacts._extra-field', ['name' => $name, 'value' => $value])
            @endforeach
        </div>
        <template data-extra-template>
            @include('user.marketing.contacts._extra-field', ['name' => '', 'value' => ''])
        </template>
        <datalist id="extra-field-names">
            @foreach ($extraNames as $known)
                <option value="{{ $known }}">
            @endforeach
        </datalist>
        @error('extra') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
        <button type="button" class="btn btn-sm btn-outline-primary" data-add-field>
            <i class="bi bi-plus-lg me-1"></i> Add field
        </button>
    </div>
</div>

@push('scripts')
    <script src="{{ \App\Support\Asset::url('js/contact-fields.js') }}"></script>
@endpush
