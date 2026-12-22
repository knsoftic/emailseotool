<?php

/*
| Emails the system sends to users (App\Notifications). They go out through
| the MAIL_* mailer, from MAIL_FROM_ADDRESS.
*/

return [

    // "New email" alerts: the user counts as away when no page of the panel
    // was on their screen for this many minutes.
    'away_after_minutes' => (int) env('NOTIFY_AWAY_AFTER_MINUTES', 10),

    // At most one "new email" alert per user in this many minutes; emails
    // that arrive in between are listed in the next one.
    'new_mail_gap_minutes' => (int) env('NOTIFY_NEW_MAIL_GAP_MINUTES', 30),

    // Reminder this many days before a plan ends.
    'plan_reminder_days' => 3,

    // Warning when a mailbox is this full (percent of its quota).
    'storage_warning_percent' => 90,

];
