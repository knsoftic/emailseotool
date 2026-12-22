<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Notifications\PasswordChanged;
use App\Support\SystemMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Lets a user change the password the admin gave them.
 */
class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('user.password');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $request->user()->update(['password' => $validated['password']]);
        SystemMail::send($request->user(), new PasswordChanged($request->ip()));

        return redirect()->route('dashboard')->with('success', 'Your password has been changed.');
    }
}
