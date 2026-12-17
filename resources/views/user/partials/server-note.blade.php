@unless (config('mailserver.connected'))
    <div class="alert alert-info d-flex gap-2">
        <i class="bi bi-info-circle"></i>
        <div>Your mailboxes are set up. Sending and receiving email starts as soon as the mail server goes live.</div>
    </div>
@endunless
