<?php

declare(strict_types=1);

namespace OpenInventory\Export;

/**
 * Writes an Office Open XML workbook (.xlsx).
 */
final class XlsxWriter
{
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** Style indexes in styles.xml */
    private const STYLE_DEFAULT = 0;
    private const STYLE_BOLD = 1;
    private const STYLE_HEADER = 2;
    private const STYLE_CURRENCY = 3;
    private const STYLE_CURRENCY_BOLD = 4;
    private const STYLE_NUMBER = 5;
    private const STYLE_NUMBER_BOLD = 6;

    public function write(Spreadsheet $sheet): string
    {
        $count = count($sheet->sheets);
        $zip = new ZipWriter();
        $zip->addFile('[Content_Types].xml', $this->contentTypes($count));
        $zip->addFile('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . self::REL_NS . '/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '</Relationships>');
        $zip->addFile('docProps/core.xml', $this->core($sheet));
        $zip->addFile('xl/workbook.xml', $this->workbook($sheet));
        $zip->addFile('xl/_rels/workbook.xml.rels', $this->workbookRels($count));
        $zip->addFile('xl/styles.xml', $this->styles($sheet));
        foreach ($sheet->sheets as $index => $s) {
            $zip->addFile('xl/worksheets/sheet' . ($index + 1) . '.xml', $this->worksheet($s));
        }

        return $zip->finish();
    }

    private function contentTypes(int $count): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>';
        for ($i = 1; $i <= $count; $i++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return $xml . '</Types>';
    }

    private function core(Spreadsheet $sheet): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . Spreadsheet::xml($sheet->title) . '</dc:title>'
            . '<dc:creator>Open Inventory</dc:creator>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '</cp:coreProperties>';
    }

    private function workbook(Spreadsheet $sheet): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="' . self::MAIN_NS . '" xmlns:r="' . self::REL_NS . '"><sheets>';
        foreach ($sheet->sheets as $index => $s) {
            $xml .= '<sheet name="' . Spreadsheet::xml($s['name']) . '" sheetId="' . ($index + 1) . '" r:id="rId' . ($index + 1) . '"/>';
        }

        return $xml . '</sheets><calcPr calcId="0" fullCalcOnLoad="1"/></workbook>';
    }

    private function workbookRels(int $count): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        for ($i = 1; $i <= $count; $i++) {
            $xml .= '<Relationship Id="rId' . $i . '" Type="' . self::REL_NS . '/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $xml .= '<Relationship Id="rId' . ($count + 1) . '" Type="' . self::REL_NS . '/styles" Target="styles.xml"/>';

        return $xml . '</Relationships>';
    }

    private function styles(Spreadsheet $sheet): string
    {
        $symbol = str_replace('"', '', $sheet->currencySymbol);
        $currencyFormat = $sheet->language === 'de'
            ? '#,##0.00\ "' . $symbol . '"'
            : '"' . $symbol . '"#,##0.00';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="' . self::MAIN_NS . '">'
            . '<numFmts count="2">'
            . '<numFmt numFmtId="164" formatCode="' . Spreadsheet::xml($currencyFormat) . '"/>'
            . '<numFmt numFmtId="165" formatCode="#,##0.###"/>'
            . '</numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE6E6E6"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /** @param array{name:string,widths:list<int>,rows:list<list<array<string,mixed>>>} $s */
    private function worksheet(array $s): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="' . self::MAIN_NS . '" xmlns:r="' . self::REL_NS . '"><cols>';
        foreach ($s['widths'] as $index => $width) {
            $xml .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="' . $width . '" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData>';
        foreach ($s['rows'] as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1;
            $xml .= '<row r="' . $rowNumber . '">';
            foreach ($row as $colIndex => $cell) {
                $xml .= $this->cell($cell, Spreadsheet::columnLetter($colIndex) . $rowNumber);
            }
            $xml .= '</row>';
        }

        return $xml . '</sheetData></worksheet>';
    }

    /** @param array<string,mixed> $cell */
    private function cell(array $cell, string $ref): string
    {
        $type = $cell['t'] ?? 'e';
        $bold = !empty($cell['b']);
        if ($type === 'e') {
            return '';
        }
        if ($type === 's') {
            $style = !empty($cell['h']) ? self::STYLE_HEADER : ($bold ? self::STYLE_BOLD : self::STYLE_DEFAULT);
            $text = Spreadsheet::xml((string) $cell['v']);

            return '<c r="' . $ref . '" t="inlineStr"' . ($style !== 0 ? ' s="' . $style . '"' : '') . '><is><t xml:space="preserve">' . $text . '</t></is></c>';
        }

        $style = $type === 'c'
            ? ($bold ? self::STYLE_CURRENCY_BOLD : self::STYLE_CURRENCY)
            : ($bold ? self::STYLE_NUMBER_BOLD : self::STYLE_NUMBER);
        $formula = '';
        if (isset($cell['f']) && is_array($cell['f'])) {
            [$op, $a, $b] = $cell['f'];
            $formula = '<f>' . ($op === 'mul' ? 'ROUND(' . $a . '*' . $b . ',2)' : 'SUM(' . $a . ':' . $b . ')') . '</f>';
        }
        $value = rtrim(rtrim(number_format((float) $cell['v'], 6, '.', ''), '0'), '.');
        if ($value === '' || $value === '-0') {
            $value = '0';
        }

        return '<c r="' . $ref . '" s="' . $style . '">' . $formula . '<v>' . $value . '</v></c>';
    }
}
