<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\UserSetting;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
        ]);

        return redirect()->route('profile.edit')->with('success', 'Your profile has been saved.');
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
