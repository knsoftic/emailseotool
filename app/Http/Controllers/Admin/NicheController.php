<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Niche;
use App\Services\Marketing\ContactData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The niches students choose from for their contacts (General, News, ...).
 * Contacts keep the niche as text: renaming one renames it on every contact,
 * removing one leaves it on the contacts that have it until they are edited.
 */
class NicheController extends Controller
{
    public function index(): View
    {
        return view('admin.niches.index', [
            'niches' => Niche::query()->orderBy('name')->get(),
            'usage' => Contact::query()->whereNotNull('niche')->selectRaw('niche, count(*) as total')->groupBy('niche')->pluck('total', 'niche'),
            'max' => Niche::MAX,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (Niche::query()->count() >= Niche::MAX) {
            throw ValidationException::withMessages(['name' => 'At most '.Niche::MAX.' niches.']);
        }

        $name = $this->name($request);
        Niche::create(['name' => $name]);

        return redirect()->route('admin.niches.index')->with('success', "Niche \"{$name}\" added.");
    }

    public function update(Request $request, Niche $niche): RedirectResponse
    {
        $old = $niche->name;
        $name = $this->name($request, $niche, 'rename_'.$niche->id);

        if ($name === $old) {
            return redirect()->route('admin.niches.index');
        }

        $changed = DB::transaction(function () use ($niche, $old, $name) {
            $niche->update(['name' => $name]);

            return Contact::query()->where('niche', $old)->update(['niche' => $name]);
        });

        return redirect()->route('admin.niches.index')->with('success', "\"{$old}\" renamed to \"{$name}\"".($changed ? ", also on {$changed} ".($changed === 1 ? 'contact' : 'contacts') : '').'.');
    }

    public function destroy(Niche $niche): RedirectResponse
    {
        $niche->delete();
        $using = Contact::query()->where('niche', $niche->name)->count();

        return redirect()->route('admin.niches.index')->with('success', "Niche \"{$niche->name}\" removed from the list."
            .($using ? " {$using} ".($using === 1 ? 'contact keeps' : 'contacts keep').' it until edited.' : ''));
    }

    /** A trimmed name that no other niche has, in any upper/lower case. */
    private function name(Request $request, ?Niche $niche = null, string $field = 'name'): string
    {
        $request->validate([$field => ['required', 'string', 'max:60']], [], [$field => 'niche name']);
        $name = (string) ContactData::label($request->input($field), 60);

        $taken = Niche::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($niche, fn ($q) => $q->whereKeyNot($niche->id))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages([$field => "\"{$name}\" is already in the list."]);
        }

        return $name;
    }
}
