<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\StudentData;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One student's screen time in the user panel: by day, by page and the
 * latest pages, for today, 7 or 30 days (days in the display timezone).
 */
class ScreenTimeController extends Controller
{
    public function __invoke(Request $request, User $user, StudentData $data): View
    {
        return view('admin.activity.screen-time', ['student' => $user] + $data->screenTime($user, $request->integer('days')));
    }
}
