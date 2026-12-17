<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Admin opens the user panel as a user ("Login as user") and comes back.
 */
class ImpersonationController extends Controller
{
    /** POST /admin/users/{user}/login-as (admin panel). */
    public function store(Request $request, User $user): RedirectResponse
    {
        if (! $user->canLogIn()) {
            return back()->with('error', $user->status() === 'expired'
                ? "{$user->name}'s account has expired, so the user panel does not open. Extend the expiry date first."
                : "{$user->name}'s account is suspended, so the user panel does not open. Activate it first.");
        }

        $admin = $request->user('admin');
        Impersonation::start($admin, $user);

        Log::info('Admin logged in as a user.', [
            'admin_id' => $admin->id,
            'admin_email' => $admin->email,
            'user_id' => $user->id,
            'user_email' => $user->email,
            'ip' => $request->ip(),
        ]);

        return redirect()->route('dashboard')
            ->with('success', "You are in {$user->name}'s account. Use \"Back to admin\" at the top to return.");
    }

    /** POST /back-to-admin (user panel): leave the user's account. */
    public function destroy(Request $request): RedirectResponse
    {
        return self::leave($request);
    }

    /** Ends "login as user" and returns to the user's page in the admin panel. */
    public static function leave(Request $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        $userId = Impersonation::stop();

        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        if ($userId !== null) {
            Log::info('Admin left the user account.', ['admin_id' => $admin?->id, 'user_id' => $userId]);
        }

        if ($admin === null) {
            return redirect()->route('admin.login');
        }

        return $userId !== null && User::whereKey($userId)->exists()
            ? redirect()->route('admin.users.show', $userId)
            : redirect()->route('admin.users.index');
    }
}
