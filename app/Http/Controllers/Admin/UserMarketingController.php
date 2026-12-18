<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Marketing\TemplatePreview;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The admin (teacher) looks at one student's contacts and templates. Read-only:
 * changes are made by the student, or by the admin through "Login as user".
 */
class UserMarketingController extends Controller
{
    public function contacts(Request $request, User $user): View
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Contact::STATUSES)],
        ]);
        $search = trim((string) $request->query('search', ''));

        $contacts = $user->contacts()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes(mb_strtolower($search), '\\%_').'%';
                $query->where(fn ($q) => $q->where('domain', 'like', $like)
                    ->orWhereRaw('LOWER(emails) like ?', [$like])
                    ->orWhere('site_name', 'like', $like)
                    ->orWhere('niche', 'like', $like));
            })
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.users.contacts', [
            'user' => $user,
            'contacts' => $contacts,
            'counts' => $user->contacts()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n),
            'search' => $search,
        ]);
    }

    public function templates(User $user): View
    {
        return view('admin.users.templates', [
            'user' => $user,
            'templates' => $user->emailTemplates()->latest('updated_at')->paginate(25),
        ]);
    }

    public function template(User $user, EmailTemplate $template): View
    {
        abort_unless($template->user_id === $user->id, 404);

        return view('admin.users.template', ['user' => $user, 'template' => $template]);
    }

    public function preview(User $user, EmailTemplate $template, TemplatePreview $preview): Response
    {
        abort_unless($template->user_id === $user->id, 404);

        return $preview->response($template, null, $user);
    }
}
