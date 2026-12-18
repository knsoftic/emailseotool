<?php

/*
| Webmail (Phase 5). The webmail opens a mailbox over IMAP and sends over SMTP
| (submission) on the mail server itself, logging in with the Dovecot master
| user from config/mailserver.php ("imap_master"): <mailbox>*<master user>.
|
| Certificates are checked, except on 127.0.0.1 / localhost: there the mail
| server's certificate is for mail.<domain>, and the connection never leaves
| the server.
*/

return [
    'imap' => [
        'host' => env('WEBMAIL_IMAP_HOST', '127.0.0.1'),
        'port' => (int) env('WEBMAIL_IMAP_PORT', 993),
        // ssl (993), starttls or none
        'encryption' => env('WEBMAIL_IMAP_ENCRYPTION', 'ssl'),
        'timeout' => (int) env('WEBMAIL_IMAP_TIMEOUT', 20),
    ],

    'smtp' => [
        'host' => env('WEBMAIL_SMTP_HOST', '127.0.0.1'),
        // 587 = submission with STARTTLS (the daily sending limit is enforced there).
        'port' => (int) env('WEBMAIL_SMTP_PORT', 587),
        'timeout' => (int) env('WEBMAIL_SMTP_TIMEOUT', 30),
    ],

    // Separator between mailbox and master user in the login (Dovecot auth_master_user_separator).
    'master_separator' => '*',

    'per_page' => (int) env('WEBMAIL_PER_PAGE', 25),

    // Messages shown per folder in "Starred" and in a search over all folders.
    'cross_folder_limit' => 200,

    'attachments' => [
        // Total size of all attachments of one email. The mail server accepts
        // messages up to 25 MB; attachments grow by about a third when encoded.
        'max_total_mb' => (int) env('WEBMAIL_ATTACHMENTS_MAX_MB', 18),
        'max_files' => 10,
        // Refused because mail providers block them (programs and scripts).
        'blocked_extensions' => [
            'exe', 'bat', 'cmd', 'com', 'cpl', 'scr', 'pif', 'msi', 'msp', 'jar', 'js', 'jse',
            'vbs', 'vbe', 'wsf', 'wsh', 'ps1', 'psm1', 'hta', 'lnk', 'reg', 'scf', 'dll', 'sys',
            'app', 'gadget', 'iso', 'img', 'vhd', 'vhdx',
        ],
    ],

    // Recipients (To + Cc + Bcc) of one email.
    'max_recipients' => 50,

    // How often the panel asks for new mail (seconds).
    'notify_interval' => 60,
];
