<?php

namespace App\Http\Controllers\User\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\EmailTemplate;
use App\Services\Marketing\TemplatePreview;
use App\Services\Marketing\TemplateRenderer;
use App\Services\Webmail\HtmlCleaner;
use App\Support\Activity;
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

    /** Another user's template does not exist for this user. */
    private function own(Request $request, EmailTemplate $template): void
    {
        abort_unless($template->user_id === $request->user()->id, 404);
    }

    /**
     * @return array{name: string, subject: string, body: string}
     */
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
