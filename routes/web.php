<?php

use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\User\Auth\LoginController;
use App\Http\Controllers\User\DashboardController;
use App\Http\Controllers\User\EmailAccountController;
use App\Http\Controllers\User\PasswordController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\StorageController;
use Illuminate\Support\Facades\Route;

/*
| User panel (guard "web"). The admin panel lives in routes/admin.php under /admin.
| No public registration: users are created by an admin.
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // An admin who used "Login as user" goes back to the admin panel.
    Route::post('/back-to-admin', [ImpersonationController::class, 'destroy'])->name('impersonation.leave');

    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

    // Own mailboxes only (others return 404)
    Route::get('/email-accounts', [EmailAccountController::class, 'index'])->name('email-accounts.index');
    Route::get('/email-accounts/{emailAccount}', [EmailAccountController::class, 'show'])
        ->whereNumber('emailAccount')->name('email-accounts.show');
    Route::put('/email-accounts/{emailAccount}/password', [EmailAccountController::class, 'updatePassword'])
        ->whereNumber('emailAccount')->middleware('throttle:10,1')->name('email-accounts.password');

    Route::get('/storage', StorageController::class)->name('storage');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/settings', [ProfileController::class, 'updateSettings'])->name('profile.settings');
    Route::patch('/profile/theme', [ProfileController::class, 'updateTheme'])->name('profile.theme');
});
