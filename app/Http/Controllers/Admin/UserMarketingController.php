<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Marketing\TemplatePreview;
use App\Services\StudentData;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The admin (teacher) looks at one student's contacts and templates. Read-only:
 * changes are made by the student, or by the admin through "Login as user".
 */
class UserMarketingController extends Controller
{
    public function contacts(Request $request, User $user, StudentData $data): View
    {
        return view('admin.users.contacts', ['user' => $user] + $data->contacts($user, $request));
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
