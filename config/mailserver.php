<?php

/*
| Mail server settings used by the admin panel (domains, mailboxes, DNS guide).
| Postfix and Dovecot are installed in Phase 4; they read the `domains` and
| `email_accounts` tables directly.
*/

return [

    // Hostname of the mail server, e.g. mail.hunario.com. Every domain's MX record
    // points here. Empty: each new domain gets "mail.<domain>" as its mail host.
    'hostname' => env('MAIL_SERVER_HOSTNAME'),

    // Public IPv4 address of the mail server (used for the SPF record, the A record
    // of the mail host and the PTR check).
    'ip' => env('MAIL_SERVER_IP'),

    // Set to true once Postfix + Dovecot are installed (Phase 4).
    'connected' => (bool) env('MAIL_SERVER_CONNECTED', false),

    // Where Dovecot stores mailboxes. Used for the "free disk space" figure.
    'vmail_path' => env('MAIL_SERVER_VMAIL_PATH', '/var/vmail'),

    // DKIM selector for newly added domains: <selector>._domainkey.<domain>
    'dkim_selector' => env('MAIL_SERVER_DKIM_SELECTOR', 'mail'),

    // Port used for the SSL check of the mail host (993 = IMAP over SSL).
    'ssl_check_port' => (int) env('MAIL_SERVER_SSL_CHECK_PORT', 993),

    // Defaults for new users and mailboxes (the admin can change them per user).
    'defaults' => [
        'user_storage_mb' => 2048,
        'user_daily_send_limit' => 100,
        'mailbox_quota_mb' => 1024,
    ],

    // Only needed on Windows/XAMPP when OpenSSL cannot find its config file
    // (DKIM key generation). Leave empty on Linux.
    'openssl_config' => env('OPENSSL_CONFIG_PATH'),

];
