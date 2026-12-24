<?php

namespace App\Http\Controllers\User\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Marketing\SpamChecker;
use App\Services\Marketing\TemplatePreview;
use App\Services\Marketing\TemplateRenderer;
use App\Services\Marketing\TestEmail;
use App\Services\Webmail\HtmlCleaner;
use App\Services\Webmail\WebmailException;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Email marketing: the user's reusable emails with {{placeholders}}.
 * Templates of other users return 404.
 */
class EmailTemplateController extends Controller
{
    /** Longest body accepted (HTML characters). */
    private const MAX_BODY = 200_000;

    /** Contacts offered in the preview list. */
    private const PREVIEW_CONTACTS = 100;

    public function index(Request $request): View
    {
        $templates = $request->user()->emailTemplates()
            ->with('sharedBy:id,name')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('user.marketing.templates.index', ['templates' => $templates]);
    }

    public function create(): View
    {
        return view('user.marketing.templates.create', [
            'template' => new EmailTemplate,
            'placeholders' => TemplateRenderer::PLACEHOLDERS,
        ]);
    }

    public function store(Request $request, HtmlCleaner $cleaner): RedirectResponse
    {
        $template = $request->user()->emailTemplates()->create($this->validated($request, $cleaner));
        Activity::record($request->user(), 'template.created', "Created template \"{$template->name}\"");

        return redirect()->route('marketing.templates.edit', $template)->with('success', 'Template saved.');
    }

    public function edit(Request $request, EmailTemplate $template): View
    {
        $this->own($request, $template);

        return view('user.marketing.templates.edit', [
            'template' => $template,
            'accounts' => $request->user()->emailAccounts()->with('domain')->orderBy('email')->get()
                ->filter(fn (EmailAccount $a) => $a->canSend())->values(),
            'placeholders' => TemplateRenderer::PLACEHOLDERS,
            'contacts' => $request->user()->contacts()
                ->orderBy('domain')
                ->limit(self::PREVIEW_CONTACTS)
                ->get(['id', 'domain']),
        ]);
    }

    public function update(Request $request, EmailTemplate $template, HtmlCleaner $cleaner): RedirectResponse
    {
        $this->own($request, $template);

        $template->update($this->validated($request, $cleaner, $template));
        Activity::record($request->user(), 'template.updated', "Edited template \"{$template->name}\"");

        return redirect()->route('marketing.templates.edit', $template)->with('success', 'Template saved.');
    }

    public function destroy(Request $request, EmailTemplate $template): RedirectResponse
    {
        $this->own($request, $template);

        $template->delete();
        Activity::record($request->user(), 'template.deleted', "Deleted template \"{$template->name}\"");

        return redirect()->route('marketing.templates.index')->with('success', "Template \"{$template->name}\" deleted.");
    }

    /**
     * The template filled in for a contact (?contact=ID) or with sample values,
     * as a document for the sandboxed preview frame. Scripts cannot run in it.
     */
    public function preview(Request $request, EmailTemplate $template, TemplatePreview $preview): Response
    {
        $this->own($request, $template);

        $contact = null;
        if ($request->filled('contact')) {
            $contact = Contact::whereKey($request->integer('contact'))
                ->where('user_id', $request->user()->id)
                ->firstOrFail();
        }

        return $preview->response($template, $contact, $request->user());
    }

    /**
     * Sends the saved template to the user's own login email (from one of
     * their mailboxes), filled in for a contact or with sample values.
     */
    public function sendTest(Request $request, EmailTemplate $template, TestEmail $test): JsonResponse|RedirectResponse
    {
        $this->own($request, $template);
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'email_account_id' => ['required', 'integer'],
            'contact' => ['nullable', 'integer'],
        ], ['email_account_id.required' => 'Choose the mailbox to send the test from.']);

        $account = $user->emailAccounts()->with('domain')->whereKey($data['email_account_id'])->first();
        $contact = isset($data['contact']) ? $user->contacts()->whereKey($data['contact'])->first() : null;
        if ($account === null || (isset($data['contact']) && $contact === null)) {
            throw ValidationException::withMessages(['email_account_id' => 'Choose one of your own mailboxes and contacts.']);
        }

        try {
            $warning = $test->send($user, $template, $account, $contact);
        } catch (WebmailException $e) {
            $error = 'The test email was not sent: '.$e->getMessage();

            return $request->expectsJson()
                ? response()->json(['message' => $error], 422)
                : back()->with('error', $error);
        }

        Activity::record($user, 'template.test', "Sent a test of template \"{$template->name}\" to {$user->email}");
        $message = "Test email sent from {$account->email} to {$user->email}. Check that inbox (and its spam folder) in a minute."
            .($warning !== null ? ' '.$warning : '');

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message);
    }

    /** Another user's template does not exist for this user. */
    private function own(Request $request, EmailTemplate $template): void
    {
        abort_unless($template->user_id === $request->user()->id, 404);
    }

    /**
     * @return array{name: string, subject: string, body: string}
     */
    /**
     * The chance that an email with this subject and text lands in spam, with
     * what raises it (checked live while the template is written).
     */
    public function spamCheck(Request $request, SpamChecker $checker): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:'.self::MAX_BODY],
        ]);

        return response()->json($checker->check((string) ($data['subject'] ?? ''), (string) ($data['body'] ?? '')));
    }

    private function validated(Request $request, HtmlCleaner $cleaner, ?EmailTemplate $template = null): array
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('email_templates', 'name')
                    ->where('user_id', $request->user()->id)
                    ->ignore($template?->id),
            ],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:'.self::MAX_BODY],
        ], [
            'name.unique' => 'You already have a template with this name.',
            'body.required' => 'Write the text of the email.',
            'body.max' => 'The email text is too long.',
        ]);

        $body = $cleaner->clean($data['body']);

        $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_replace('/[\s\x{00A0}]+/u', '', $text) === '') {
            throw ValidationException::withMessages(['body' => 'Write the text of the email.']);
        }

        return [
            'name' => trim($data['name']),
            'subject' => trim($data['subject']),
            'body' => $body,
        ];
    }
}
