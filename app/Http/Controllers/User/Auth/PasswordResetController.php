<?php

namespace App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordChanged;
use App\Support\Activity;
use App\Support\SystemMail;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * "Forgot password" for users, and the "set your password" link of the
 * welcome email (broker "welcome": it works longer).
 */
class PasswordResetController extends Controller
{
    /** The same answer whether the email has an account or not. */
    private const SENT = 'If an account uses this email, we have sent it a link to choose a new password. Check your inbox (and the spam folder).';

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        $user = User::where('email', $request->input('email'))->first();
        if ($user !== null && $user->is_active) {
            // Throttled per email by the broker (one link a minute).
            Password::broker('users')->sendResetLink(['email' => $user->email]);
        }

        return back()->with('status', self::SENT);
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email'),
            'welcome' => $request->boolean('welcome'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $welcome = $request->boolean('welcome');
        $status = Password::broker($welcome ? 'welcome' : 'users')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($request, $welcome) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)]);
                // The link came to this address, so it is confirmed.
                if ($user->email_verified_at === null) {
                    $user->email_verified_at = now();
                }
                $user->save();

                // Logged out everywhere else.
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                }

                event(new PasswordReset($user));
                Activity::record($user, 'security.password_reset', $welcome ? 'Set a password with the welcome email link' : 'Reset the password with an email link');
                if (! $welcome) {
                    SystemMail::send($user, new PasswordChanged($request->ip()));
                }
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => match ($status) {
                Password::INVALID_TOKEN => 'This link is not valid any more: it was used already or it has expired. Ask for a new one below.',
                default => 'We could not change the password with this link. Ask for a new one.',
            }]);
        }

        return redirect()->route('login')->with('status', $welcome
            ? 'Your password is set. Log in with your email and the new password.'
            : 'Your password has been changed. Log in with the new password.');
    }
}
