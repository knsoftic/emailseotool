@unless (config('mailserver.connected'))
    <div class="alert alert-warning d-flex gap-2">
        <i class="bi bi-hdd-network"></i>
        <div>
            Mailboxes are saved with a secure password hash, quota and IMAP/SMTP access. They start receiving and sending
            mail once the mail server (Postfix + Dovecot) is connected: it reads these mailboxes directly from the database.
            See <a href="{{ route('admin.mail-server.index') }}">Mail Server</a>.
        </div>
    </div>
@endunless
