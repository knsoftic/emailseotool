@extends('layouts.user')

@section('title', 'Profile & Settings')

@use('App\Support\Format')

@section('content')
    <div class="page-header">
        <div class="d-flex align-items-center gap-3">
            <x-avatar :name="$user->name" size="lg" />
            <div>
                <h1>{{ $user->name }}</h1>
                <p>{{ '@'.$user->username }} · Member since {{ $user->localTime($user->created_at)->format('d M Y') }}</p>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card mb-3">
                <div class="card-header">Profile</div>
                <div class="card-body p-4">
                    <form method="POST" action="{{ route('profile.update') }}">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="name" class="form-label">Full name</label>
                                <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required
                                       @class(['form-control', 'is-invalid' => $errors->has('name')])>
                                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label for="username" class="form-label">Username</label>
                                <input id="username" type="text" class="form-control" value="{{ $user->username }}" disabled>
                                <div class="form-text">Set by your administrator.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="form-label">Login email</label>
                                <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required
                                       @class(['form-control', 'is-invalid' => $errors->has('email')])>
                                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                <div class="form-text">
                                    @if ($user->hasVerifiedEmail())
                                        <i class="bi bi-patch-check-fill text-success"></i> Confirmed. Password links and alerts go here.
                                    @else
                                        Password links and alerts go here.
                                    @endif
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="phone" class="form-label">Phone number <span class="text-body-secondary">(optional)</span></label>
                                <input id="phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" placeholder="+92 300 1234567"
                                       @class(['form-control', 'is-invalid' => $errors->has('phone')])>
                                @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label for="current_password" class="form-label">Current password</label>
                                <input id="current_password" type="password" name="current_password" autocomplete="current-password"
                                       @class(['form-control', 'is-invalid' => $errors->has('current_password')])>
                                @error('current_password')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @else
                                    <div class="form-text">Only needed when you change your login email.</div>
                                @enderror
                            </div>
                        </div>

                        <hr class="my-4">
                        <button type="submit" class="btn btn-primary">Save profile</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">Preferences</div>
                <div class="card-body p-4">
                    <form method="POST" action="{{ route('profile.settings') }}">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="theme" class="form-label">Theme</label>
                                <select id="theme" name="theme" @class(['form-select', 'is-invalid' => $errors->has('theme')])>
                                    @foreach ($themes as $value => $label)
                                        <option value="{{ $value }}" @selected(old('theme', $settings->theme) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('theme') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                <div class="form-text">Saved to your account, so it applies on every device.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="timezone" class="form-label">Timezone</label>
                                <select id="timezone" name="timezone" @class(['form-select', 'is-invalid' => $errors->has('timezone')])>
                                    @foreach ($timezones as $zone)
                                        <option value="{{ $zone }}" @selected(old('timezone', $settings->timezoneName()) === $zone)>{{ str_replace('_', ' ', $zone) }}</option>
                                    @endforeach
                                </select>
                                @error('timezone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                <div class="form-text">Dates in your panel are shown in this timezone. Now: {{ now($settings->timezoneName())->format('H:i') }}.</div>
                            </div>
                        </div>

                        <hr class="my-4">
                        <button type="submit" class="btn btn-primary">Save preferences</button>
                    </form>

                    @if ($settings->guide_hidden)
                        <form method="POST" action="{{ route('profile.guide') }}" class="mt-3 pt-3 border-top d-flex flex-wrap align-items-center gap-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="hidden" value="0">
                            <span class="small text-body-secondary me-auto">The getting-started list is hidden on your dashboard.</span>
                            <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-signpost-split me-1"></i> Show it again</button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="card mt-3" id="email-notifications">
                <div class="card-header"><i class="bi bi-envelope-paper me-1"></i> Email notifications</div>
                <div class="card-body">
                    <p class="small text-body-secondary">Sent to your login email, <strong>{{ $user->email }}</strong>.</p>
                    <form method="POST" action="{{ route('profile.notifications') }}">
                        @csrf
                        @method('PUT')
                        @php($newMailMode = $user->newMailMode())
                        <fieldset class="mb-3">
                            <legend class="form-label fs-6 fw-semibold mb-1">New emails in my mailboxes</legend>
                            @foreach ([
                                'instant' => 'Within about a minute of each new email, also while you are in the panel.',
                                'away' => 'Only when you have not had the panel open for '.config('notify.away_after_minutes').' minutes. At most one email every '.config('notify.new_mail_gap_minutes').' minutes, listing what came in.',
                                'off' => 'No emails about new mail.',
                            ] as $value => $help)
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="new_mail_mode" value="{{ $value }}" id="new-mail-{{ $value }}" @checked($newMailMode === $value)>
                                    <label class="form-check-label" for="new-mail-{{ $value }}">{{ \App\Models\UserSetting::NEW_MAIL_MODES[$value] }}</label>
                                    <div class="form-text mt-0">{{ $help }}</div>
                                </div>
                            @endforeach
                        </fieldset>
                        @foreach ([
                            'notify_campaigns' => ['Campaign finished', 'When a campaign has sent all its emails, with the numbers.'],
                            'notify_account' => ['Plan and storage reminders', 'A few days before your account ends, when it has ended, and when a mailbox is almost full.'],
                        ] as $field => [$label, $help])
                            <div class="form-check form-switch mb-2">
                                <input type="hidden" name="{{ $field }}" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" name="{{ $field }}" value="1" id="{{ $field }}" @checked($user->wantsEmail(substr($field, 7)))>
                                <label class="form-check-label" for="{{ $field }}">{{ $label }}</label>
                                <div class="form-text mt-0">{{ $help }}</div>
                            </div>
                        @endforeach
                        @if ($user->loginEmailIsOwnMailbox())
                            <div class="alert alert-info small mt-2 mb-0">Your login email is one of your own mailboxes here, so emails about new mail are not sent: it would only arrive in the same inbox. Use a personal address (such as Gmail) as your login email to get it.</div>
                        @endif
                        <p class="small text-body-secondary mt-2 mb-3">Security emails (password changed, new sign-in, two-factor login) are always sent.</p>
                        <button type="submit" class="btn btn-primary">Save email choices</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card">
                <div class="card-header">Set by your administrator</div>
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-6 fw-normal text-body-secondary">Account status</dt>
                        <dd class="col-6"><x-status-badge :status="$user->status()" /></dd>
                        @if ($user->plan)
                            <dt class="col-6 fw-normal text-body-secondary">Plan</dt>
                            <dd class="col-6">{{ $user->plan->name }} <span class="text-body-secondary">· {{ $user->plan->priceLabel() }}</span></dd>
                        @endif
                        <dt class="col-6 fw-normal text-body-secondary">Storage limit</dt>
                        <dd class="col-6">{{ Format::megabytes($user->storage_limit_mb) }}</dd>
                        <dt class="col-6 fw-normal text-body-secondary">Daily sending limit</dt>
                        <dd class="col-6">{{ number_format($user->daily_send_limit) }} emails</dd>
                        <dt class="col-6 fw-normal text-body-secondary">Mailboxes</dt>
                        <dd class="col-6">{{ $user->emailAccounts()->count() }} of {{ $user->mailbox_limit === null ? 'unlimited' : number_format($user->mailbox_limit) }}</dd>
                        <dt class="col-6 fw-normal text-body-secondary">Contacts</dt>
                        <dd class="col-6">{{ number_format($user->contacts()->count()) }} of {{ $user->contact_limit === null ? 'unlimited' : number_format($user->contact_limit) }}</dd>
                        <dt class="col-6 fw-normal text-body-secondary">Account expiry</dt>
                        <dd class="col-6">{{ $user->expires_at ? $user->expires_at->format('d M Y') : 'Never' }}</dd>
                        <dt class="col-6 fw-normal text-body-secondary">Previous login</dt>
                        <dd class="col-6 mb-0">@include('user.partials.previous-login')</dd>
                    </dl>
                </div>
                <div class="card-footer bg-transparent small">
                    <a href="{{ route('password.edit') }}"><i class="bi bi-shield-lock"></i> Change your login password</a>
                </div>
            </div>

            <div class="card mt-3" data-mail-alerts>
                <div class="card-header"><i class="bi bi-bell me-1"></i> New email alerts</div>
                <div class="card-body small">
                    <p class="mb-2">When a new email comes in and you are away (this tab is in the background, another window is in front, or no mouse or keyboard for a minute), this browser can ring a bell and show a desktop notification. The panel must be open in a tab.</p>
                    <p class="text-body-secondary mb-2" data-alert-status></p>
                    <button type="button" class="btn btn-sm btn-primary mb-2" data-alert-allow hidden>Allow desktop notifications</button>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="alert-sound" data-alert-sound>
                        <label class="form-check-label" for="alert-sound">Ring a bell</label>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="alert-desktop" data-alert-desktop>
                        <label class="form-check-label" for="alert-desktop">Show a desktop notification</label>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-alert-test><i class="bi bi-bell me-1"></i>Test</button>
                    <span class="ms-2 text-body-secondary" aria-live="polite"></span>
                    <div class="form-text mt-2">Saved in this browser only.</div>
                </div>
            </div>

        </div>
    </div>
@endsection
