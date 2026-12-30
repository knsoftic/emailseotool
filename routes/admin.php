<?php

use App\Http\Controllers\Admin\AccountRequestController;
use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\BetaFeatureController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DomainController;
use App\Http\Controllers\Admin\EmailAccountController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\MailQueueController;
use App\Http\Controllers\Admin\MailServerController;
use App\Http\Controllers\Admin\NicheController;
use App\Http\Controllers\Admin\PasswordController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\RapidApiProviderController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\ScreenTimeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserMarketingController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorSettingsController;
use Illuminate\Support\Facades\Route;

/*
| Admin panel (guard "admin"). Mounted at /admin with route names "admin.*"
| in bootstrap/app.php.
*/

Route::middleware('guest:admin')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

    // Second step when two-factor login is on.
    Route::get('/two-factor', [TwoFactorChallengeController::class, 'createAdmin'])->name('two-factor.challenge');
    Route::post('/two-factor', [TwoFactorChallengeController::class, 'storeAdmin'])->middleware('throttle:two-factor');
});

Route::middleware(['auth:admin', 'active:admin'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

    Route::prefix('/two-factor-login')->name('two-factor.')->controller(TwoFactorSettingsController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'start')->name('start');
        Route::post('/confirm', 'confirm')->middleware('throttle:10,1,admin.two-factor.confirm:')->name('confirm');
        Route::post('/cancel', 'cancel')->name('cancel');
        Route::post('/recovery-codes', 'recoveryCodes')->middleware('throttle:10,1,admin.two-factor.recovery-codes:')->name('recovery-codes');
        Route::delete('/', 'disable')->middleware('throttle:10,1,admin.two-factor.disable:')->name('disable');
    });
    Route::delete('users/{user}/two-factor', [UserController::class, 'disableTwoFactor'])->name('users.two-factor.disable');

    // Users
    Route::patch('users/{user}/status', [UserController::class, 'toggleStatus'])->name('users.status');
    Route::resource('roles', RoleController::class)->except('show');
    Route::patch('users/{user}/role', [UserController::class, 'updateRole'])->name('users.role');
    Route::patch('users/{user}/requester', [UserController::class, 'updateRequester'])->name('users.requester');
    Route::put('users/{user}/requester-domains', [UserController::class, 'updateRequesterDomains'])->name('users.requester-domains');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::post('users/{user}/password-link', [UserController::class, 'sendPasswordLink'])->middleware('throttle:10,1,admin.users.password-link:')->name('users.password-link');
    Route::post('users/{user}/confirm-email', [UserController::class, 'confirmEmail'])->name('users.confirm-email');
    Route::post('users/{user}/login-as', [ImpersonationController::class, 'store'])->name('users.login-as');
    Route::post('users/{user}/plan', [UserController::class, 'givePlan'])->name('users.plan');

    // Subscription plans (Phase 7)
    Route::resource('plans', PlanController::class)->except('show');

    // Student activity and each student's outreach data (read-only)
    Route::get('activity', ActivityController::class)->name('activity.index');
    Route::get('activity/{user}/screen-time', ScreenTimeController::class)->name('activity.screen-time');
    Route::resource('niches', NicheController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('users/{user}/contacts', [UserMarketingController::class, 'contacts'])->name('users.contacts');
    Route::get('users/{user}/templates', [UserMarketingController::class, 'templates'])->name('users.templates');
    Route::get('users/{user}/templates/{template}', [UserMarketingController::class, 'template'])
        ->whereNumber('template')->name('users.templates.show');
    Route::get('users/{user}/templates/{template}/preview', [UserMarketingController::class, 'preview'])
        ->whereNumber('template')->name('users.templates.preview');
    Route::resource('users', UserController::class);

    // Domains
    Route::post('domains/{domain}/check', [DomainController::class, 'check'])->name('domains.check');

    Route::get('mail-server', [MailServerController::class, 'index'])->name('mail-server.index');

    // Emails waiting to go out, port 25 and the sending speed
    Route::get('mail-queue', [MailQueueController::class, 'index'])->name('mail-queue.index');
    Route::get('mail-queue/live', [MailQueueController::class, 'live'])->name('mail-queue.live');
    Route::put('mail-queue', [MailQueueController::class, 'update'])->name('mail-queue.update');
    Route::post('mail-queue/check', [MailQueueController::class, 'check'])->middleware('throttle:10,1,admin.mail-queue.check:')->name('mail-queue.check');
    Route::post('mail-queue/restart', [MailQueueController::class, 'restart'])->middleware('throttle:5,1,admin.mail-queue.restart:')->name('mail-queue.restart');

    Route::resource('domains', DomainController::class);

    // New users asked for by teachers: approve (creates user + mailbox) or reject
    Route::get('account-requests', [AccountRequestController::class, 'index'])->name('account-requests.index');
    Route::get('account-requests/{accountRequest}', [AccountRequestController::class, 'show'])->whereNumber('accountRequest')->name('account-requests.show');
    Route::post('account-requests/{accountRequest}/approve', [AccountRequestController::class, 'approve'])->whereNumber('accountRequest')->name('account-requests.approve');
    Route::post('account-requests/{accountRequest}/reject', [AccountRequestController::class, 'reject'])->whereNumber('accountRequest')->name('account-requests.reject');

    // Beta features: beta testers, beta or public, and the domain authority checker's API keys
    Route::get('beta-features', [BetaFeatureController::class, 'index'])->name('beta-features.index');
    Route::get('beta-features/api-list', [BetaFeatureController::class, 'apiList'])->name('beta-features.api-list');
    Route::patch('beta-features/{feature}', [BetaFeatureController::class, 'update'])->where('feature', '[a-z0-9-]+')->name('beta-features.update');
    Route::post('beta-features/testers', [BetaFeatureController::class, 'addTester'])->name('beta-features.testers.store');
    Route::delete('beta-features/testers/{user}', [BetaFeatureController::class, 'removeTester'])->name('beta-features.testers.destroy');
    Route::put('beta-features/keys', [BetaFeatureController::class, 'saveKeys'])->name('beta-features.keys');
    Route::post('beta-features/keys/test', [BetaFeatureController::class, 'testKeys'])->middleware('throttle:5,1,admin.beta-features.test:')->name('beta-features.keys.test');
    Route::post('beta-features/rapidapi', [RapidApiProviderController::class, 'store'])->name('beta-features.rapidapi.store');
    Route::patch('beta-features/rapidapi/{provider}', [RapidApiProviderController::class, 'update'])->name('beta-features.rapidapi.update');
    Route::delete('beta-features/rapidapi/{provider}', [RapidApiProviderController::class, 'destroy'])->name('beta-features.rapidapi.destroy');
    Route::post('beta-features/rapidapi/{provider}/resume', [RapidApiProviderController::class, 'resume'])->name('beta-features.rapidapi.resume');
    Route::post('beta-features/rapidapi/{provider}/test', [RapidApiProviderController::class, 'test'])->middleware('throttle:10,1,admin.rapidapi.test:')->name('beta-features.rapidapi.test');
    Route::patch('users/{user}/beta', [UserController::class, 'toggleBeta'])->name('users.beta');

    // Email accounts (mailboxes)
    Route::patch('email-accounts/{email_account}/toggle', [EmailAccountController::class, 'toggle'])->name('email-accounts.toggle');
    Route::post('email-accounts/{email_account}/reset-password', [EmailAccountController::class, 'resetPassword'])->name('email-accounts.reset-password');
    Route::resource('email-accounts', EmailAccountController::class)->except('show');
});
