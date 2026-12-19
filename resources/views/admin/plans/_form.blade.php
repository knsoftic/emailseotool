@php($noEnd = (bool) old('no_end', $plan->exists && $plan->duration_days === null))
<div class="row g-3">
    <div class="col-md-6">
        <label for="name" class="form-label">Plan name</label>
        <input id="name" type="text" name="name" value="{{ old('name', $plan->name) }}" maxlength="60" placeholder="e.g. Basic"
               @class(['form-control', 'is-invalid' => $errors->has('name')]) required autocomplete="off">
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-md-6">
        <label for="description" class="form-label">Note <span class="text-body-secondary">(optional)</span></label>
        <input id="description" type="text" name="description" value="{{ old('description', $plan->description) }}" maxlength="255" placeholder="e.g. For students starting out"
               @class(['form-control', 'is-invalid' => $errors->has('description')])>
        @error('description')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">A short line about who the plan is for.</div>
        @enderror
    </div>

    <div class="col-md-4">
        <label for="price" class="form-label">Price</label>
        <div class="input-group has-validation">
            <span class="input-group-text">{{ config('plans.currency') }}</span>
            <input id="price" type="number" name="price" min="0" step="1" value="{{ old('price', $plan->price) }}"
                   @class(['form-control', 'is-invalid' => $errors->has('price')])>
            @error('price') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="form-text">For the whole length below. 0 = free. Payments are not taken online.</div>
    </div>

    <div class="col-md-4">
        <label for="mailbox_limit" class="form-label">Mailboxes</label>
        <input id="mailbox_limit" type="number" name="mailbox_limit" min="1" step="1" value="{{ old('mailbox_limit', $plan->mailbox_limit) }}" placeholder="Unlimited"
               @class(['form-control', 'is-invalid' => $errors->has('mailbox_limit')])>
        @error('mailbox_limit')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">How many email addresses the user can have. Empty = no limit.</div>
        @enderror
    </div>

    <div class="col-md-4">
        <label for="contact_limit" class="form-label">Contacts</label>
        <input id="contact_limit" type="number" name="contact_limit" min="1" step="1" value="{{ old('contact_limit', $plan->contact_limit) }}" placeholder="Unlimited"
               @class(['form-control', 'is-invalid' => $errors->has('contact_limit')])>
        @error('contact_limit')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">Websites in the user's contact list. Empty = no limit.</div>
        @enderror
    </div>

    <div class="col-md-4">
        <label for="storage_limit_mb" class="form-label">Storage</label>
        <div class="input-group has-validation">
            <input id="storage_limit_mb" type="number" name="storage_limit_mb" min="10" step="1"
                   value="{{ old('storage_limit_mb', $plan->storage_limit_mb) }}"
                   @class(['form-control', 'is-invalid' => $errors->has('storage_limit_mb')]) required>
            <span class="input-group-text">MB</span>
            @error('storage_limit_mb') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="form-text">Shared by all the user's mailboxes. 1024 MB = 1 GB.</div>
    </div>

    <div class="col-md-4">
        <label for="daily_send_limit" class="form-label">Daily sending limit</label>
        <div class="input-group has-validation">
            <input id="daily_send_limit" type="number" name="daily_send_limit" min="0" step="1"
                   value="{{ old('daily_send_limit', $plan->daily_send_limit) }}"
                   @class(['form-control', 'is-invalid' => $errors->has('daily_send_limit')]) required>
            <span class="input-group-text">emails/day</span>
            @error('daily_send_limit') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    </div>

    <div class="col-md-4">
        <label for="duration_days" class="form-label">Length</label>
        <div class="input-group has-validation">
            <input id="duration_days" type="number" name="duration_days" min="1" max="{{ \App\Models\Plan::MAX_DAYS }}" step="1"
                   value="{{ old('duration_days', $plan->duration_days) }}" data-plan-days @disabled($noEnd)
                   @class(['form-control', 'is-invalid' => $errors->has('duration_days')]) @required(! $noEnd)>
            <span class="input-group-text">days</span>
            @error('duration_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <input type="hidden" name="no_end" value="0">
        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" id="no_end" name="no_end" value="1" data-plan-no-end @checked($noEnd)>
            <label class="form-check-label" for="no_end">No end date</label>
        </div>
    </div>

    <div class="col-12">
        <input type="hidden" name="is_default" value="0">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="is_default" name="is_default" value="1" @checked(old('is_default', $plan->is_default))>
            <label class="form-check-label" for="is_default">Default plan: every new user gets it</label>
            <div class="form-text">Only one plan can be the default; ticking it here takes it off the other one.</div>
        </div>
    </div>

    @if ($plan->exists && $plan->users_count > 0)
        <div class="col-12">
            <input type="hidden" name="apply_to_users" value="0">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="apply_to_users" name="apply_to_users" value="1" @checked(old('apply_to_users'))>
                <label class="form-check-label" for="apply_to_users">
                    Also give the new limits (storage, sending, mailboxes, contacts) to the {{ $plan->users_count }} {{ \Illuminate\Support\Str::plural('user', $plan->users_count) }} on this plan
                </label>
                <div class="form-text">Their end dates stay the same. A new length counts the next time the plan is given or renewed.</div>
            </div>
        </div>
    @endif
</div>

<hr class="my-4">

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">{{ $plan->exists ? 'Save plan' : 'Create plan' }}</button>
    <a href="{{ route('admin.plans.index') }}" class="btn btn-outline-secondary">Cancel</a>
</div>

<script>
    (() => {
        const box = document.querySelector('[data-plan-no-end]');
        const days = document.querySelector('[data-plan-days]');
        if (!box || !days) return;
        box.addEventListener('change', () => {
            days.disabled = box.checked;
            days.required = !box.checked;
        });
    })();
</script>
