<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin panel: the roles of users who lead other users. What is ticked here
 * counts at once for everybody with the role; the role itself is given on
 * the user's page.
 */
class RoleController extends Controller
{
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Role::query()->withCount('users')->orderBy('name')->get(),
            'ordinary' => User::query()->where('role', User::ROLE_USER)->count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.roles.create', ['role' => new Role]);
    }

    public function store(Request $request): RedirectResponse
    {
        $role = new Role($this->validated($request));
        $role->key = 'role-'.Str::lower(Str::random(12));
        $role->save();

        return redirect()->route('admin.roles.index')->with('success', "Role \"{$role->name}\" created. Give it to a user on the user's page.");
    }

    public function edit(Role $role): View
    {
        return view('admin.roles.edit', ['role' => $role->loadCount('users')]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $role->update($this->validated($request, $role));
        $users = $role->users()->count();

        return redirect()->route('admin.roles.index')->with('success', "Role \"{$role->name}\" saved."
            .($users ? " It counts from now on for its {$users} ".Str::plural('user', $users).'.' : ''));
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->isBuiltIn()) {
            return back()->with('error', "\"{$role->name}\" is the standard role and stays. You can rename it and change what it allows.");
        }

        // Nobody loses their role without the admin choosing another one for them.
        if ($users = $role->users()->count()) {
            return back()->with('error', "\"{$role->name}\" was not deleted: {$users} ".Str::plural('user', $users).' still '.($users === 1 ? 'has' : 'have').' it. Give them another role first.');
        }

        $role->delete();

        return redirect()->route('admin.roles.index')->with('success', "Role \"{$role->name}\" deleted.");
    }

    /** @return array{name: string, description: string|null, permissions: list<string>} */
    private function validated(Request $request, ?Role $role = null): array
    {
        $request->merge([
            'name' => Str::squish((string) $request->input('name')),
            'description' => Str::squish((string) $request->input('description')) ?: null,
        ]);

        $data = $request->validate([
            // "User" is what people without a role are called.
            'name' => ['required', 'string', 'max:40', Rule::notIn(['User', 'user', 'USER']), Rule::unique('roles', 'name')->ignore($role)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(Role::permissionNames())],
        ], [
            'name.not_in' => '"User" is the name for people without a role. Choose another name.',
            'name.unique' => 'There is already a role with this name.',
        ]);

        // Always in the same order, each one once.
        $data['permissions'] = array_values(array_intersect(Role::permissionNames(), $data['permissions'] ?? []));

        return $data;
    }
}
