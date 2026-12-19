<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Admin\Auth\LoginController as AdminLoginController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\User\Auth\LoginController as UserLoginController;
use App\Models\Admin;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use App\Support\PendingTwoFactorLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Second step of the login when two-factor login is on: the code from the
 * authenticator app, or a recovery code. Same flow for users and admins.
 */
class TwoFactorChallengeController extends Controller
{
    public function __construct(private readonly TwoFactor $twoFactor) {}

    public function createUser(Request $request): View|RedirectResponse
    {
        return $this->form($request, 'web');
    }

    public function storeUser(Request $request): RedirectResponse
    {
        return $this->verify($request, 'web');
    }

    public function createAdmin(Request $request): View|RedirectResponse
    {
        return $this->form($request, 'admin');
    }

    public function storeAdmin(Request $request): RedirectResponse
    {
        return $this->verify($request, 'admin');
    }

    private function form(Request $request, string $guard): View|RedirectResponse
    {
        if (PendingTwoFactorLogin::get($request, $guard) === null) {
            return $this->restart($guard);
        }

        return view('auth.two-factor-challenge', [
            'admin' => $guard === 'admin',
            'action' => route($guard === 'admin' ? 'admin.two-factor.challenge' : 'two-factor.challenge'),
            'loginUrl' => route($guard === 'admin' ? 'admin.login' : 'login'),
        ]);
    }

    private function verify(Request $request, string $guard): RedirectResponse
    {
        $pending = PendingTwoFactorLogin::get($request, $guard);
        if ($pending === null) {
            return $this->restart($guard);
        }

        $request->validate(['code' => ['required', 'string', 'max:32']], ['code.required' => 'Enter the code.']);

        $account = $guard === 'admin' ? Admin::find($pending['id']) : User::find($pending['id']);
        $allowed = $account instanceof User ? $account->canLogIn() : (bool) $account?->is_active;
        if ($account === null || ! $allowed || ! $account->hasTwoFactor()) {
            PendingTwoFactorLogin::clear($request);

            return $this->restart($guard, 'This account cannot log in now.');
        }

        $used = $this->twoFactor->verify($account, (string) $request->input('code'));
        if ($used === null) {
            $left = PendingTwoFactorLogin::failed($request);
            if ($left === 0) {
                PendingTwoFactorLogin::clear($request);

                return $this->restart($guard, 'Too many wrong codes. Sign in again.');
            }

            return back()->withErrors(['code' => 'That code is not right. Check the time on your phone and try the newest code.'.($left <= 2 ? " {$left} ".($left === 1 ? 'try' : 'tries').' left.' : '')]);
        }

        PendingTwoFactorLogin::clear($request);
        Auth::guard($guard)->login($account, (bool) $pending['remember']);
        $request->session()->regenerate();

        if ($used === 'recovery') {
            $left = $account->recoveryCodesLeft();
            $request->session()->flash('warning', "You signed in with a recovery code. It cannot be used again; {$left} ".($left === 1 ? 'is' : 'are').' left. Make new ones in Two-factor login if you lost your phone.');
        }

        return $account instanceof Admin
            ? AdminLoginController::completeLogin($request, $account)
            : UserLoginController::completeLogin($request, $account);
    }

    private function restart(string $guard, string $message = 'Sign in again: the code page ran out after '.PendingTwoFactorLogin::MINUTES.' minutes.'): RedirectResponse
    {
        return redirect()->route($guard === 'admin' ? 'admin.login' : 'login')->withErrors(['email' => $message]);
    }
}
