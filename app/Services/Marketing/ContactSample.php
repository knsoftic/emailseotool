<?php

namespace App\Services\Marketing;

use App\Models\Contact;
use App\Models\Niche;
use App\Support\Xlsx\XlsxWriter;

/**
 * The sample sheet users download, fill in and import: the columns in the
 * order users work with them, three example rows and drop-down lists. The
 * example rows use example.com addresses (reserved for examples), and the
 * import skips them, so a forgotten example never becomes a contact.
 */
class ContactSample
{
    public const HEADERS = [
        'Web Name', 'Web Link', 'Type', 'DA', 'DR', 'SS', 'Price', 'Traffic', 'Dofollow / Nofollow', 'Niche',
        'Email 1', 'Email 2', 'Email 3', 'Status', 'Notes',
    ];

    public const DOMAINS = ['tech-today.example.com', 'food-notes.example.com', 'news-desk.example.org'];

    private const WIDTHS = [22, 34, 16, 7, 7, 7, 9, 11, 20, 18, 30, 30, 30, 10, 40];

    public static function isSample(string $domain): bool
    {
        return in_array(strtolower($domain), self::DOMAINS, true);
    }

    /**
     * @param  list<string>  $niches
     * @return list<list<string|int>>
     */
    public function rows(array $niches): array
    {
        $niche = fn (int $i, string $fallback) => $niches[$i] ?? $niches[0] ?? $fallback;

        return [
            self::HEADERS,
            ['Tech Today', 'https://tech-today.example.com', 'Guest post', 45, 52, 3, 120, 25000, 'Dofollow', $niche(0, 'General'),
                'editor@tech-today.example.com', 'ads@tech-today.example.com', '', 'Hot', 'Replies within a day'],
            ['Food Notes', 'food-notes.example.com', 'Link insertion', 30, 28, 8, 60, 8000, 'Nofollow', $niche(1, 'Food'),
                'info@food-notes.example.com', '', '', 'Cold', ''],
            ['News Desk', 'https://news-desk.example.org', 'Both', 62, 70, 1, 250, 120000, 'Dofollow', $niche(2, 'News'),
                'desk@news-desk.example.org', 'sales@news-desk.example.org', 'owner@news-desk.example.org', 'Warm', 'Asked for our price list'],
        ];
    }

    /** The sample as an Excel workbook. */
    public function xlsx(): string
    {
        $niches = Niche::names();
        $types = array_values(Contact::POST_TYPES);
        $links = ['Dofollow', 'Nofollow'];
        $statuses = ['Hot', 'Warm', 'Cold'];

        $lists = [['Niche', 'Type', 'Dofollow / Nofollow', 'Status']];
        for ($i = 0; $i < max(count($niches), 3); $i++) {
            $lists[] = [$niches[$i] ?? '', $types[$i] ?? '', $links[$i] ?? '', $statuses[$i] ?? ''];
        }

        $dropDowns = [
            ['column' => 2, 'values' => $types],
            ['column' => 8, 'values' => $links],
            ['column' => 13, 'values' => $statuses],
        ];
        if ($niches !== []) {
            // A warning, not a stop: a niche the admin adds later can still be typed.
            $dropDowns[] = ['column' => 9, 'range' => 'Lists!$A$2:$A$'.(count($niches) + 1), 'strict' => false];
        }

        return (new XlsxWriter)
            ->sheet('Contacts', $this->rows($niches), [
                'header' => true,
                'freeze' => true,
                'widths' => self::WIDTHS,
                'lists' => $dropDowns,
                'numbers' => [
                    ['column' => 3, 'min' => 0, 'max' => 100],
                    ['column' => 4, 'min' => 0, 'max' => 100],
                    ['column' => 5, 'min' => 0, 'max' => 100],
                ],
            ])
            ->sheet('How to fill', $this->help($niches), ['header' => true, 'widths' => [22, 90], 'bold_first_column' => true, 'wrap' => [1]])
            ->sheet('Lists', $lists, ['header' => true, 'widths' => [24, 18, 20, 10]])
            ->build();
    }

    /** The sample as CSV (UTF-8 with the marker Excel needs). */
    public function csv(): string
    {
        $stream = fopen('php://temp', 'r+');
        foreach ($this->rows(Niche::names()) as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }
        rewind($stream);
        $content = "\xEF\xBB\xBF".stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    /**
     * @param  list<string>  $niches
     * @return list<list<string>>
     */
    private function help(array $niches): array
    {
        return [
            ['Column', 'What to write'],
            ['How to use', '1. Write one website per row on the "Contacts" sheet. 2. The three example rows (example.com) are skipped on import: write over them or delete them. 3. Save the file and upload it on Contacts → Import. Column order does not matter; only Web Link is required.'],
            ['Web Name', 'The site\'s name, e.g. Tech Today. Empty: the domain is shown.'],
            ['Web Link', 'Required. example.com or a full address like https://example.com/blog.'],
            ['Type', 'What the site sells: Guest post, Link insertion, or Both. GP and LI work too.'],
            ['DA', 'Domain Authority (Moz), a whole number 0–100.'],
            ['DR', 'Domain Rating (Ahrefs), a whole number 0–100.'],
            ['SS', 'Spam Score (Moz) in %, a whole number 0–100, without the % sign.'],
            ['Price', 'The site\'s price, e.g. 120 or $120. Leave empty if they have not told you yet.'],
            ['Traffic', 'Monthly visitors: 25000, 25,000 or 25k.'],
            ['Dofollow / Nofollow', 'Dofollow or Nofollow (DF / NF work too).'],
            ['Niche', $niches === []
                ? 'One niche from the admin\'s list. The list is still empty: ask your admin to add niches, or leave this empty.'
                : 'One of: '.implode(', ', $niches).'. A niche not on the list is left empty (the admin adds niches).'],
            ['Email 1 – Email 3', 'The site\'s emails, one per cell. More than three? Write several in one cell, separated by commas. Up to '.Contact::MAX_EMAILS.' per site.'],
            ['Status', 'Hot (ready to work with you), Warm (talking) or Cold (not contacted yet). Empty = Cold.'],
            ['Notes', 'Anything worth remembering: guidelines, payment method, replies.'],
            ['Other columns', 'Also understood: Contact name, Performance (PageSpeed 0–100). Columns with other names are ignored.'],
        ];
    }
}
