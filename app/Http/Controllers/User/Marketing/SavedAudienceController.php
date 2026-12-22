<?php

namespace App\Http\Controllers\User\Marketing;

use App\Http\Controllers\Controller;
use App\Models\SavedAudience;
use App\Models\User;
use App\Services\Marketing\CampaignAudience;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Campaign filters saved under a name. Saved from the campaign form (its
 * "Save filters" button posts the whole form here); the form comes back as it was.
 */
class SavedAudienceController extends Controller
{
    public function __construct(private readonly CampaignAudience $audience) {}

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->merge(['audience_name' => trim((string) $request->input('audience_name'))]);
        $data = $request->validate([
            'audience_name' => ['required', 'string', 'max:80'],
        ], [
            'audience_name.required' => 'Give these filters a name to save them.',
        ]);

        $filters = $this->audience->filters((array) $request->input('filters', []));
        $existing = $user->savedAudiences()->where('name', $data['audience_name'])->first();

        if ($existing === null && $user->savedAudiences()->count() >= SavedAudience::MAX_PER_USER) {
            throw ValidationException::withMessages(['audience_name' => 'You can keep '.SavedAudience::MAX_PER_USER.' saved filters. Delete one you no longer use first.']);
        }

        $saved = $existing ?? $user->savedAudiences()->make(['name' => $data['audience_name']]);
        $saved->filters = $filters;
        $saved->save();

        return back()
            ->withInput($request->except(['_token', 'audience_name']))
            ->with('success', $existing ? "Filters \"{$saved->name}\" updated." : "Filters saved as \"{$saved->name}\". Pick them again any time above the filters.");
    }

    public function destroy(Request $request, SavedAudience $audience): RedirectResponse
    {
        abort_unless($audience->user_id === $request->user()->id, 404);
        $audience->delete();

        return redirect()->route('marketing.campaigns.create')->with('success', "Saved filters \"{$audience->name}\" deleted.");
    }
}
