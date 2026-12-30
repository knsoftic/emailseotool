<?php

namespace App\Providers;

use App\Models\Role;
use App\Models\User;
use App\Services\ScreenTime;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Roles (Admin > Roles): one gate for each permission, and two for the menu.
        foreach (Role::permissionNames() as $permission) {
            Gate::define($permission, fn (User $user) => $user->may($permission));
        }
        Gate::define('lead-users', fn (User $user) => $user->isRequester());
        Gate::define('request-accounts', fn (User $user) => $user->may('users.request') || $user->may('mailboxes.request'));

        // Screen time: every page of the user panel gets a record that its
        // script reports to (App\Services\ScreenTime).
        View::composer('layouts.user', fn ($view) => $view->with('screenTimeView', ScreenTime::start(request())));

        // Background commands (scheduler: campaign sending, mail log import, ...): on
        // the live server PCRE's JIT sometimes cannot get memory there ("Allocation of
        // JIT memory failed"), which would stop the command. Without JIT the same
        // patterns just run a little slower. Web requests keep the php.ini setting.
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            ini_set('pcre.jit', '0');
        }

        // Login forms (admin and user): 5 tries per minute per email + IP.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });

        // Two-factor code after the password: 6 tries per minute per session + IP
        // (the pending login itself also ends after 5 wrong codes).
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(6)->by($request->session()->getId().'|'.$request->ip());
        });
    }
}
