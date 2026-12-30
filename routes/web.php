<?php

use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorSettingsController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Controllers\User\AccountRequestController;
use App\Http\Controllers\User\Auth\EmailVerificationController;
use App\Http\Controllers\User\Auth\LoginController;
use App\Http\Controllers\User\Auth\PasswordResetController;
use App\Http\Controllers\User\ComposeController;
use App\Http\Controllers\User\DashboardController;
use App\Http\Controllers\User\EmailAccountController;
use App\Http\Controllers\User\Marketing\CampaignController;
use App\Http\Controllers\User\Marketing\ContactController;
use App\Http\Controllers\User\Marketing\ContactImportController;
use App\Http\Controllers\User\Marketing\EmailTemplateController;
use App\Http\Controllers\User\Marketing\SavedAudienceController;
use App\Http\Controllers\User\MyUserDataController;
use App\Http\Controllers\User\MyUserMailController;
use App\Http\Controllers\User\MyUsersController;
use App\Http\Controllers\User\PasswordController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\ScreenTimeController;
use App\Http\Controllers\User\SearchController;
use App\Http\Controllers\User\Seo\DomainMetricsController;
use App\Http\Controllers\User\StorageController;
use App\Http\Controllers\User\WebmailController;
use App\Http\Controllers\User\WebmailFolderController;
use App\Support\Features;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

/*
| User panel (guard "web"). The admin panel lives in routes/admin.php under /admin.
| No public registration: users are created by an admin.
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

    // Second step when two-factor login is on.
    Route::get('/two-factor', [TwoFactorChallengeController::class, 'createUser'])->name('two-factor.challenge');
    Route::post('/two-factor', [TwoFactorChallengeController::class, 'storeUser'])->middleware('throttle:two-factor');

    // Forgot password, and the "set your password" link of the welcome email.
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1,password.email:')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1,password.store:')->name('password.store');
});

// Link of the "confirm your email" email: signed, works without logging in.
Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->whereNumber('id')->middleware(['signed', 'throttle:6,1,verification.verify:'])->name('verification.verify');

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // An admin who used "Login as user" goes back to the admin panel.
    Route::post('/back-to-admin', [ImpersonationController::class, 'destroy'])->name('impersonation.leave');

    // Until the login email is confirmed (App\Http\Middleware\EnsureEmailIsConfirmed).
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/verify-email', [EmailVerificationController::class, 'send'])->middleware('throttle:3,1,verification.send:')->name('verification.send');
});

Route::middleware(['auth', 'active', 'email.confirmed'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/search', SearchController::class)->middleware('throttle:60,1,search:')->name('search');

    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

    Route::prefix('/two-factor-login')->name('two-factor.')->controller(TwoFactorSettingsController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'start')->name('start');
        Route::post('/confirm', 'confirm')->middleware('throttle:10,1,two-factor.confirm:')->name('confirm');
        Route::post('/cancel', 'cancel')->name('cancel');
        Route::post('/recovery-codes', 'recoveryCodes')->middleware('throttle:10,1,two-factor.recovery-codes:')->name('recovery-codes');
        Route::delete('/', 'disable')->middleware('throttle:10,1,two-factor.disable:')->name('disable');
    });

    // Own mailboxes only (others return 404)
    Route::get('/email-accounts', [EmailAccountController::class, 'index'])->name('email-accounts.index');
    Route::get('/email-accounts/{emailAccount}', [EmailAccountController::class, 'show'])
        ->whereNumber('emailAccount')->name('email-accounts.show');
    Route::put('/email-accounts/{emailAccount}/password', [EmailAccountController::class, 'updatePassword'])
        ->whereNumber('emailAccount')->middleware('throttle:10,1,email-accounts.password:')->name('email-accounts.password');

    Route::get('/storage', StorageController::class)->name('storage');

    // Roles such as "Teacher" (App\Models\Role): ask for a new user with a mailbox; the admin approves it.
    Route::middleware('can:request-accounts')->prefix('/account-requests')->name('account-requests.')->group(function () {
        Route::get('/', [AccountRequestController::class, 'index'])->name('index');
        Route::get('/create', [AccountRequestController::class, 'create'])->middleware('can:users.request')->name('create');
        Route::post('/', [AccountRequestController::class, 'store'])->middleware(['can:users.request', 'throttle:20,1,account-requests.store:'])->name('store');
    });

    // The users who belong to them: what the role allows to do for them and to see of them.
    Route::middleware('can:lead-users')->prefix('/my-users')->name('my-users.')->group(function () {
        Route::get('/', [MyUsersController::class, 'index'])->name('index');
        Route::post('/templates', [MyUsersController::class, 'shareTemplate'])->middleware(['can:templates.share', 'throttle:20,1,my-users.templates:'])->name('templates.share');
        Route::get('/{member}/mailbox', [MyUsersController::class, 'createMailbox'])->whereNumber('member')->middleware('can:mailboxes.request')->name('mailbox.create');
        Route::post('/{member}/mailbox', [MyUsersController::class, 'storeMailbox'])->whereNumber('member')->middleware(['can:mailboxes.request', 'throttle:20,1,my-users.mailbox:'])->name('mailbox.store');

        Route::controller(MyUserDataController::class)->prefix('/{member}')->whereNumber(['member', 'template'])->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/contacts', 'contacts')->middleware('can:team.contacts')->name('contacts');
            Route::middleware('can:team.templates')->group(function () {
                Route::get('/templates', 'templates')->name('templates');
                Route::get('/templates/{template}', 'template')->name('templates.show');
                Route::get('/templates/{template}/preview', 'templatePreview')->name('templates.preview');
            });
            Route::controller(MyUserMailController::class)->prefix('/emails')->whereNumber(['account', 'uid', 'index'])->middleware('can:team.messages')->group(function () {
                Route::get('/{account?}', 'index')->name('emails');
                Route::get('/{account}/message/{uid}', 'show')->name('emails.show');
                Route::get('/{account}/message/{uid}/attachment/{index}', 'attachment')->name('emails.attachment');
            });
            Route::get('/campaigns', 'campaigns')->middleware('can:team.campaigns')->name('campaigns');
            Route::get('/activity', 'activity')->middleware('can:team.activity')->name('activity');
            Route::get('/screen-time', 'screenTime')->middleware('can:team.screen-time')->name('screen-time');
        });
    });

    // Screen time reports from public/js/screen-time.js (own pages only)
    Route::post('/screen-time/{pageView}', ScreenTimeController::class)
        ->whereNumber('pageView')->middleware('throttle:60,1,screen-time.ping:')->name('screen-time.ping');

    // Webmail (own mailboxes only; others return 404)
    Route::get('/mail', [WebmailController::class, 'start'])->name('mail.start');
    Route::get('/mail/unread', [WebmailController::class, 'unread'])->middleware('throttle:30,1,mail.unread:')->name('mail.unread');
    Route::prefix('/mail/{account}')->whereNumber('account')->name('mail.')->group(function () {
        Route::get('/', [WebmailController::class, 'index'])->name('index');
        Route::get('/message/{uid}', [WebmailController::class, 'show'])->whereNumber('uid')->name('show');
        Route::get('/message/{uid}/attachment/{index}', [WebmailController::class, 'attachment'])
            ->whereNumber(['uid', 'index'])->name('attachment');
        Route::post('/messages', [WebmailController::class, 'update'])->name('update');
        Route::get('/compose', [ComposeController::class, 'create'])->name('compose');
        Route::post('/compose', [ComposeController::class, 'store'])->middleware('throttle:30,1,mail.send:')->name('send');
        Route::post('/folders', [WebmailFolderController::class, 'store'])->name('folders.store');
        Route::put('/folders', [WebmailFolderController::class, 'update'])->name('folders.update');
        Route::delete('/folders', [WebmailFolderController::class, 'destroy'])->name('folders.destroy');
    });

    // Email marketing (own contacts and templates only; others return 404)
    // Beta features (App\Support\Features): only beta testers until the admin makes them public.
    Route::middleware('feature:'.Features::DOMAIN_METRICS)->prefix('/seo/domain-authority')->name('seo.domain-metrics.')->group(function () {
        Route::get('/', [DomainMetricsController::class, 'index'])->name('index');
        Route::post('/', [DomainMetricsController::class, 'check'])->middleware('throttle:20,1,seo.domain-metrics:')->name('check');
    });

    Route::prefix('/marketing')->name('marketing.')->group(function () {
        Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
        Route::get('/contacts/create', [ContactController::class, 'create'])->name('contacts.create');
        Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
        Route::post('/contacts/bulk', [ContactController::class, 'bulk'])->name('contacts.bulk');
        Route::get('/contacts/import', [ContactImportController::class, 'create'])->name('contacts.import');
        Route::post('/contacts/import', [ContactImportController::class, 'store'])
            ->middleware('throttle:10,1,contacts.import.store:')->name('contacts.import.store');
        Route::get('/contacts/import/review', [ContactImportController::class, 'review'])->name('contacts.import.review');
        Route::put('/contacts/import/review', [ContactImportController::class, 'update'])
            ->middleware('throttle:20,1,contacts.import.update:')->name('contacts.import.update');
        Route::delete('/contacts/import/review', [ContactImportController::class, 'discard'])->name('contacts.import.discard');
        Route::get('/contacts/sample.xlsx', [ContactImportController::class, 'sample'])->name('contacts.sample');
        Route::get('/contacts/sample.csv', [ContactImportController::class, 'sampleCsv'])->name('contacts.sample-csv');
        Route::get('/contacts/{contact}/edit', [ContactController::class, 'edit'])->whereNumber('contact')->name('contacts.edit');
        Route::put('/contacts/{contact}', [ContactController::class, 'update'])->whereNumber('contact')->name('contacts.update');
        Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->whereNumber('contact')->name('contacts.destroy');

        Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
        Route::get('/campaigns/create', [CampaignController::class, 'create'])->name('campaigns.create');
        Route::get('/campaigns/audience', [CampaignController::class, 'audience'])
            ->middleware('throttle:60,1,campaigns.audience:')->name('campaigns.audience');
        Route::post('/campaigns', [CampaignController::class, 'store'])->middleware('throttle:10,1,campaigns.store:')->name('campaigns.store');
        Route::get('/campaigns/{campaign}', [CampaignController::class, 'report'])->whereNumber('campaign')->name('campaigns.report');
        Route::post('/campaigns/{campaign}/pause', [CampaignController::class, 'pause'])->whereNumber('campaign')->name('campaigns.pause');
        Route::post('/campaigns/{campaign}/resume', [CampaignController::class, 'resume'])->whereNumber('campaign')->name('campaigns.resume');
        Route::post('/campaigns/{campaign}/cancel', [CampaignController::class, 'cancel'])->whereNumber('campaign')->name('campaigns.cancel');
        Route::post('/campaigns/{campaign}/stop-follow-ups', [CampaignController::class, 'stopFollowUps'])->whereNumber('campaign')->name('campaigns.stop-follow-ups');
        Route::post('/audiences', [SavedAudienceController::class, 'store'])->name('audiences.store');
        Route::delete('/audiences/{audience}', [SavedAudienceController::class, 'destroy'])->whereNumber('audience')->name('audiences.destroy');

        Route::get('/templates', [EmailTemplateController::class, 'index'])->name('templates.index');
        Route::get('/templates/create', [EmailTemplateController::class, 'create'])->name('templates.create');
        Route::post('/templates', [EmailTemplateController::class, 'store'])->name('templates.store');
        Route::post('/templates/spam-check', [EmailTemplateController::class, 'spamCheck'])
            ->middleware('throttle:60,1,templates.spam:')->name('templates.spam-check');
        Route::get('/templates/{template}/edit', [EmailTemplateController::class, 'edit'])->whereNumber('template')->name('templates.edit');
        Route::put('/templates/{template}', [EmailTemplateController::class, 'update'])->whereNumber('template')->name('templates.update');
        Route::delete('/templates/{template}', [EmailTemplateController::class, 'destroy'])->whereNumber('template')->name('templates.destroy');
        Route::get('/templates/{template}/preview', [EmailTemplateController::class, 'preview'])
            ->whereNumber('template')->name('templates.preview');
        Route::post('/templates/{template}/test', [EmailTemplateController::class, 'sendTest'])
            ->whereNumber('template')->middleware('throttle:6,1,templates.test:')->name('templates.test');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/settings', [ProfileController::class, 'updateSettings'])->name('profile.settings');
    Route::put('/profile/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications');
    Route::patch('/profile/new-mail-mode', [ProfileController::class, 'updateNewMailMode'])->name('profile.new-mail-mode');
    Route::patch('/profile/guide', [ProfileController::class, 'updateGuide'])->name('profile.guide');
    Route::patch('/profile/theme', [ProfileController::class, 'updateTheme'])->name('profile.theme');
});

// Unsubscribe link of campaign emails (no login). The POST also takes the
// one-click request of mail programs, which carries no CSRF token; the
// 40-character token is the secret.
Route::get('/unsubscribe/{token}', [UnsubscribeController::class, 'show'])
    ->middleware('throttle:30,1,marketing.unsubscribe:')->name('marketing.unsubscribe');
Route::post('/unsubscribe/{token}', [UnsubscribeController::class, 'store'])
    ->middleware('throttle:30,1,marketing.unsubscribe.store:')->withoutMiddleware(ValidateCsrfToken::class)->name('marketing.unsubscribe.store');
