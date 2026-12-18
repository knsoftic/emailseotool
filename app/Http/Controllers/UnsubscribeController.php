<?php

namespace App\Http\Controllers;

use App\Models\CampaignRecipient;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The unsubscribe link at the bottom of every campaign email (no login).
 *
 * GET shows a page with a button (link scanners in mail programs open links,
 * so opening it alone changes nothing); POST unsubscribes, also the one-click
 * POST of mail programs (List-Unsubscribe-Post, RFC 8058). After that the
 * contact is never emailed by a campaign of that user again.
 */
class UnsubscribeController extends Controller
{
    public function show(string $token): View
    {
        $recipient = $this->recipient($token);

        return view('unsubscribe', [
            'token' => $token,
            'recipient' => $recipient,
            'done' => $recipient?->status === 'unsubscribed',
        ]);
    }

    public function store(Request $request, string $token): View|Response
    {
        $recipient = $this->recipient($token);

        if ($recipient !== null && $recipient->status !== 'unsubscribed') {
            DB::transaction(function () use ($recipient) {
                $recipient->update(['status' => 'unsubscribed', 'unsubscribed_at' => now()]);
                $recipient->contact?->update(['unsubscribed_at' => now()]);

                // The other waiting emails to this address or contact (any campaign of this user) stop too.
                CampaignRecipient::query()
                    ->whereIn('campaign_id', $recipient->campaign->user->campaigns()->select('id'))
                    ->where(fn ($q) => $q->where('email', $recipient->email)
                        ->when($recipient->contact_id !== null, fn ($w) => $w->orWhere('contact_id', $recipient->contact_id)))
                    ->where('status', 'pending')
                    ->update(['status' => 'unsubscribed', 'unsubscribed_at' => now(), 'updated_at' => now()]);
            });

            Activity::record($recipient->campaign->user, 'campaign.unsubscribed', "{$recipient->email} unsubscribed (campaign \"{$recipient->campaign->name}\")");
        }

        // Mail programs (one-click) only need the status code.
        if ($request->input('List-Unsubscribe') === 'One-Click') {
            return response('', $recipient !== null ? 200 : 404);
        }

        return view('unsubscribe', ['token' => $token, 'recipient' => $recipient, 'done' => $recipient !== null]);
    }

    private function recipient(string $token): ?CampaignRecipient
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        return CampaignRecipient::with('campaign.user', 'campaign.emailAccount', 'contact')->where('token', $token)->first();
    }
}
