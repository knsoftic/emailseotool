{{--
    Bell in the top bar: unread emails (filled by public/js/webmail.js), when
    new mail is emailed to the login address (saved by
    public/js/notification-bell.js) and the bell/desktop alerts of this
    browser (public/js/mail-alerts.js).
--}}
@php($newMailMode = $user->newMailMode())
<div class="dropdown notify-bell">
    <button type="button" class="btn-icon position-relative" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications" title="Notifications">
        <i class="bi bi-bell"></i>
        <span class="notify-bell-count" data-mail-unread hidden></span>
    </button>
    <div class="dropdown-menu dropdown-menu-end shadow notify-menu p-0">
        <div class="notify-menu-head">
            <strong>Notifications</strong>
            <a href="{{ route('mail.start') }}" class="small">Open webmail</a>
        </div>

        <div class="notify-list" data-bell-list>
            <div class="notify-empty">No new emails.</div>
        </div>

        <form method="POST" action="{{ route('profile.new-mail-mode') }}" class="notify-section" data-bell-mode>
            @csrf
            @method('PATCH')
            <div class="notify-section-title"><i class="bi bi-envelope-arrow-up me-1"></i> Email me about new mail</div>
            <div class="small text-body-secondary mb-2 text-truncate">To {{ $user->email }}</div>
            @foreach (\App\Models\UserSetting::NEW_MAIL_MODES as $value => $label)
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="new_mail_mode" id="bell-mode-{{ $value }}" value="{{ $value }}" @checked($newMailMode === $value)>
                    <label class="form-check-label" for="bell-mode-{{ $value }}">{{ $label }}</label>
                </div>
            @endforeach
            @if ($user->loginEmailIsOwnMailbox())
                <div class="small text-warning-emphasis mt-2">Your login email is one of your mailboxes here, so these emails are not sent. Use a personal address (such as Gmail) as your login email.</div>
            @endif
            <div class="d-flex align-items-center gap-2 mt-2">
                <button type="submit" class="btn btn-sm btn-primary" data-bell-save>Save</button>
                <span class="small text-body-secondary" data-bell-saved aria-live="polite"></span>
            </div>
        </form>

        <div class="notify-section" data-mail-alerts>
            <div class="notify-section-title"><i class="bi bi-bell me-1"></i> In this browser</div>
            <p class="small text-body-secondary mb-2" data-alert-status></p>
            <button type="button" class="btn btn-sm btn-outline-primary mb-2" data-alert-allow hidden>Allow desktop notifications</button>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="bell-alert-sound" data-alert-sound>
                <label class="form-check-label" for="bell-alert-sound">Ring a bell</label>
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="bell-alert-desktop" data-alert-desktop>
                <label class="form-check-label" for="bell-alert-desktop">Desktop notification</label>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-alert-test><i class="bi bi-bell me-1"></i>Test</button>
            <span class="small ms-2 text-body-secondary" aria-live="polite"></span>
        </div>

        <a class="notify-menu-foot" href="{{ route('profile.edit') }}#email-notifications">All notification settings <i class="bi bi-arrow-right"></i></a>
    </div>
</div>
