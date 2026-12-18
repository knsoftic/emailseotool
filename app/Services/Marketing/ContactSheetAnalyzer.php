<?php

namespace App\Services\Marketing;

use App\Models\Niche;

/**
 * Reads any contacts file - an Excel sheet, CSV, tab separated rows or plain
 * text - and works out what each column holds, from the column names and,
 * when they say nothing, from the values. The user checks the result on the
 * review page before anything is saved.
 */
final class ContactSheetAnalyzer
{
    /** What a column can be saved as. */
    public const FIELDS = [
        'website' => 'Web Link',
        'site_name' => 'Web Name',
        'emails' => 'Email',
        'contact_name' => 'Contact name',
        'niche' => 'Niche',
        'post_type' => 'Type (GP / LI)',
        'da' => 'DA',
        'dr' => 'DR',
        'spam_score' => 'SS (spam score)',
        'performance' => 'Performance',
        'traffic' => 'Traffic',
        'price' => 'Price',
        'link_type' => 'Dofollow / Nofollow',
        'status' => 'Status',
        'notes' => 'Notes',
        'extra' => 'Your own field',
        'skip' => 'Don\'t import',
    ];

    /** Fields only one column can be saved as (emails and own fields can be several). */
    public const ONCE = [
        'website', 'site_name', 'contact_name', 'niche', 'post_type', 'da', 'dr',
        'spam_score', 'performance', 'traffic', 'price', 'link_type', 'status', 'notes',
    ];

    /** The column name the importer understands for each field. */
    public const HEADERS = [
        'website' => 'Web Link', 'site_name' => 'Web Name', 'emails' => 'Email', 'contact_name' => 'Contact name',
        'niche' => 'Niche', 'post_type' => 'Type', 'da' => 'DA', 'dr' => 'DR', 'spam_score' => 'SS',
        'performance' => 'Performance', 'traffic' => 'Traffic', 'price' => 'Price', 'link_type' => 'Link type',
        'status' => 'Status', 'notes' => 'Notes',
    ];

    /** Free mail providers: their domain is not the contact's website. */
    private const FREE_MAIL = [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'yahoo.co.in', 'ymail.com', 'hotmail.com',
        'hotmail.co.uk', 'outlook.com', 'live.com', 'msn.com', 'icloud.com', 'me.com', 'mac.com', 'aol.com',
        'proton.me', 'protonmail.com', 'zoho.com', 'zohomail.com', 'gmx.com', 'gmx.de', 'mail.com', 'yandex.com',
        'yandex.ru', 'mail.ru', 'rediffmail.com', 'qq.com', '163.com', 'web.de', 'tutanota.com',
    ];

    private const EMAIL_PATTERN = '/[a-z0-9._%+\'-]+@[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,24}/i';

    private const SITE_PATTERN = '~(?<![@\w.-])(?:https?://)?(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,24}(?:/[^\s,;"\'<>()]*)?~i';

    /** @var list<string> */
    private array $niches = [];

    /**
     * @param  list<list<mixed>>  $rows  cells as read from the file
     * @return array{error: ?string, kind: string, has_header: bool, columns: list<array{header: string, field: string, name: string, how: string}>, rows: list<list<string>>, notes: list<string>}
     */
    public function analyze(array $rows): array
    {
        $this->niches = Niche::names();
        $result = ['error' => null, 'kind' => 'table', 'has_header' => false, 'columns' => [], 'rows' => [], 'notes' => []];

        $rows = $this->clean($rows);
        if ($rows === []) {
            return ['error' => 'No contacts found: the file is empty.'] + $result;
        }
        if (count($rows) > ContactImporter::MAX_ROWS + 1) {
            return ['error' => 'This file has '.number_format(count($rows)).' rows. Import at most '.number_format(ContactImporter::MAX_ROWS).' at a time.'] + $result;
        }

        $width = max(array_map('count', $rows));
        $headerAt = $this->headerRow($rows);

        if ($width === 1 && ! $this->listOfWebsites($rows, $headerAt)) {
            return $this->lines($rows, $result);
        }

        $table = $this->table($rows, $headerAt, $width, $result);
        if ($table['error'] === null && $this->websiteShare($table) < 0.5) {
            // The columns made no sense (no web link, or one that holds no websites): read every row as text.
            $lines = $this->lines(array_map(fn ($row) => [implode(', ', array_filter($row, fn ($c) => $c !== ''))], $rows), $result);
            if ($lines['error'] === null) {
                return $lines;
            }
            $table['error'] = 'No web links found. Put each website in a column named "Web Link", or download the sample sheet to see how.';
        }

        return $table;
    }

    /**
     * Trimmed text cells, without empty rows, empty columns and trailing empty cells.
     *
     * @param  list<list<mixed>>  $rows
     * @return list<list<string>>
     */
    private function clean(array $rows): array
    {
        $clean = [];
        foreach ($rows as $row) {
            $cells = array_map(fn ($cell) => trim(str_replace("\u{a0}", ' ', (string) $cell)), array_values((array) $row));
            if (implode('', $cells) !== '') {
                $clean[] = $cells;
            }
        }
        if ($clean === []) {
            return [];
        }

        $used = [];
        foreach ($clean as $cells) {
            foreach ($cells as $i => $cell) {
                if ($cell !== '') {
                    $used[$i] = true;
                }
            }
        }
        ksort($used);
        $keep = array_keys($used);

        return array_map(fn ($cells) => array_map(fn ($i) => $cells[$i] ?? '', $keep), $clean);
    }

    /**
     * The row holding the column names (the sheet may have a title above it), or null.
     *
     * @param  list<list<string>>  $rows
     */
    private function headerRow(array $rows): ?int
    {
        $best = null;
        $bestScore = 0;
        foreach (array_slice($rows, 0, 10) as $i => $cells) {
            if ($this->dataCells($cells) > 0) {
                continue;
            }
            $score = count(array_filter($cells, fn ($cell) => $cell !== '' && $this->fieldFromName($cell) !== null));
            if ($score > $bestScore) {
                [$best, $bestScore] = [$i, $score];
            }
        }
        if ($best !== null) {
            return $best;
        }

        // Unknown names: a first row of words above rows that hold websites or emails.
        if (count($rows) > 1 && $this->dataCells($rows[0]) === 0 && $this->dataCells($rows[1]) > 0) {
            return 0;
        }

        return null;
    }

    /** @param list<string> $cells */
    private function dataCells(array $cells): int
    {
        return count(array_filter($cells, fn ($cell) => $cell !== '' && (
            str_contains($cell, '@') || $this->isWebsite($cell) || ContactData::integer($cell) !== null || preg_match('/^[$€£]\s?\d/', $cell)
        )));
    }

    /**
     * Share of rows whose web link column holds a website (0 without one).
     *
     * @param  array{columns: list<array{field: string}>, rows: list<list<string>>}  $table
     */
    private function websiteShare(array $table): float
    {
        $index = array_search('website', array_column($table['columns'], 'field'), true);
        if ($index === false || $table['rows'] === []) {
            return 0.0;
        }
        $values = array_column($table['rows'], $index);

        return count(array_filter($values, fn ($v) => ContactData::website($v) !== null)) / count($values);
    }

    /** @param list<list<string>> $rows */
    private function listOfWebsites(array $rows, ?int $headerAt): bool
    {
        if ($headerAt !== null && $this->fieldFromName($rows[$headerAt][0]) === 'website') {
            return true;
        }
        $values = array_column(array_slice($rows, $headerAt === null ? 0 : $headerAt + 1, 300), 0);

        return $values !== [] && count(array_filter($values, fn ($v) => $this->isWebsite($v))) / count($values) >= 0.6;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function table(array $rows, ?int $headerAt, int $width, array $result): array
    {
        $header = $headerAt === null ? [] : $rows[$headerAt];
        $data = array_values(array_map(
            fn ($cells) => array_pad(array_slice($cells, 0, $width), $width, ''),
            array_slice($rows, $headerAt === null ? 0 : $headerAt + 1)
        ));
        if ($data === []) {
            return ['error' => 'Only column names found: put your contacts in the rows below them.'] + $result;
        }
        if ($headerAt > 0) {
            $result['notes'][] = ($headerAt === 1 ? 'Row 1 is' : "Rows 1–{$headerAt} are").' above the column names, left out.';
        }
        if ($headerAt === null) {
            $result['notes'][] = 'The file has no column names, so each column was guessed from its values.';
        }

        $columns = [];
        $taken = [];
        for ($i = 0; $i < $width; $i++) {
            $name = $header[$i] ?? '';
            $columns[$i] = ['header' => $name !== '' ? mb_substr($name, 0, 60) : 'Column '.$this->letter($i), 'field' => '', 'name' => '', 'how' => ''];
            $field = $name !== '' ? $this->fieldFromName($name) : null;
            if ($field !== null && (! in_array($field, self::ONCE, true) || ! isset($taken[$field]))) {
                $columns[$i]['field'] = $field;
                $columns[$i]['how'] = 'name';
                $taken[$field] = true;
            }
        }

        foreach ($columns as $i => $column) {
            if ($column['field'] !== '') {
                continue;
            }
            $values = array_values(array_filter(array_column(array_slice($data, 0, 300), $i), fn ($v) => $v !== ''));
            $field = $this->fieldFromValues($values, $header !== [], $taken);
            if ($field !== null) {
                $columns[$i]['field'] = $field;
                $columns[$i]['how'] = 'values';
                $taken[$field] = true;
            } else {
                $columns[$i]['field'] = ($header[$i] ?? '') !== '' ? 'extra' : 'skip';
            }
        }

        // No web link column but emails: the website is the email's domain (not for Gmail and the like).
        $emailColumns = array_keys(array_filter($columns, fn ($c) => $c['field'] === 'emails'));
        if (! isset($taken['website']) && $emailColumns !== []) {
            $found = 0;
            foreach ($data as $r => $cells) {
                $site = '';
                foreach ($emailColumns as $i) {
                    $site = $this->siteFromEmails(ContactData::emails($cells[$i])['valid']);
                    if ($site !== '') {
                        break;
                    }
                }
                $data[$r][] = $site;
                $found += $site !== '' ? 1 : 0;
            }
            if ($found > 0) {
                $columns[] = ['header' => 'Web Link (from email)', 'field' => 'website', 'name' => '', 'how' => 'email'];
                $taken['website'] = true;
                $result['notes'][] = 'No web link column: the website was taken from each email address. Gmail and other free mail addresses don\'t give one, fill those in yourself.';
            } else {
                $data = array_map(fn ($cells) => array_slice($cells, 0, $width), $data);
            }
        }

        $result['has_header'] = $header !== [];
        $result['columns'] = $this->ownFieldNames(array_values($columns));
        $result['rows'] = $data;

        return $result;
    }

    /**
     * Plain text: one contact per line; websites, emails, DA, DR and price are picked out of it.
     *
     * @param  list<list<string>>  $rows
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function lines(array $rows, array $result): array
    {
        $out = [];
        $skipped = 0;
        $fromEmail = 0;
        $has = ['da' => false, 'dr' => false, 'price' => false];

        foreach ($rows as $cells) {
            $line = trim(implode(' ', $cells));
            preg_match_all(self::EMAIL_PATTERN, $line, $m);
            $emails = ContactData::emails($m[0])['valid'];

            $site = '';
            $rest = preg_replace(self::EMAIL_PATTERN, ' ', $line) ?? $line;
            if (preg_match_all(self::SITE_PATTERN, $rest, $found)) {
                foreach ($found[0] as $candidate) {
                    if (ContactData::website(rtrim($candidate, '.')) !== null) {
                        $site = rtrim($candidate, '.');

                        break;
                    }
                }
            }
            if ($site === '' && ($site = $this->siteFromEmails($emails)) !== '') {
                $fromEmail++;
            }
            if ($site === '' && $emails === []) {
                $skipped++;

                continue;
            }

            $da = preg_match('/\bDA\s*[:=\-]?\s*(\d{1,3})\b/i', $line, $d) ? $d[1] : '';
            $dr = preg_match('/\bDR\s*[:=\-]?\s*(\d{1,3})\b/i', $line, $d) ? $d[1] : '';
            $price = preg_match('/(?:\$|usd|pkr|rs\.?|€|£)\s?(\d[\d,]*(?:\.\d+)?)|(\d[\d,]*(?:\.\d+)?)\s?(?:\$|usd|dollars?)\b/i', $line, $p)
                ? ($p[1] !== '' ? $p[1] : ($p[2] ?? '')) : '';
            $has['da'] = $has['da'] || $da !== '';
            $has['dr'] = $has['dr'] || $dr !== '';
            $has['price'] = $has['price'] || $price !== '';

            $out[] = ['website' => $site, 'emails' => implode(', ', $emails), 'da' => $da, 'dr' => $dr, 'price' => $price, 'line' => mb_substr($line, 0, 500)];
        }

        if ($out === []) {
            return ['error' => 'No websites or emails found in this file.'] + $result;
        }

        $keys = array_values(array_filter(['website', 'emails', 'da', 'dr', 'price', 'line'], fn ($key) => ! isset($has[$key]) || $has[$key]));
        $headers = ['website' => 'Web Link', 'emails' => 'Email', 'da' => 'DA', 'dr' => 'DR', 'price' => 'Price', 'line' => 'Line from the file'];

        $result['kind'] = 'lines';
        $result['columns'] = array_map(fn ($key) => [
            'header' => $headers[$key], 'field' => $key === 'line' ? 'skip' : $key, 'name' => '', 'how' => 'text',
        ], $keys);
        $result['rows'] = array_map(fn ($row) => array_map(fn ($key) => $row[$key], $keys), $out);
        $result['notes'][] = 'Read as text: the websites and emails were picked out of each line. "Line from the file" is not imported; set it to Notes to keep it.';
        if ($fromEmail > 0) {
            $result['notes'][] = "{$fromEmail} ".($fromEmail === 1 ? 'website was' : 'websites were').' taken from the email address.';
        }
        if ($skipped > 0) {
            $result['notes'][] = "{$skipped} ".($skipped === 1 ? 'line has' : 'lines have').' no website or email, left out.';
        }

        return $result;
    }

    /** The field a column name stands for: the importer's names first, then words in it. */
    public function fieldFromName(string $name): ?string
    {
        $field = ContactImporter::fieldFor($name);
        if ($field !== null) {
            return $field;
        }

        $words = preg_split('/[^a-z0-9]+/', strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $key = implode('', $words);
        $has = fn (string ...$parts) => array_filter($parts, fn ($part) => str_contains($key, $part)) !== [];
        $word = fn (string ...$options) => array_intersect($words, $options) !== [];

        return match (true) {
            $key === '' || strlen($key) > 40 || count($words) > 5 => null,
            $has('email', 'mail') => 'emails',
            $has('spam') || $word('ss') => 'spam_score',
            $has('domainauthority') || $word('da') => 'da',
            $has('domainrating') || $word('dr') => 'dr',
            $has('traffic', 'visit', 'visitor', 'pageview') => 'traffic',
            $has('price', 'cost', 'charge', 'fee', 'budget') || $word('rate', 'rates') => 'price',
            $has('follow', 'linktype', 'rel') => 'link_type',
            $has('niche', 'categor', 'topic', 'industry') => 'niche',
            $has('posttype', 'service', 'offer') || $word('type', 'gp', 'li') => 'post_type',
            $has('speed', 'performance', 'lighthouse') => 'performance',
            $has('status', 'lead', 'temperature') => 'status',
            $has('note', 'comment', 'remark', 'detail') => 'notes',
            $has('site', 'web', 'domain', 'url', 'link', 'blog') && $has('name', 'title', 'brand') => 'site_name',
            $has('site', 'web', 'domain', 'url', 'link', 'blog') => 'website',
            $has('name', 'contact', 'owner', 'person', 'editor') => 'contact_name',
            default => null,
        };
    }

    /**
     * The field a column's values look like, or null.
     *
     * @param  list<string>  $values
     * @param  array<string, true>  $taken
     */
    private function fieldFromValues(array $values, bool $named, array $taken): ?string
    {
        $count = count($values);
        if ($count === 0) {
            return null;
        }
        $share = fn (callable $test) => count(array_filter($values, $test)) / $count;
        $free = fn (string $field) => ! isset($taken[$field]) || ! in_array($field, self::ONCE, true);

        $checks = [
            'emails' => fn ($v) => str_contains($v, '@') && ($e = ContactData::emails($v))['valid'] !== [] && $e['invalid'] === [],
            'website' => fn ($v) => $this->isWebsite($v),
            'link_type' => fn ($v) => strlen($v) <= 15 && ContactData::linkType($v) !== null,
            'status' => fn ($v) => in_array(strtolower($v), ['hot', 'warm', 'cold'], true),
            'niche' => fn ($v) => $this->niches !== [] && Niche::match($v, $this->niches) !== null,
            'post_type' => fn ($v) => strlen($v) <= 30 && ! is_numeric($v) && ContactData::postType($v) !== null,
            'price' => fn ($v) => (bool) preg_match('/^\s*(?:[$€£]|usd|pkr|rs\.?)\s?\d|\d\s?(?:[$€£]|usd)\s*$/i', $v),
        ];
        foreach ($checks as $field => $test) {
            if ($free($field) && $share($test) >= 0.6) {
                return $field;
            }
        }

        if ($share(fn ($v) => ContactData::integer($v) !== null) >= 0.8) {
            $numbers = array_filter(array_map(fn ($v) => ContactData::integer($v), $values), fn ($n) => $n !== null);
            if ((max($numbers) > 100 || $share(fn ($v) => (bool) preg_match('/\d\s*[km]$/i', $v)) > 0) && $free('traffic')) {
                return 'traffic';
            }
            // 0-100 without a name could be DA, DR or SS: in that order (the user checks it).
            if (! $named && max($numbers) <= 100) {
                foreach (['da', 'dr', 'spam_score'] as $field) {
                    if ($free($field)) {
                        return $field;
                    }
                }
            }
        }

        return null;
    }

    private function isWebsite(string $value): bool
    {
        return $value !== '' && ! str_contains($value, '@') && str_contains($value, '.') && ! preg_match('/\s/', $value)
            && ContactData::website($value) !== null;
    }

    /** @param list<string> $emails */
    private function siteFromEmails(array $emails): string
    {
        foreach ($emails as $email) {
            $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
            if ($domain !== '' && ! in_array($domain, self::FREE_MAIL, true) && ContactData::website($domain) !== null) {
                return $domain;
            }
        }

        return '';
    }

    /**
     * Own fields are named after their column; a name used twice gets a number.
     *
     * @param  list<array{header: string, field: string, name: string, how: string}>  $columns
     * @return list<array{header: string, field: string, name: string, how: string}>
     */
    private function ownFieldNames(array $columns): array
    {
        $used = [];
        foreach ($columns as $i => $column) {
            if ($column['field'] !== 'extra') {
                continue;
            }
            $name = mb_substr(trim($column['header']), 0, 36);
            $key = mb_strtolower($name);
            $n = 1;
            while (isset($used[$key])) {
                $n++;
                $key = mb_strtolower("{$name} {$n}");
            }
            $used[$key] = true;
            $columns[$i]['name'] = $n > 1 ? "{$name} {$n}" : $name;
        }

        return $columns;
    }

    private function letter(int $index): string
    {
        $letters = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letters = chr(65 + ($n - 1) % 26).$letters;
        }

        return $letters;
    }
}
