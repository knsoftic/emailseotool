<?php

namespace App\Support\Xlsx;

use RuntimeException;
use ZipArchive;

/**
 * Writes a small Excel workbook (.xlsx): text and number cells, a bold header
 * row, column widths, a frozen first row and drop-down lists. Enough for
 * templates people fill in; no formulas, dates or merged cells.
 */
class XlsxWriter
{
    private const STYLE_HEADER = 1;

    private const STYLE_BOLD = 2;

    private const STYLE_WRAP = 3;

    /** @var list<array{name: string, rows: list<list<string|int|float|null>>, options: array<string, mixed>}> */
    private array $sheets = [];

    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  array{header?: bool, freeze?: bool, widths?: list<float|int>, bold_first_column?: bool, wrap?: list<int>, lists?: list<array{column: int, values?: list<string>, range?: string, strict?: bool}>, numbers?: list<array{column: int, min: int, max: int}>}  $options
     */
    public function sheet(string $name, array $rows, array $options = []): self
    {
        $this->sheets[] = ['name' => mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], '', $name), 0, 31), 'rows' => $rows, 'options' => $options];

        return $this;
    }

    /** The workbook as bytes. */
    public function build(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($path === false) {
            throw new RuntimeException('No temporary file for the workbook.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the workbook.');
            }

            $zip->addFromString('[Content_Types].xml', $this->contentTypes());
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>');
            $zip->addFromString('xl/workbook.xml', $this->workbook());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
            $zip->addFromString('xl/styles.xml', $this->styles());
            foreach ($this->sheets as $index => $sheet) {
                $zip->addFromString('xl/worksheets/sheet'.($index + 1).'.xml', $this->worksheet($sheet['rows'], $sheet['options'], $index === 0));
            }
            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private function contentTypes(): string
    {
        $sheets = '';
        foreach (array_keys($this->sheets) as $index) {
            $sheets .= '<Override PartName="/xl/worksheets/sheet'.($index + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$sheets
            .'</Types>';
    }

    private function workbook(): string
    {
        $sheets = '';
        foreach ($this->sheets as $index => $sheet) {
            $sheets .= '<sheet name="'.$this->escape($sheet['name']).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<bookViews><workbookView activeTab="0"/></bookViews>'
            .'<sheets>'.$sheets.'</sheets>'
            .'</workbook>';
    }

    private function workbookRels(): string
    {
        $rels = '';
        foreach (array_keys($this->sheets) as $index) {
            $rels .= '<Relationship Id="rId'.($index + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.($index + 1).'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.(count($this->sheets) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>';
    }

    /** 0 normal, 1 header (bold white on teal), 2 bold, 3 wrapped text. */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3">'
            .'<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="top"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  array<string, mixed>  $options
     */
    private function worksheet(array $rows, array $options, bool $selected): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';

        $xml .= '<sheetViews><sheetView workbookViewId="0"'.($selected ? ' tabSelected="1"' : '').'>';
        if (! empty($options['freeze'])) {
            $xml .= '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/>';
        }
        $xml .= '</sheetView></sheetViews>';
        $xml .= '<sheetFormatPr defaultRowHeight="15"/>';

        if (! empty($options['widths'])) {
            $xml .= '<cols>';
            foreach ($options['widths'] as $index => $width) {
                $xml .= '<col min="'.($index + 1).'" max="'.($index + 1).'" width="'.$width.'" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $wrap = $options['wrap'] ?? [];
        $xml .= '<sheetData>';
        foreach ($rows as $r => $row) {
            $header = $r === 0 && ! empty($options['header']);
            $xml .= '<row r="'.($r + 1).'"'.($header ? ' ht="20" customHeight="1"' : '').'>';
            foreach (array_values($row) as $c => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $style = match (true) {
                    $header => self::STYLE_HEADER,
                    $c === 0 && ! empty($options['bold_first_column']) => self::STYLE_BOLD,
                    in_array($c, $wrap, true) => self::STYLE_WRAP,
                    default => 0,
                };
                $ref = self::column($c).($r + 1);
                $s = $style ? ' s="'.$style.'"' : '';
                $xml .= is_int($value) || is_float($value)
                    ? '<c r="'.$ref.'"'.$s.'><v>'.$value.'</v></c>'
                    : '<c r="'.$ref.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.$this->escape($value).'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';

        $validations = [];
        foreach ($options['lists'] ?? [] as $list) {
            $formula = isset($list['range'])
                ? $this->escape($list['range'])
                : '"'.$this->escape(implode(',', $list['values'] ?? [])).'"';
            $column = self::column($list['column']);
            $validations[] = '<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="1"'
                .(($list['strict'] ?? true) ? '' : ' errorStyle="warning"')
                .' sqref="'.$column.'2:'.$column.'5001"><formula1>'.$formula.'</formula1></dataValidation>';
        }
        foreach ($options['numbers'] ?? [] as $number) {
            $column = self::column($number['column']);
            $validations[] = '<dataValidation type="whole" allowBlank="1" showErrorMessage="1" errorTitle="Number" error="Write a whole number from '.$number['min'].' to '.$number['max'].'."'
                .' sqref="'.$column.'2:'.$column.'5001"><formula1>'.$number['min'].'</formula1><formula2>'.$number['max'].'</formula2></dataValidation>';
        }
        if ($validations !== []) {
            $xml .= '<dataValidations count="'.count($validations).'">'.implode('', $validations).'</dataValidations>';
        }

        return $xml.'<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>';
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    public static function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    private function escape(string $value): string
    {
        // Characters XML 1.0 does not allow would make Excel refuse the file.
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';

        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
