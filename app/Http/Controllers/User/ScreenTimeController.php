<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\PageView;
use App\Services\ScreenTime;
use App\Support\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Reports from public/js/screen-time.js: seconds a page was on screen and
 * seconds with mouse or keyboard since the last report.
 */
class ScreenTimeController extends Controller
{
    public function __invoke(Request $request, PageView $pageView): Response
    {
        abort_unless($pageView->user_id === $request->user()->id, 404);

        if (Impersonation::active()) {
            return response()->noContent();
        }

        $data = $request->validate([
            'visible' => ['required', 'integer', 'min:0', 'max:86400'],
            'active' => ['required', 'integer', 'min:0', 'max:86400'],
        ]);

        ScreenTime::record($pageView, (int) $data['visible'], (int) $data['active']);

        return response()->noContent();
    }
}
