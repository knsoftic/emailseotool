<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\User;
use App\Notifications\TwoFactorChanged;
use App\Services\Auth\TwoFactor;
use App\Support\Activity;
use App\Support\Impersonation;
use App\Support\SystemMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * "Two-factor login" page of the user and admin panels: switch it on with an
 * authenticator app, make new recovery codes, or switch it off. Turning it
 * off or making new codes asks for the password again.
 *
 * Not available while an admin uses "Login as user": the admin must not set
 * up or remove the user's second factor.
 */
class TwoFactorSettingsController extends Controller
{
    private const SETUP_KEY = 'two_factor.setup.';

    public function __construct(private readonly TwoFactor $twoFactor) {}

    public function show(Request $request): View
    {
        $guard = $this->guard($request);
        $account = $this->account($guard);
        $secret = $account->hasTwoFactor() ? null : $request->session()->get(self::SETUP_KEY.$guard);

        return view('auth.two-factor-settings', [
            'layout' => $guard === 'admin' ? 'layouts.admin' : 'layouts.user',
            'routes' => $this->routeNames($guard),
            'account' => $account,
            'blocked' => $this->blocked($guard),
            'secret' => $secret,
            'secretText' => $secret ? $this->twoFactor->formatSecret($secret) : null,
            'qrCode' => $secret ? $this->twoFactor->qrCodeSvg($account, $secret) : null,
            'codes' => $request->session()->get('two_factor_codes'),
        ]);
    }

    /** Step 1: a new secret, kept in the session until a code confirms it. */
    public function start(Request $request): RedirectResponse
    {
        $guard = $this->guard($request);
        if ($redirect = $this->refuse($guard)) {
            return $redirect;
        }

        if (! $this->account($guard)->hasTwoFactor()) {
            $request->session()->put(self::SETUP_KEY.$guard, $this->twoFactor->newSecret());
        }

        return redirect()->route($this->routeNames($guard)['show']);
    }

    /** Step 2: the first code from the app switches it on. */
    public function confirm(Request $request): RedirectResponse
    {
        $guard = $this->guard($request);
        if ($redirect = $this->refuse($guard)) {
            return $redirect;
        }

        $account = $this->account($guard);
        $secret = $request->session()->get(self::SETUP_KEY.$guard);
        if ($account->hasTwoFactor() || ! is_string($secret)) {
            return redirect()->route($this->routeNames($guard)['show']);
        }

        $request->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => 'Enter the 6-digit code from the app.']);

        $step = $this->twoFactor->checkSetupCode($secret, (string) $request->input('code'));
        if ($step === null) {
            return back()->withErrors(['code' => 'That code is not right. Make sure the time on your phone is correct and enter the newest code.']);
        }

        $codes = $this->twoFactor->enable($account, $secret, $step);
        $request->session()->forget(self::SETUP_KEY.$guard);
        $this->log($account, 'security.two_factor_on', 'Turned on two-factor login');
        if ($account instanceof User) {
            SystemMail::send($account, new TwoFactorChanged(true));
        }

        return redirect()->route($this->routeNames($guard)['show'])
            ->with('success', 'Two-factor login is on. From now on you also enter a code from the app when you sign in.')
            ->with('two_factor_codes', $codes);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $guard = $this->guard($request);
        $request->session()->forget(self::SETUP_KEY.$guard);

        return redirect()->route($this->routeNames($guard)['show']);
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $guard = $this->guard($request);
        if ($redirect = $this->refuse($guard)) {
            return $redirect;
        }

        $account = $this->account($guard);
        $request->validateWithBag('recovery', ['password' => ['required', 'current_password:'.$guard]]);
        if (! $account->hasTwoFactor()) {
            return redirect()->route($this->routeNames($guard)['show']);
        }

        $codes = $this->twoFactor->newRecoveryCodes($account);
        $this->log($account, 'security.recovery_codes', 'Made new two-factor recovery codes');

        return redirect()->route($this->routeNames($guard)['show'])
            ->with('success', 'New recovery codes made. The old ones no longer work.')
            ->with('two_factor_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $guard = $this->guard($request);
        if ($redirect = $this->refuse($guard)) {
            return $redirect;
        }

        $account = $this->account($guard);
        $request->validateWithBag('disable', ['password' => ['required', 'current_password:'.$guard]]);

        if ($account->hasTwoFactor()) {
            $this->twoFactor->disable($account);
            $this->log($account, 'security.two_factor_off', 'Turned off two-factor login');
            if ($account instanceof User) {
                SystemMail::send($account, new TwoFactorChanged(false));
            }
        }

        return redirect()->route($this->routeNames($guard)['show'])
            ->with('success', 'Two-factor login is off. Signing in needs only your password again.');
    }

    private function guard(Request $request): string
    {
        return $request->is('admin', 'admin/*') ? 'admin' : 'web';
    }

    private function account(string $guard): User|Admin
    {
        /** @var User|Admin $account */
        $account = Auth::guard($guard)->user();

        return $account;
    }

    /** An admin using "Login as user" cannot change the user's two-factor login. */
    private function blocked(string $guard): bool
    {
        return $guard === 'web' && Impersonation::started();
    }

    private function refuse(string $guard): ?RedirectResponse
    {
        return $this->blocked($guard)
            ? redirect()->route($this->routeNames($guard)['show'])->with('error', 'Only the user can change two-factor login, not an admin using "Login as user".')
            : null;
    }

    /**
     * @return array{show: string, start: string, confirm: string, cancel: string, recovery: string, disable: string}
     */
    private function routeNames(string $guard): array
    {
        $prefix = $guard === 'admin' ? 'admin.two-factor.' : 'two-factor.';

        return [
            'show' => $prefix.'show',
            'start' => $prefix.'start',
            'confirm' => $prefix.'confirm',
            'cancel' => $prefix.'cancel',
            'recovery' => $prefix.'recovery-codes',
            'disable' => $prefix.'disable',
        ];
    }

    private function log(User|Admin $account, string $action, string $description): void
    {
        if ($account instanceof User) {
            Activity::record($account, $action, $description);
        }
    }
}
