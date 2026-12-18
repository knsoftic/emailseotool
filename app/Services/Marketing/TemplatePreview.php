<?php

namespace App\Services\Marketing;

use App\Models\Contact;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Webmail\HtmlCleaner;
use Illuminate\Http\Response;

/**
 * A template filled in for a contact (or with sample values) as a page for a
 * sandboxed preview frame. Scripts, forms and outside resources other than
 * https images cannot run or load in it.
 */
class TemplatePreview
{
    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly HtmlCleaner $cleaner,
    ) {}

    public function response(EmailTemplate $template, ?Contact $contact, User $owner): Response
    {
        $email = $this->renderer->render($template, $contact, $owner);
        $subject = htmlspecialchars($email['subject'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $document = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Preview</title>'
            .'<style>html,body{margin:0;padding:0;}body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;font-size:14px;line-height:1.5;color:#212529;background:#fff;word-wrap:break-word;overflow-wrap:anywhere;padding:12px 14px;}'
            .'.subject{font-weight:600;font-size:15px;padding-bottom:10px;margin-bottom:12px;border-bottom:1px solid #dee2e6;}.subject span{font-weight:400;color:#6c757d;}'
            .'img{max-width:100%;height:auto;}table{max-width:100%;}blockquote{margin:0 0 0 .8ex;border-left:2px solid #ccc;padding-left:1ex;color:#555;}</style>'
            .'</head><body><div class="subject"><span>Subject:</span> '.$subject.'</div>'
            .$this->cleaner->clean($email['html'])
            .'</body></html>';

        return response($document, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
