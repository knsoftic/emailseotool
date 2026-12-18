@php
    $currency = config('marketing.currency_symbol', '$');
    $emailsValue = old('emails', implode("\n", $contact->emails ?? []));
@endphp

<input type="hidden" name="back" value="{{ $back }}">

<div class="row g-3">
    <div class="col-lg-6">
        <label for="website" class="form-label">Website <span class="text-danger">*</span></label>
        <input id="website" type="text" name="website" value="{{ old('website', $contact->website) }}" placeholder="example.com or https://example.com/blog"
               @class(['form-control', 'is-invalid' => $errors->has('website')]) required maxlength="255" autocomplete="off" autofocus>
        @error('website') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-lg-6">
        <label for="contact_name" class="form-label">Contact name</label>
        <input id="contact_name" type="text" name="contact_name" value="{{ old('contact_name', $contact->contact_name) }}" placeholder="Sara Khan"
               @class(['form-control', 'is-invalid' => $errors->has('contact_name')]) maxlength="120">
        @error('contact_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-12">
        <label for="emails" class="form-label">Emails</label>
        <textarea id="emails" name="emails" rows="3" placeholder="editor@example.com&#10;ads@example.com"
                  @class(['form-control', 'is-invalid' => $errors->has('emails')])>{{ $emailsValue }}</textarea>
        @error('emails')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">One or more emails (up to {{ \App\Models\Contact::MAX_EMAILS }}): one per line, or separated by commas.</div>
        @enderror
    </div>

    <div class="col-md-6">
        <label for="category" class="form-label">Category</label>
        <input id="category" type="text" name="category" value="{{ old('category', $contact->category) }}" list="category-list" placeholder="Technology"
               @class(['form-control', 'is-invalid' => $errors->has('category')]) maxlength="80" autocomplete="off">
        <datalist id="category-list">
            @foreach ($categories as $category)
                <option value="{{ $category }}"></option>
            @endforeach
        </datalist>
        @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="niche" class="form-label">Niche</label>
        <input id="niche" type="text" name="niche" value="{{ old('niche', $contact->niche) }}" list="niche-list" placeholder="SEO"
               @class(['form-control', 'is-invalid' => $errors->has('niche')]) maxlength="80" autocomplete="off">
        <datalist id="niche-list">
            @foreach ($niches as $niche)
                <option value="{{ $niche }}"></option>
            @endforeach
        </datalist>
        @error('niche') <div class="invalid-feedback">{{ $message }}</div> @enderror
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
        <select id="link_type" name="link_type" @class(['form-select', 'is-invalid' => $errors->has('link_type')])>
            <option value="">Not known</option>
            <option value="dofollow" @selected(old('link_type', $contact->link_type) === 'dofollow')>Dofollow</option>
            <option value="nofollow" @selected(old('link_type', $contact->link_type) === 'nofollow')>Nofollow</option>
        </select>
        @error('link_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-12">
        <span class="form-label d-block">Status</span>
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
</div>
