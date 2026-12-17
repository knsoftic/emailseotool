<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Services\Mail\MailServerStatus;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin panel: is the mail server working, and what did it do lately.
 */
class MailServerController extends Controller
{
    public function index(Request $request, MailServerStatus $status): View
    {
        $direction = $request->query('direction');
        $logStatus = $request->query('status');

        $logs = EmailLog::query()
            ->with('emailAccount:id,email')
            ->when(in_array($direction, [EmailLog::DIRECTION_IN, EmailLog::DIRECTION_OUT], true), fn ($query) => $query->where('direction', $direction))
            ->when(in_array($logStatus, ['queued', 'sent', 'failed', 'bounced', 'received'], true), fn ($query) => $query->where('status', $logStatus))
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.mail-server.index', [
            'checks' => $status->checks(),
            'logs' => $logs,
            'direction' => $direction,
            'logStatus' => $logStatus,
            'activeDomains' => Domain::where('is_active', true)->count(),
            'mailboxes' => EmailAccount::count(),
        ]);
    }
}
