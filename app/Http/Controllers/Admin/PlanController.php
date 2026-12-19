<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\PlanAssigner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Admin panel: subscription plans (Phase 7). A plan is given to a user on
 * the user's page; see App\Services\PlanAssigner.
 */
class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => Plan::query()->withCount('users')->orderBy('storage_limit_mb')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.create', ['plan' => new Plan([
            'storage_limit_mb' => config('mailserver.defaults.user_storage_mb'),
            'daily_send_limit' => config('mailserver.defaults.user_daily_send_limit'),
            'duration_days' => 30,
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = Plan::create($this->validated($request));

        return redirect()->route('admin.plans.index')->with('success', "Plan \"{$plan->name}\" created. Give it to a user on the user's page.");
    }

    public function edit(Plan $plan): View
    {
        return view('admin.plans.edit', ['plan' => $plan->loadCount('users')]);
    }

    public function update(Request $request, Plan $plan, PlanAssigner $assigner): RedirectResponse
    {
        $plan->update($this->validated($request, $plan));

        $message = "Plan \"{$plan->name}\" saved.";
        if ($request->boolean('apply_to_users')) {
            $result = $assigner->applyLimitsToUsers($plan);
            $message .= ' New limits given to '.$result['updated'].' '.Str::plural('user', $result['updated']).'.';
            if ($result['skipped'] !== []) {
                $message .= ' Not changed, because their mailboxes already have more quota than the new storage: '.implode(', ', $result['skipped']).'.';
            }
        }

        return redirect()->route('admin.plans.index')->with('success', $message);
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        $users = $plan->users()->count();
        $plan->delete();

        return redirect()->route('admin.plans.index')->with('success', "Plan \"{$plan->name}\" deleted."
            .($users ? " Its {$users} ".Str::plural('user', $users).' keep their limits and end date.' : ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $request->merge([
            'name' => Str::squish((string) $request->input('name')),
            'description' => Str::squish((string) $request->input('description')) ?: null,
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, \Closure $fail) use ($plan) {
                $taken = Plan::query()
                    ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                    ->when($plan, fn ($query) => $query->whereKeyNot($plan->id))
                    ->exists();
                if ($taken) {
                    $fail('Another plan already has this name.');
                }
            }],
            'description' => ['nullable', 'string', 'max:255'],
            'storage_limit_mb' => ['required', 'integer', 'min:10', 'max:10485760'],
            'daily_send_limit' => ['required', 'integer', 'min:0', 'max:1000000'],
            'no_end' => ['boolean'],
            'duration_days' => ['exclude_if:no_end,1', 'required', 'integer', 'min:1', 'max:'.Plan::MAX_DAYS],
        ], [
            'duration_days.required' => 'Enter how many days the plan lasts, or tick "No end date".',
        ], [
            'storage_limit_mb' => 'storage',
            'daily_send_limit' => 'daily sending limit',
            'duration_days' => 'length',
        ]);

        $data['duration_days'] = $request->boolean('no_end') ? null : (int) $data['duration_days'];
        unset($data['no_end']);

        return $data;
    }
}
