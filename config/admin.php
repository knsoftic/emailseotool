<?php

/*
| Default admin account, created by `php artisan db:seed`.
| Set these in your .env file.
*/

return [
    'name' => env('ADMIN_NAME', 'Admin'),
    'email' => env('ADMIN_EMAIL', 'admin@example.com'),
    'password' => env('ADMIN_PASSWORD'),
];
