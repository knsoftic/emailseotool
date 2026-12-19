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
 * the user's page (see App\Services\PlanAssigner); the default plan goes to
 * every new user.
 */
class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => Plan::query()->withCount('users')->orderBy('price')->orderBy('storage_limit_mb')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.create', ['plan' => new Plan([
            'price' => 0,
            'storage_limit_mb' => config('mailserver.defaults.user_storage_mb'),
            'daily_send_limit' => config('mailserver.defaults.user_daily_send_limit'),
            'mailbox_limit' => 1,
            'duration_days' => 30,
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = Plan::create($this->validated($request));
        $this->saveDefault($request, $plan);

        return redirect()->route('admin.plans.index')->with('success', "Plan \"{$plan->name}\" created. "
            .($plan->is_default ? 'It is the default plan: every new user gets it.' : "Give it to a user on the user's page."));
    }

    public function edit(Plan $plan): View
    {
        return view('admin.plans.edit', ['plan' => $plan->loadCount('users')]);
    }

    public function update(Request $request, Plan $plan, PlanAssigner $assigner): RedirectResponse
    {
        $plan->update($this->validated($request, $plan));
        $this->saveDefault($request, $plan);

        $message = "Plan \"{$plan->name}\" saved.".($plan->is_default ? ' It is the default plan for new users.' : '');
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
            .($users ? " Its {$users} ".Str::plural('user', $users).' keep their limits and end date.' : '')
            .($plan->is_default ? ' There is no default plan now: new users get no plan until you make one the default.' : ''));
    }

    /** "Default plan" ticked: this plan and no other; unticked: not this one. */
    private function saveDefault(Request $request, Plan $plan): void
    {
        if ($request->boolean('is_default')) {
            $plan->makeDefault();
        } elseif ($plan->is_default) {
            $plan->forceFill(['is_default' => false])->save();
        }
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
            'price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'storage_limit_mb' => ['required', 'integer', 'min:10', 'max:10485760'],
            'daily_send_limit' => ['required', 'integer', 'min:0', 'max:1000000'],
            'mailbox_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'contact_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'no_end' => ['boolean'],
            'is_default' => ['boolean'],
            'duration_days' => ['exclude_if:no_end,1', 'required', 'integer', 'min:1', 'max:'.Plan::MAX_DAYS],
        ], [
            'duration_days.required' => 'Enter how many days the plan lasts, or tick "No end date".',
        ], [
            'storage_limit_mb' => 'storage',
            'daily_send_limit' => 'daily sending limit',
            'mailbox_limit' => 'number of mailboxes',
            'contact_limit' => 'number of contacts',
            'duration_days' => 'length',
        ]);

        $data['duration_days'] = $request->boolean('no_end') ? null : (int) $data['duration_days'];
        $data['price'] = (int) ($data['price'] ?? 0); // empty = free
        // Empty = no limit.
        $data['mailbox_limit'] = isset($data['mailbox_limit']) ? (int) $data['mailbox_limit'] : null;
        $data['contact_limit'] = isset($data['contact_limit']) ? (int) $data['contact_limit'] : null;
        unset($data['no_end'], $data['is_default']);

        return $data;
    }
}
