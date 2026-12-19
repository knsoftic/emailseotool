<?php

namespace App\Services\Marketing;

use App\Models\Contact;
use App\Models\Niche;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds contacts from an Excel sheet, a CSV file or rows pasted from Excel /
 * Google Sheets. The first row holds the column names; columns are matched by
 * name, so their order does not matter and unknown columns are ignored.
 * Several email columns (Email 1, Email 2, ...) are all used.
 */
class ContactImporter
{
    public const MAX_ROWS = 5000;

    private const MAX_MESSAGES = 50;

    /** Column names users write → contact field (compared without spaces, dots, dashes, underscores). */
    private const COLUMNS = [
        'website' => ['website', 'url', 'site', 'domain', 'websiteurl', 'siteurl', 'domainname', 'web', 'weblink', 'websitelink', 'sitelink', 'webaddress'],
        'site_name' => ['webname', 'sitename', 'websitename', 'sitetitle', 'title', 'brand'],
        'emails' => ['email', 'emails', 'emailaddress', 'emailaddresses', 'contactemail', 'mail'],
        'contact_name' => ['name', 'contactname', 'contact', 'owner', 'person', 'fullname'],
        'niche' => ['niche', 'niches', 'topic', 'category', 'categories', 'cat'],
        'da' => ['da', 'domainauthority', 'mozda'],
        'dr' => ['dr', 'domainrating', 'ahrefsdr'],
        'spam_score' => ['ss', 'spamscore', 'spam', 'mozspamscore'],
        'performance' => ['performance', 'speed', 'pagespeed', 'perf', 'performancescore'],
        'traffic' => ['traffic', 'monthlytraffic', 'organictraffic', 'visits', 'monthlyvisits'],
        'price' => ['price', 'cost', 'rate', 'gpprice', 'guestpostprice'],
        'link_type' => ['linktype', 'link', 'dofollow', 'follow', 'dofollownofollow', 'followtype', 'nofollow'],
        'post_type' => ['type', 'posttype', 'servicetype', 'service', 'offer', 'articletype'],
        'status' => ['status', 'lead', 'leadstatus', 'temperature'],
        'notes' => ['notes', 'note', 'comments', 'comment', 'remarks'],
    ];

    /** @var list<string> niche names the admin offers */
    private array $niches = [];

    /**
     * From CSV or tab separated text.
     *
     * @return array{added: int, updated: int, skipped: int, messages: list<string>, error: ?string}
     */
    public function import(User $user, string $text, bool $updateExisting): array
    {
        return $this->importRows($user, $this->rows($text), $updateExisting);
    }

    /**
     * From rows of cells (e.g. read from an Excel sheet); the first row holds the column names.
     *
     * @param  list<list<string>>  $rows
     * @param  array<int, string>  $extraColumns  column index => own field name (saved in contacts.extra)
     * @param  int  $firstLine  the number messages give the first data row (2: below the header row)
     * @return array{added: int, updated: int, skipped: int, messages: list<string>, error: ?string}
     */
    public function importRows(User $user, array $rows, bool $updateExisting, array $extraColumns = [], int $firstLine = 2): array
    {
        $result = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'messages' => [], 'error' => null];
        $this->niches = Niche::names();

        while ($rows !== [] && implode('', $rows[0]) === '') {
            array_shift($rows); // empty lines above the header
        }
        if (count($rows) < 2) {
            $result['error'] = 'No contacts found. The first row must hold the column names (for example: Web Name, Web Link, DA, Price) and the contacts follow below it.';

            return $result;
        }

        $columns = $this->columns(array_shift($rows), array_keys($extraColumns));
        $columns['extra'] = $extraColumns;
        if (! isset($columns['website'])) {
            $result['error'] = 'No "Web Link" column found. The first row must hold the column names, one of them "Web Link" (or "website" / "url" / "domain"). Download the sample sheet to see how.';

            return $result;
        }

        if (count($rows) > self::MAX_ROWS) {
            $result['error'] = 'This file has '.number_format(count($rows)).' rows. Import at most '.number_format(self::MAX_ROWS).' at a time.';

            return $result;
        }

        $samples = 0;
        $alreadySaved = 0;
        $overLimit = 0;
        $room = $user->contactRoom(); // null = no limit
        $plan = $this->plan($user, $rows, $columns, $updateExisting, $firstLine);

        DB::transaction(function () use ($user, $plan, $firstLine, &$result, &$samples, &$alreadySaved, &$overLimit, &$room) {
            foreach ($plan as $index => $row) {
                $line = $index + $firstLine;
                $domain = $row['values']['domain'] ?? null;

                if ($row['state'] === 'invalid') {
                    $this->note($result, "Row {$line}: skipped, the website is missing or not a web address.");
                    $result['skipped']++;

                    continue;
                }
                if ($row['state'] === 'sample') {
                    $samples++;
                    $result['skipped']++;

                    continue;
                }
                if ($row['state'] === 'new' && $room !== null) {
                    if ($room <= 0) {
                        $overLimit++;
                        $result['skipped']++;

                        continue;
                    }
                    $room--;
                }

                foreach ($row['notes'] as $note) {
                    $this->note($result, "Row {$line} ({$domain}): {$note}");
                }

                match ($row['state']) {
                    'duplicate' => $this->note($result, "Row {$line}: skipped, {$domain} is already in this file (row {$row['first']})."),
                    'new' => $user->contacts()->create(['status' => $row['values']['status'] ?? 'cold'] + $row['values']),
                    'update' => $this->update($row['contact'], $row['values']),
                    default => null,
                };

                match ($row['state']) {
                    'new' => $result['added']++,
                    'update' => $result['updated']++,
                    'exists' => [$result['skipped']++, $alreadySaved++],
                    'empty' => null,
                    default => $result['skipped']++,
                };
            }
        });

        if ($samples > 0) {
            $this->note($result, ($samples === 1 ? '1 example row' : "{$samples} example rows").' from the sample sheet (example.com) skipped: put your own websites in their place.');
        }

        if ($overLimit > 0) {
            $this->note($result, number_format($overLimit).' new '.($overLimit === 1 ? 'contact was' : 'contacts were').' not added: your plan allows '
                .number_format($user->contact_limit).' contacts. Delete some you no longer need, or ask the administrator for a bigger plan.');
        }

        if ($alreadySaved > 0) {
            $this->note($result, "{$alreadySaved} already in your contacts: skipped (tick \"Update contacts that already exist\" to update them).");
        }

        return $result;
    }

    /**
     * What importing these rows would do, row by row, without saving anything:
     * for the review page. Rows are the data rows; the header row is not included.
     *
     * @param  list<string>  $header  the column names
     * @param  list<list<string>>  $rows
     * @param  array<int, string>  $extraColumns
     * @return array<int, array{state: string, notes: list<string>, domain: ?string, first?: int}>
     */
    public function review(User $user, array $header, array $rows, bool $updateExisting, array $extraColumns = [], int $firstLine = 2): array
    {
        $this->niches = Niche::names();
        $columns = $this->columns($header, array_keys($extraColumns));
        $columns['extra'] = $extraColumns;
        if (! isset($columns['website'])) {
            return [];
        }

        return array_map(fn (array $row) => [
            'state' => $row['state'],
            'notes' => $row['notes'],
            'domain' => $row['values']['domain'] ?? null,
        ] + (isset($row['first']) ? ['first' => $row['first']] : []), $this->plan($user, $rows, $columns, $updateExisting, $firstLine));
    }

    /**
     * Decides each data row: empty, invalid (no website), sample, duplicate (earlier in
     * the file), new, exists (already saved, not updated) or update.
     *
     * @param  list<list<string>>  $rows
     * @param  array<string, array<int, int|string>>  $columns
     * @return array<int, array{state: string, values: array<string, mixed>|null, notes: list<string>, contact?: Contact, first?: int}>
     */
    private function plan(User $user, array $rows, array $columns, bool $updateExisting, int $firstLine = 2): array
    {
        $existing = $user->contacts()->get()->keyBy('domain');
        $seen = [];
        $plan = [];

        foreach ($rows as $index => $cells) {
            if (implode('', $cells) === '') {
                $plan[$index] = ['state' => 'empty', 'values' => null, 'notes' => []];

                continue;
            }

            [$values, $notes] = $this->values($cells, $columns);
            if ($values === null) {
                $plan[$index] = ['state' => 'invalid', 'values' => null, 'notes' => []];

                continue;
            }

            $domain = $values['domain'];
            if (ContactSample::isSample($domain)) {
                $plan[$index] = ['state' => 'sample', 'values' => $values, 'notes' => []];

                continue;
            }

            if (isset($seen[$domain])) {
                $plan[$index] = ['state' => 'duplicate', 'values' => $values, 'notes' => $notes, 'first' => $seen[$domain] + $firstLine];

                continue;
            }
            $seen[$domain] = $index;

            /** @var Contact|null $contact */
            $contact = $existing->get($domain);
            $plan[$index] = match (true) {
                $contact === null => ['state' => 'new', 'values' => $values, 'notes' => $notes],
                ! $updateExisting => ['state' => 'exists', 'values' => $values, 'notes' => $notes],
                default => ['state' => 'update', 'values' => $values, 'notes' => $notes, 'contact' => $contact],
            };
        }

        return $plan;
    }

    /**
     * Filled cells replace the saved values; emails and own fields are added to the saved ones.
     *
     * @param  array<string, mixed>  $values
     */
    private function update(Contact $contact, array $values): void
    {
        $values['emails'] = array_slice(array_values(array_unique([...$contact->emails, ...$values['emails']])), 0, Contact::MAX_EMAILS);
        if ($values['extra'] !== null) {
            $values['extra'] = Contact::cleanExtra(array_merge($contact->extraFields(), $values['extra']));
        }
        unset($values['website'], $values['domain']);
        $contact->fill(array_filter($values, fn ($value) => $value !== null))->save();
    }

    /**
     * The field a column name stands for ("Web Link" → website, "Email 2" → emails), or null.
     */
    public static function fieldFor(string $header): ?string
    {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($header)) ?? '';
        if ($key === '') {
            return null;
        }
        $numbered = preg_replace('/\d+$/', '', $key) ?? $key;
        if (in_array($key, self::COLUMNS['emails'], true) || ($numbered !== $key && in_array($numbered, self::COLUMNS['emails'], true))) {
            return 'emails';
        }
        foreach (self::COLUMNS as $field => $aliases) {
            if (in_array($key, $aliases, true)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Rows of a CSV / semicolon / tab separated text.
     *
     * @return list<list<string>>
     */
    public function textRows(string $text): array
    {
        return $this->rows($text);
    }

    /**
     * CSV, semicolon or tab separated (copied from Excel / Google Sheets), detected from the first line.
     *
     * @return list<list<string>>
     */
    private function rows(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text; // Excel's UTF-8 marker
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));

        $firstLine = strtok($text, "\n") ?: '';
        $delimiter = "\t";
        if (! str_contains($firstLine, "\t")) {
            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);

        $rows = [];
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $rows[] = array_map(fn ($cell) => trim((string) $cell), $cells);
            if (count($rows) > self::MAX_ROWS + 1) {
                $rows[] = []; // enough to report "too many rows"

                break;
            }
        }
        fclose($stream);

        return $rows;
    }

    /**
     * @param  list<string>  $header
     * @param  list<int>  $skip  columns that are own fields
     * @return array<string, list<int>> field => column indexes (one per field, except emails: every email column)
     */
    private function columns(array $header, array $skip = []): array
    {
        $columns = [];

        foreach ($header as $index => $name) {
            if (in_array($index, $skip, true)) {
                continue;
            }
            $key = preg_replace('/[^a-z0-9]/', '', strtolower($name)) ?? '';

            // "Email 1", "Email 2", ...: every one of them holds emails.
            $numbered = preg_replace('/\d+$/', '', $key) ?? $key;
            if (in_array($key, self::COLUMNS['emails'], true) || ($numbered !== $key && in_array($numbered, self::COLUMNS['emails'], true))) {
                $columns['emails'][] = $index;

                continue;
            }

            foreach (self::COLUMNS as $field => $aliases) {
                if (! isset($columns[$field]) && in_array($key, $aliases, true)) {
                    $columns[$field] = [$index];

                    break;
                }
            }
        }

        return $columns;
    }

    /**
     * @param  list<string>  $cells
     * @param  array<string, array<int, int|string>>  $columns
     * @return array{0: array<string, mixed>|null, 1: list<string>}
     */
    private function values(array $cells, array $columns): array
    {
        $cell = fn (string $field): string => isset($columns[$field]) ? trim($cells[$columns[$field][0]] ?? '') : '';
        $notes = [];

        $site = ContactData::website($cell('website'));
        if ($site === null) {
            return [null, []];
        }

        $emails = ContactData::emails(implode(', ', array_filter(array_map(
            fn (int $index) => trim($cells[$index] ?? ''),
            $columns['emails'] ?? []
        ))));
        foreach ($emails['invalid'] as $bad) {
            $notes[] = "\"{$bad}\" is not a valid email, left out.";
        }
        if (count($emails['valid']) > Contact::MAX_EMAILS) {
            $notes[] = 'only the first '.Contact::MAX_EMAILS.' emails were kept.';
        }

        $values = $site + [
            'emails' => array_slice($emails['valid'], 0, Contact::MAX_EMAILS),
            'site_name' => ContactData::label($cell('site_name'), 120),
            'contact_name' => ContactData::label($cell('contact_name'), 120),
            'niche' => Niche::match($cell('niche'), $this->niches),
            'post_type' => ContactData::postType($cell('post_type')),
            'traffic' => ContactData::integer($cell('traffic')),
            'price' => ContactData::price($cell('price')),
            'link_type' => ContactData::linkType($cell('link_type')),
            'status' => ContactData::status($cell('status')),
            'notes' => ContactData::label($cell('notes'), 2000),
            'extra' => null,
        ];

        $extra = [];
        foreach ($columns['extra'] ?? [] as $index => $name) {
            $extra[(string) $name] = (string) ($cells[$index] ?? '');
        }
        $values['extra'] = Contact::cleanExtra($extra);

        foreach (['da' => 'DA', 'dr' => 'DR', 'spam_score' => 'spam score', 'performance' => 'performance'] as $field => $label) {
            $raw = $cell($field);
            $number = ContactData::integer($raw);
            if ($raw !== '' && ($number === null || $number > 100)) {
                $notes[] = "{$label} \"{$raw}\" is not a number from 0 to 100, left empty.";
                $number = null;
            }
            $values[$field] = $number;
        }

        if ($cell('price') !== '' && $values['price'] === null) {
            $notes[] = "price \"{$cell('price')}\" is not a number, left empty.";
        }
        if ($cell('niche') !== '' && $values['niche'] === null) {
            $notes[] = $this->niches === []
                ? "niche \"{$cell('niche')}\" left empty: no niches are set up yet (the admin adds them)."
                : "niche \"{$cell('niche')}\" is not in the niche list, left empty.";
        }
        if ($cell('post_type') !== '' && $values['post_type'] === null) {
            $notes[] = "type \"{$cell('post_type')}\" is not Guest post, Link insertion or Both, left empty.";
        }

        return [$values, $notes];
    }

    /**
     * @param  array{messages: list<string>}  $result
     */
    private function note(array &$result, string $message): void
    {
        if (count($result['messages']) < self::MAX_MESSAGES) {
            $result['messages'][] = $message;
        }
    }
}
