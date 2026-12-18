<?php

namespace App\Http\Controllers\User\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\EmailTemplate;
use App\Services\Marketing\TemplateRenderer;
use App\Services\Webmail\HtmlCleaner;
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

        return redirect()->route('marketing.templates.edit', $template)->with('success', 'Template saved.');
    }

    public function destroy(Request $request, EmailTemplate $template): RedirectResponse
    {
        $this->own($request, $template);

        $template->delete();

        return redirect()->route('marketing.templates.index')->with('success', "Template \"{$template->name}\" deleted.");
    }

    /**
     * The template filled in for a contact (?contact=ID) or with sample values,
     * as a document for the sandboxed preview frame. Scripts cannot run in it.
     */
    public function preview(Request $request, EmailTemplate $template, TemplateRenderer $renderer, HtmlCleaner $cleaner): Response
    {
        $this->own($request, $template);

        $contact = null;
        if ($request->filled('contact')) {
            $contact = Contact::whereKey($request->integer('contact'))
                ->where('user_id', $request->user()->id)
                ->firstOrFail();
        }

        $email = $renderer->render($template, $contact, $request->user());
        $subject = htmlspecialchars($email['subject'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $document = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Preview</title>'
            .'<style>html,body{margin:0;padding:0;}body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;font-size:14px;line-height:1.5;color:#212529;background:#fff;word-wrap:break-word;overflow-wrap:anywhere;padding:12px 14px;}'
            .'.subject{font-weight:600;font-size:15px;padding-bottom:10px;margin-bottom:12px;border-bottom:1px solid #dee2e6;}.subject span{font-weight:400;color:#6c757d;}'
            .'img{max-width:100%;height:auto;}table{max-width:100%;}blockquote{margin:0 0 0 .8ex;border-left:2px solid #ccc;padding-left:1ex;color:#555;}</style>'
            .'</head><body><div class="subject"><span>Subject:</span> '.$subject.'</div>'
            .$cleaner->clean($email['html'])
            .'</body></html>';

        return response($document, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
            'Cache-Control' => 'private, no-store',
        ]);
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
