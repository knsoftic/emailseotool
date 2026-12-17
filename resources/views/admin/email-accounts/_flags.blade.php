{{-- Expects: $account --}}
<div class="col-12">
    <div class="d-flex flex-column gap-2">
        @foreach ([
            'is_active' => 'Enabled — the mailbox can log in, send and receive',
            'imap_enabled' => 'IMAP access — read mail in the webmail or in apps like Outlook and phone mail',
            'smtp_enabled' => 'SMTP access — send mail',
        ] as $field => $label)
            <input type="hidden" name="{{ $field }}" value="0">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="{{ $field }}" name="{{ $field }}" value="1"
                       @checked(old($field, $account->{$field}))>
                <label class="form-check-label" for="{{ $field }}">{{ $label }}</label>
            </div>
        @endforeach
    </div>
</div>
