<?php

namespace App\Services\Marketing;

use App\Models\Contact;
use App\Models\EmailTemplate;
use App\Models\User;

/**
 * Fills a template's {{placeholders}} from a contact. Used for the preview and,
 * later, for each email of a campaign, so it does not depend on the request.
 *
 * Placeholders are case-insensitive and may contain spaces ({{ Name }}). Values
 * are escaped in the HTML body and plain in the subject. Unknown placeholders
 * stay as written, so a typo is visible in the preview.
 */
class TemplateRenderer
{
    /** Placeholder => what it is filled with (shown in the editor). */
    public const PLACEHOLDERS = [
        'name' => 'Contact name ("there" when empty)',
        'site_name' => 'Web name (the domain when empty)',
        'website' => 'Website URL',
        'domain' => 'Domain, e.g. example.com',
        'niche' => 'Niche',
        'price' => 'Price',
        'da' => 'Domain Authority (DA)',
        'dr' => 'Domain Rating (DR)',
        'sender_name' => 'Your name',
    ];

    /** Used for the preview when no contact is chosen. */
    public const SAMPLE = [
        'name' => 'Alex',
        'site_name' => 'Tech Today',
        'website' => 'https://example.com',
        'domain' => 'example.com',
        'category' => 'Technology',
        'niche' => 'SEO',
        'price' => '150',
        'da' => '45',
        'dr' => '52',
    ];

    /**
     * @return array{subject: string, html: string}
     */
    public function render(EmailTemplate $template, ?Contact $contact, User $user): array
    {
        $values = $this->values($contact, $user);

        return [
            'subject' => $this->fill($template->subject, $values, false),
            'html' => $this->fill($template->body, $values, true),
        ];
    }

    /**
     * The value of every placeholder for this contact (or the sample values).
     *
     * @return array<string, string>
     */
    public function values(?Contact $contact, User $user): array
    {
        $values = $contact === null ? self::SAMPLE : [
            'name' => trim((string) $contact->contact_name) !== '' ? trim((string) $contact->contact_name) : 'there',
            'site_name' => $contact->displayName(),
            'website' => (string) $contact->website,
            'domain' => (string) $contact->domain,
            'category' => (string) ($contact->category ?: $contact->niche), // templates written before niches replaced categories
            'niche' => (string) $contact->niche,
            'price' => $contact->price === null ? '' : $this->price((string) $contact->price),
            'da' => $contact->da === null ? '' : (string) $contact->da,
            'dr' => $contact->dr === null ? '' : (string) $contact->dr,
        ];

        $values['sender_name'] = (string) $user->name;

        return $values;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function fill(string $text, array $values, bool $html): string
    {
        return preg_replace_callback('/\{\{\s*([A-Za-z_]+)\s*\}\}/', function (array $match) use ($values, $html) {
            $key = strtolower($match[1]);

            if (! array_key_exists($key, $values)) {
                return $match[0];
            }

            return $html ? htmlspecialchars($values[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $values[$key];
        }, $text) ?? $text;
    }

    /** 150.00 → 150, 99.50 → 99.50 */
    private function price(string $price): string
    {
        return str_ends_with($price, '.00') ? substr($price, 0, -3) : $price;
    }
}
