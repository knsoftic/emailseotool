<?php

namespace App\Services\Webmail;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Makes email HTML safe: received mail before it is shown, and what a user writes
 * before it is sent or saved. Scripts, event handlers, forms, frames and unsafe
 * links are removed; layout (tables, inline styles) is kept.
 */
class HtmlCleaner
{
    private const ELEMENTS_WITH_LAYOUT = ['table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'div', 'span', 'p', 'img', 'font', 'center', 'col', 'colgroup'];

    private const LAYOUT_ATTRIBUTES = ['style', 'align', 'valign', 'width', 'height', 'bgcolor', 'border', 'cellpadding', 'cellspacing', 'colspan', 'rowspan', 'color', 'face', 'size', 'dir', 'lang'];

    private ?HtmlSanitizer $sanitizer = null;

    /**
     * A received message as a complete HTML document for the reading pane's
     * sandboxed frame. Remote images and styles only load when $showImages is true.
     *
     * @return array{document: string, hasRemoteContent: bool}
     */
    public function readingDocument(MailMessage $message, bool $showImages): array
    {
        $body = $message->html !== null && trim($message->html) !== ''
            ? $this->inlineImages($message->html, $message->inlineImages)
            : $this->textToHtml((string) $message->text);

        $clean = $this->clean($body);
        $hasRemote = (bool) preg_match('/(?:src\s*=\s*["\']?|url\(\s*["\']?)(?:https?:)?\/\//i', $clean);

        $images = $showImages ? 'data: https: http:' : 'data:';
        $csp = "default-src 'none'; style-src 'unsafe-inline'; img-src {$images}; font-src data:; base-uri 'none'; form-action 'none'";

        $document = '<!DOCTYPE html><html><head><meta charset="utf-8">'
            .'<meta http-equiv="Content-Security-Policy" content="'.$csp.'">'
            .'<style>html,body{margin:0;padding:0;}body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;font-size:14px;line-height:1.5;color:#212529;word-wrap:break-word;overflow-wrap:anywhere;}'
            .'img{max-width:100%;height:auto;}table{max-width:100%;}pre{white-space:pre-wrap;}blockquote{margin:0 0 0 .8ex;border-left:2px solid #ccc;padding-left:1ex;color:#555;}</style>'
            .'</head><body>'.$clean.'</body></html>';

        return ['document' => $document, 'hasRemoteContent' => $hasRemote];
    }

    /** HTML the user wrote (or a quoted message) made safe for sending. */
    public function clean(string $html): string
    {
        return $this->sanitizer()->sanitize($html);
    }

    /** Plain text with line breaks and clickable links, as HTML. */
    public function textToHtml(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $linked = preg_replace(
            '~\bhttps?://[^\s<>"\']+[^\s<>"\'.,;:!?)\]]~i',
            '<a href="$0">$0</a>',
            $escaped
        ) ?? $escaped;

        return '<div style="white-space:pre-wrap">'.$linked.'</div>';
    }

    /** Plain text version of an HTML body (the text part of a sent email). */
    public function toText(string $html): string
    {
        $html = preg_replace('#<(style|script|head)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $html = preg_replace('#</(p|div|h[1-6]|li|tr|blockquote)>#i', "\n", $html) ?? $html;
        $html = preg_replace('#<li[^>]*>#i', '- ', $html) ?? $html;
        $html = preg_replace('#<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    /** Replaces cid: references with the images themselves (data: URIs). */
    private function inlineImages(string $html, array $images): string
    {
        foreach ($images as $contentId => $dataUri) {
            $html = str_ireplace('cid:'.$contentId, $dataUri, $html);
        }

        return $html;
    }

    private function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer !== null) {
            return $this->sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowMediaSchemes(['http', 'https', 'data', 'cid'])
            ->allowRelativeLinks(false)
            ->allowRelativeMedias(false)
            ->forceAttribute('a', 'target', '_blank')
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(5_000_000);

        foreach (['font', 'center'] as $element) {
            $config = $config->allowElement($element);
        }
        foreach (self::LAYOUT_ATTRIBUTES as $attribute) {
            $config = $config->allowAttribute($attribute, self::ELEMENTS_WITH_LAYOUT);
        }
        $config = $config->allowAttribute('style', '*');

        return $this->sanitizer = new HtmlSanitizer($config);
    }
}
