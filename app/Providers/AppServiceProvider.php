<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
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
    }
}
