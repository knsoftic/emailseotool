<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\UserSetting;
use App\Notifications\EmailChanged;
use App\Support\Activity;
use App\Support\SystemMail;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * User panel: own profile (name, login email, phone) and preferences
 * (theme, timezone). Username and limits are set by the admin.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('user.profile', [
            'user' => $request->user(),
            'settings' => $request->user()->settings,
            'themes' => UserSetting::THEMES,
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
            'phone' => trim((string) $request->input('phone')) ?: null,
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{7,30}$/'],
            'current_password' => ['nullable', 'string'],
        ], [
            'phone.regex' => 'Enter a phone number like +92 300 1234567.',
        ]);

        // Changing the login email needs the current password.
        if ($data['email'] !== Str::lower($user->email)) {
            $request->validate(
                ['current_password' => ['required', 'current_password:web']],
                [
                    'current_password.required' => 'Enter your current password to change your login email.',
                    'current_password.current_password' => 'Your current password is not correct.',
                ],
            );
        }

        $old = (string) $user->email;
        $changed = $data['email'] !== Str::lower($old);

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
        ]);
        if ($changed) {
            // The new address must be confirmed (see EnsureEmailIsConfirmed).
            $user->email_verified_at = null;
        }
        $user->save();

        if (! $changed) {
            return redirect()->route('profile.edit')->with('success', 'Your profile has been saved.');
        }

        Activity::record($user, 'security.email_changed', "Changed the login email from {$old} to {$user->email}");
        SystemMail::send($old, new EmailChanged($old, $user->email));

        if ($user->hasConfirmedEmail()) {
            return redirect()->route('profile.edit')->with('success', 'Your profile has been saved. Log in with '.$user->email.' from now on.');
        }

        $user->sendEmailVerificationNotification();
        $request->session()->put('verification_sent_to', $user->email);

        return redirect()->route('verification.notice')
            ->with('status', 'Your login email is now '.$user->email.'. Confirm it with the link we sent there.');
    }

    /** Which emails the user gets (security emails always go out). */
    public function updateNotifications(Request $request): RedirectResponse
    {
        $request->user()->settings()->updateOrCreate([], [
            'notify_new_mail' => $request->boolean('notify_new_mail'),
            'notify_campaigns' => $request->boolean('notify_campaigns'),
            'notify_account' => $request->boolean('notify_account'),
        ]);

        return redirect()->to(route('profile.edit').'#email-notifications')->with('success', 'Your email notification choices have been saved.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(array_keys(UserSetting::THEMES))],
            'timezone' => ['required', 'timezone:all'],
        ]);

        $request->user()->settings()->updateOrCreate([], $data);

        return redirect()->route('profile.edit')->with('success', 'Your preferences have been saved.');
    }

    /** Hides the dashboard's "Getting started" list, or shows it again. */
    public function updateGuide(Request $request): RedirectResponse
    {
        $hidden = $request->boolean('hidden');
        $request->user()->settings()->updateOrCreate([], ['guide_hidden' => $hidden]);
        $request->user()->unsetRelation('settings');

        return $hidden
            ? redirect()->route('dashboard')->with('success', 'The getting-started list is hidden. Show it again any time from Profile & Settings.')
            : redirect()->route('dashboard')->with('success', 'The getting-started list is back on your dashboard.');
    }

    /** Saves the theme button's choice (called from JavaScript). */
    public function updateTheme(Request $request): JsonResponse
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(array_keys(UserSetting::THEMES))],
        ]);

        $request->user()->settings()->updateOrCreate([], $data);

        return response()->json(['theme' => $data['theme']]);
    }
}
