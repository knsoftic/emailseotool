<?php

namespace App\Support\Xlsx;

use DOMDocument;
use DOMElement;
use XMLReader;
use ZipArchive;

/**
 * Reads the cells of one sheet of an Excel workbook (.xlsx) as text, the way
 * Excel, Google Sheets and LibreOffice save it. The sheet named "Contacts"
 * is used when there is one, otherwise the first sheet.
 *
 * The file comes from a user: parts larger than a limit are refused (zip
 * bombs), XML with a DOCTYPE is refused and the network is never used
 * (entity tricks), and reading stops after the rows asked for.
 */
class XlsxReader
{
    private const MAX_PART_BYTES = 60 * 1024 * 1024;

    private const MAX_COLUMNS = 200;

    private const NOT_XLSX = 'This file is not an Excel workbook (.xlsx). In Excel: File → Save As → "Excel Workbook (.xlsx)", or upload a CSV file.';

    /**
     * Rows as lists of trimmed text; row n of the sheet is index n-1 (empty
     * rows included), at most $maxRows + 1 rows.
     *
     * @return list<list<string>>
     */
    public function rows(string $path, int $maxRows, string $preferredSheet = 'Contacts'): array
    {
        if (! class_exists(ZipArchive::class) || ! class_exists(XMLReader::class)) {
            throw new XlsxException('Excel files cannot be read on this server. Upload a CSV file instead.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new XlsxException(self::NOT_XLSX);
        }

        try {
            [$sheetPath, $stringsPath] = $this->parts($zip, $preferredSheet);
            $strings = $stringsPath !== null && $zip->locateName($stringsPath) !== false
                ? $this->sharedStrings($this->part($zip, $stringsPath))
                : [];

            return $this->sheet($this->part($zip, $sheetPath), $strings, $maxRows);
        } finally {
            $zip->close();
        }
    }

    /**
     * Path of the sheet to read and of the shared strings, from the workbook.
     *
     * @return array{0: string, 1: ?string}
     */
    private function parts(ZipArchive $zip, string $preferredSheet): array
    {
        if ($zip->locateName('xl/workbook.xml') === false) {
            throw new XlsxException(self::NOT_XLSX);
        }

        $workbook = $this->dom($this->part($zip, 'xl/workbook.xml'));
        $sheets = [];
        foreach ($workbook->getElementsByTagNameNS('*', 'sheet') as $sheet) {
            /** @var DOMElement $sheet */
            $relation = '';
            foreach ($sheet->attributes ?? [] as $attribute) {
                if ($attribute->localName === 'id' && str_contains((string) $attribute->namespaceURI, 'relationships')) {
                    $relation = $attribute->value;
                }
            }
            $sheets[] = ['name' => $sheet->getAttribute('name'), 'rel' => $relation];
        }
        if ($sheets === []) {
            throw new XlsxException('This workbook has no sheet.');
        }

        $chosen = $sheets[0];
        foreach ($sheets as $sheet) {
            if (mb_strtolower(trim($sheet['name'])) === mb_strtolower($preferredSheet)) {
                $chosen = $sheet;

                break;
            }
        }

        $targets = [];
        $stringsPath = 'xl/sharedStrings.xml';
        if ($zip->locateName('xl/_rels/workbook.xml.rels') !== false) {
            $rels = $this->dom($this->part($zip, 'xl/_rels/workbook.xml.rels'));
            foreach ($rels->getElementsByTagNameNS('*', 'Relationship') as $rel) {
                /** @var DOMElement $rel */
                $target = $this->resolve($rel->getAttribute('Target'));
                $targets[$rel->getAttribute('Id')] = $target;
                if (str_ends_with($rel->getAttribute('Type'), '/sharedStrings')) {
                    $stringsPath = $target;
                }
            }
        }

        $sheetPath = $targets[$chosen['rel']] ?? 'xl/worksheets/sheet1.xml';
        if ($zip->locateName($sheetPath) === false) {
            throw new XlsxException('The sheet "'.$chosen['name'].'" could not be read from this file.');
        }

        return [$sheetPath, $stringsPath];
    }

    /** "worksheets/sheet1.xml" or "/xl/worksheets/sheet1.xml" → "xl/worksheets/sheet1.xml". */
    private function resolve(string $target): string
    {
        $path = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '.' && $part !== '') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    private function part(ZipArchive $zip, string $name): string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            throw new XlsxException(self::NOT_XLSX);
        }
        if ($stat['size'] > self::MAX_PART_BYTES) {
            throw new XlsxException('This workbook is too large. Import at most 5,000 rows at a time.');
        }

        $xml = $zip->getFromName($name);
        if ($xml === false) {
            throw new XlsxException(self::NOT_XLSX);
        }
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new XlsxException('This file could not be read safely. Save it again in Excel or upload a CSV file.');
        }

        return $xml;
    }

    private function dom(string $xml): DOMDocument
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw new XlsxException(self::NOT_XLSX);
        }

        return $dom;
    }

    private function reader(string $xml): XMLReader
    {
        $reader = XMLReader::XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT);
        if (! $reader instanceof XMLReader) {
            throw new XlsxException(self::NOT_XLSX);
        }

        return $reader;
    }

    /**
     * Text of each shared string; rich text runs are joined, phonetic hints skipped.
     *
     * @return list<string>
     */
    private function sharedStrings(string $xml): array
    {
        $reader = $this->reader($xml);
        $previous = libxml_use_internal_errors(true);
        $strings = [];
        $current = null;
        $phonetic = false;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                match ($reader->localName) {
                    'si' => $reader->isEmptyElement ? $strings[] = '' : $current = '',
                    'rPh' => $phonetic = ! $reader->isEmptyElement,
                    't' => $current !== null && ! $phonetic ? $current .= $reader->readString() : null,
                    default => null,
                };
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'si' && $current !== null) {
                    $strings[] = $current;
                    $current = null;
                } elseif ($reader->localName === 'rPh') {
                    $phonetic = false;
                }
            }
        }

        $reader->close();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $strings;
    }

    /**
     * @param  list<string>  $strings
     * @return list<list<string>>
     */
    private function sheet(string $xml, array $strings, int $maxRows): array
    {
        $reader = $this->reader($xml);
        $previous = libxml_use_internal_errors(true);

        $rows = [];
        $cells = null;   // cells of the row being read
        $column = 0;     // column of the cell being read
        $type = '';
        $value = null;
        $inline = false;
        $phonetic = false;
        $limit = $maxRows + 1;

        try {
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    switch ($reader->localName) {
                        case 'row':
                            $number = (int) $reader->getAttribute('r');
                            if ($number > 0) {
                                // Excel leaves out empty rows: keep the row numbers right.
                                while (count($rows) < min($number - 1, $limit)) {
                                    $rows[] = [];
                                }
                            }
                            if (count($rows) >= $limit) {
                                break 2;
                            }
                            $cells = [];
                            $column = 0;
                            if ($reader->isEmptyElement) {
                                $rows[] = [];
                                $cells = null;
                            }
                            break;
                        case 'c':
                            if ($cells === null) {
                                break;
                            }
                            $ref = (string) $reader->getAttribute('r');
                            $column = $ref !== '' ? $this->columnIndex($ref) : $column;
                            $type = (string) $reader->getAttribute('t');
                            $value = '';
                            $inline = false;
                            if ($reader->isEmptyElement) {
                                $column++;
                                $value = null;
                            }
                            break;
                        case 'v':
                            if ($value !== null) {
                                $value = $reader->readString();
                            }
                            break;
                        case 'is':
                            $inline = ! $reader->isEmptyElement;
                            break;
                        case 'rPh':
                            $phonetic = ! $reader->isEmptyElement;
                            break;
                        case 't':
                            if ($value !== null && $inline && ! $phonetic) {
                                $value .= $reader->readString();
                            }
                            break;
                    }
                } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                    switch ($reader->localName) {
                        case 'c':
                            if ($cells !== null && $value !== null && $column < self::MAX_COLUMNS) {
                                $cells[$column] = $this->cell($type, $value, $strings);
                            }
                            $column++;
                            $value = null;
                            break;
                        case 'is':
                            $inline = false;
                            break;
                        case 'rPh':
                            $phonetic = false;
                            break;
                        case 'row':
                            if ($cells !== null) {
                                $rows[] = $this->fill($cells);
                                $cells = null;
                            }
                            break;
                        case 'sheetData':
                            break 2;
                    }
                }
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        // Empty rows at the end are not rows.
        while ($rows !== [] && implode('', end($rows)) === '') {
            array_pop($rows);
        }

        return $rows;
    }

    /** "C12" → 2. */
    private function columnIndex(string $ref): int
    {
        $letters = strtoupper((string) preg_replace('/[^A-Za-z]/', '', $ref));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    /**
     * @param  list<string>  $strings
     */
    private function cell(string $type, string $value, array $strings): string
    {
        $text = match ($type) {
            's' => $strings[(int) $value] ?? '',
            'b' => $value === '1' ? 'TRUE' : 'FALSE',
            'e' => '',
            'inlineStr', 'str', 'd' => $value,
            default => $this->number($value),
        };

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** "45.0" → "45", "1.2E+5" → "120000", "0.30000000000000004" → "0.3". */
    private function number(string $value): string
    {
        if (! is_numeric($value)) {
            return $value;
        }

        $number = (float) $value;
        if (floor($number) === $number && abs($number) < 1e15) {
            return (string) (int) $number;
        }

        return rtrim(rtrim(sprintf('%.10F', $number), '0'), '.');
    }

    /**
     * @param  array<int, string>  $cells
     * @return list<string>
     */
    private function fill(array $cells): array
    {
        if ($cells === []) {
            return [];
        }

        $row = array_fill(0, max(array_keys($cells)) + 1, '');
        foreach ($cells as $index => $text) {
            $row[$index] = $text;
        }

        return $row;
    }
}
