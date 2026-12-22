<?php

namespace App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * "Confirm your email": the page shown until the login email is confirmed,
 * sending the link, and the link itself (works without being logged in, e.g.
 * opened on a phone).
 */
class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->hasConfirmedEmail()) {
            return redirect()->intended(route('dashboard'));
        }

        // First time on this page in this session: the link goes out by itself.
        if (! $request->session()->has('verification_sent_to')) {
            $user->sendEmailVerificationNotification();
            $request->session()->put('verification_sent_to', $user->email);
        }

        return view('auth.verify-email', ['user' => $user]);
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasConfirmedEmail()) {
            return redirect()->route('dashboard');
        }

        $user->sendEmailVerificationNotification();
        $request->session()->put('verification_sent_to', $user->email);

        return back()->with('status', 'A new link has been sent to '.$user->email.'.');
    }

    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = User::find($id);

        // A signed link (checked by the route), but for an email the account no longer uses.
        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403, 'This link is not valid for this account any more.');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            Activity::record($user, 'security.email_confirmed', 'Confirmed the login email '.$user->email);
        }

        if (Auth::guard('web')->id() === $user->id) {
            return redirect()->route('dashboard')->with('success', 'Your email address is confirmed. Thank you.');
        }

        return redirect()->route('login')->with('status', 'Your email address is confirmed. You can log in now.');
    }
}
