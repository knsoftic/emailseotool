<?php

/*
| Mail server settings. Postfix and Dovecot read the `domains` and `email_accounts`
| tables directly (see deploy/mailserver-install.sh).
*/

return [

    // Hostname of the mail server, e.g. mail.hunario.com. Every domain's MX record
    // points here. Empty: each new domain gets "mail.<domain>" as its mail host.
    'hostname' => env('MAIL_SERVER_HOSTNAME'),

    // Public IPv4 address of the mail server (used for the SPF record, the A record
    // of the mail host and the PTR check).
    'ip' => env('MAIL_SERVER_IP'),

    // Set to true by the mail server install script once Postfix + Dovecot run.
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

    /*
    | The live mail server. deploy/mailserver-install.sh writes these to .env.
    */

    // Copy of the Postfix log (written by rsyslog) that `mail:import-log` reads
    // every minute to fill email_logs with the real delivery results.
    'log_file' => env('MAIL_LOG_FILE'),

    // Folder where `mail:sync-dkim` writes each domain's DKIM private key for Rspamd,
    // which signs outgoing mail with it: <folder>/<domain>.<selector>.key
    'dkim_key_path' => env('MAIL_DKIM_KEY_PATH'),

    // Dovecot's doveadm HTTP API (localhost only): mailbox sizes, inbox counts,
    // and removing the mail of a deleted mailbox.
    'doveadm' => [
        'url' => env('DOVEADM_API_URL'),
        'key' => env('DOVEADM_API_KEY'),
        'timeout' => (int) env('DOVEADM_API_TIMEOUT', 10),
    ],

    // Dovecot master user: lets the webmail (Phase 5) open a mailbox over IMAP
    // without knowing the mailbox password.
    'imap_master' => [
        'user' => env('MAIL_IMAP_MASTER_USER'),
        'password' => env('MAIL_IMAP_MASTER_PASSWORD'),
    ],

    // Admin > Email Queue. deploy/mail-queue-agent.py (root, every minute) writes
    // status.json here and reads the speed the admin chose from wanted.json.
    'queue' => [
        'path' => storage_path('app/private/mail-queue'),
        // Emails a minute the hosting provider allows (Hostinger VPS: 5). The agent
        // has the same limit.
        'max_per_minute' => 5,
    ],

    // Ports the mail server answers on (shown to users, checked on the status page).
    'ports' => [
        'smtp' => 25,
        'submission' => 587,
        'submissions' => 465,
        'imaps' => 993,
    ],

];
