<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $totalUsers = User::count();
        $activeUsers = User::where('is_active', true)->count();

        return view('admin.dashboard', [
            'totalUsers' => $totalUsers,
            'activeUsers' => $activeUsers,
            'suspendedUsers' => $totalUsers - $activeUsers,
            'newThisMonth' => User::where('created_at', '>=', now()->startOfMonth())->count(),
            'recentUsers' => User::latest()->take(5)->get(),
        ]);
    }
}
