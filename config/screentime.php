<?php

/*
| Screen time of students in the user panel (App\Services\ScreenTime and
| public/js/screen-time.js). Admins see it under Student Activity.
*/

return [

    // No mouse, keyboard, scroll or touch for this many seconds = idle
    // (the page is on screen, but nobody is moving).
    'idle_after_seconds' => (int) env('SCREEN_TIME_IDLE_AFTER', 15),

    // The browser reports the time every this many seconds on screen, and
    // when the page is hidden or closed.
    'report_every_seconds' => 30,

    // Older records are deleted by the scheduler (model:prune).
    'keep_days' => (int) env('SCREEN_TIME_KEEP_DAYS', 180),

];
