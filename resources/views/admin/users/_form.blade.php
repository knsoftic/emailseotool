<h2 class="h6 text-body-secondary text-uppercase small fw-semibold mb-3">Profile</h2>
<div class="row g-3">
    <div class="col-md-6">
        <label for="name" class="form-label">Full name</label>
        <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}"
               @class(['form-control', 'is-invalid' => $errors->has('name')]) required>
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-md-6">
        <label for="username" class="form-label">Username</label>
        <input id="username" type="text" name="username" value="{{ old('username', $user->username) }}" placeholder="usman"
               @class(['form-control', 'is-invalid' => $errors->has('username')]) required autocomplete="off">
        @error('username')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">Lowercase. Suggested as the mailbox name (usman@yourdomain).</div>
        @enderror
    </div>

    <div class="col-md-6">
        <label for="email" class="form-label">Email (login)</label>
        <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}"
               @class(['form-control', 'is-invalid' => $errors->has('email')]) required>
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-md-6">
        <label for="phone" class="form-label">Phone number <span class="text-body-secondary">(optional)</span></label>
        <input id="phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" placeholder="+92 300 1234567"
               @class(['form-control', 'is-invalid' => $errors->has('phone')])>
        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-md-6">
        <label for="password" class="form-label">Password <span class="text-body-secondary">(optional)</span></label>
        <input id="password" type="password" name="password" autocomplete="new-password"
               @class(['form-control', 'is-invalid' => $errors->has('password')])>
        @error('password')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">{{ $user->exists ? 'Leave blank to keep the current password.' : 'Leave blank: with the welcome email below, the user chooses their own password.' }}</div>
        @enderror
    </div>

    <div class="col-md-6">
        <label for="password_confirmation" class="form-label">Confirm password</label>
        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
    </div>

    @unless ($user->exists)
        <div class="col-12">
            <div class="form-check">
                <input type="hidden" name="send_welcome" value="0">
                <input class="form-check-input" type="checkbox" name="send_welcome" value="1" id="send_welcome" @checked(old('send_welcome', '1') === '1')>
                <label class="form-check-label" for="send_welcome">Email the login details to the user</label>
                <div class="form-text mt-0">A welcome email to the address above, with their username and a link to set their own password (works 3 days). No password is ever sent by email.</div>
            </div>
        </div>
    @endunless
</div>

<h2 class="h6 text-body-secondary text-uppercase small fw-semibold mt-4 mb-3">Limits &amp; status</h2>
<div class="row g-3">
    @if (! $user->exists && isset($plans) && $plans->isNotEmpty())
        <div class="col-md-8">
            <label for="plan_id" class="form-label">Plan</label>
            <select id="plan_id" name="plan_id" data-plan-select @class(['form-select', 'is-invalid' => $errors->has('plan_id')])>
                <option value="">No plan: set the limits below by hand</option>
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}" @selected((string) old('plan_id', $defaultPlanId ?? '') === (string) $plan->id)
                            data-storage="{{ $plan->storage_limit_mb }}" data-daily="{{ $plan->daily_send_limit }}"
                            data-mailboxes="{{ $plan->mailbox_limit }}" data-contacts="{{ $plan->contact_limit }}"
                            data-ends="{{ $plan->endsAt(now())?->format('Y-m-d') }}">
                        {{ $plan->name }}{{ $plan->is_default ? ' (default)' : '' }} · {{ $plan->summary() }}
                    </option>
                @endforeach
            </select>
            @error('plan_id')
                <div class="invalid-feedback">{{ $message }}</div>
            @else
                <div class="form-text">{{ ($defaultPlanId ?? null) ? 'New users get the default plan.' : '' }} The plan's limits and end date are used. Change or renew the plan later on the user's page.</div>
            @enderror
        </div>
    @endif

    <div class="col-md-4">
        <label for="storage_limit_mb" class="form-label">Storage limit</label>
        <div class="input-group has-validation">
            <input id="storage_limit_mb" type="number" name="storage_limit_mb" min="10" step="1"
                   value="{{ old('storage_limit_mb', $user->storage_limit_mb) }}"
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
                   value="{{ old('daily_send_limit', $user->daily_send_limit) }}"
                   @class(['form-control', 'is-invalid' => $errors->has('daily_send_limit')]) required>
            <span class="input-group-text">emails/day</span>
            @error('daily_send_limit') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    </div>

    <div class="col-md-4">
        <label for="expires_at" class="form-label">Account expiry <span class="text-body-secondary">(optional)</span></label>
        <input id="expires_at" type="date" name="expires_at" value="{{ old('expires_at', $user->expires_at?->format('Y-m-d')) }}"
               @class(['form-control', 'is-invalid' => $errors->has('expires_at')])>
        @error('expires_at')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">After this day the user cannot log in. Empty = never.</div>
        @enderror
    </div>

    <div class="col-md-4">
        <label for="mailbox_limit" class="form-label">Mailboxes</label>
        <input id="mailbox_limit" type="number" name="mailbox_limit" min="1" step="1" placeholder="Unlimited"
               value="{{ old('mailbox_limit', $user->mailbox_limit) }}"
               @class(['form-control', 'is-invalid' => $errors->has('mailbox_limit')])>
        @error('mailbox_limit')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">Most email addresses this user can have. Empty = no limit.</div>
        @enderror
    </div>

    <div class="col-md-4">
        <label for="contact_limit" class="form-label">Contacts</label>
        <input id="contact_limit" type="number" name="contact_limit" min="1" step="1" placeholder="Unlimited"
               value="{{ old('contact_limit', $user->contact_limit) }}"
               @class(['form-control', 'is-invalid' => $errors->has('contact_limit')])>
        @error('contact_limit')
            <div class="invalid-feedback">{{ $message }}</div>
        @else
            <div class="form-text">Most websites in the contact list. Empty = no limit.</div>
        @enderror
    </div>

    <div class="col-12">
        <input type="hidden" name="is_active" value="0">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                   @checked(old('is_active', $user->is_active))>
            <label class="form-check-label" for="is_active">Active — the user can log in (off = suspended)</label>
        </div>
    </div>
</div>

@if ($user->exists && $user->plan)
    <p class="small text-body-secondary mt-3 mb-0">
        <i class="bi bi-box-seam me-1"></i>
        On the plan "{{ $user->plan->name }}". Limits changed here stay with this user only; to change the plan, use "Plan" on the user's page.
    </p>
@endif

<hr class="my-4">

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">{{ $user->exists ? 'Save changes' : 'Create user' }}</button>
    <a href="{{ $user->exists ? route('admin.users.show', $user) : route('admin.users.index') }}" class="btn btn-outline-secondary">Cancel</a>
</div>

@if (! $user->exists && isset($plans) && $plans->isNotEmpty())
    <script>
        (() => {
            const select = document.querySelector('[data-plan-select]');
            const fields = {
                storage: document.getElementById('storage_limit_mb'),
                daily: document.getElementById('daily_send_limit'),
                mailboxes: document.getElementById('mailbox_limit'),
                contacts: document.getElementById('contact_limit'),
                ends: document.getElementById('expires_at'),
            };
            const sync = () => {
                const option = select.selectedOptions[0];
                const onPlan = select.value !== '';
                for (const [key, field] of Object.entries(fields)) {
                    if (!field) continue;
                    if (onPlan) field.value = option.dataset[key] || '';
                    field.readOnly = onPlan;
                }
            };
            select.addEventListener('change', sync);
            sync();
        })();
    </script>
@endif
