<?php

declare(strict_types=1);

namespace OpenInventory\Export;

/**
 * Writes an OpenDocument spreadsheet (.ods).
 */
final class OdsWriter
{
    private const NS = 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
        . ' xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0"'
        . ' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"'
        . ' xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"'
        . ' xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0"'
        . ' xmlns:number="urn:oasis:names:tc:opendocument:xmlns:datastyle:1.0"'
        . ' xmlns:meta="urn:oasis:names:tc:opendocument:xmlns:meta:1.0"'
        . ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
        . ' xmlns:of="urn:oasis:names:tc:opendocument:xmlns:of:1.2"';

    public function write(Spreadsheet $sheet): string
    {
        $zip = new ZipWriter();
        $zip->addFile('mimetype', 'application/vnd.oasis.opendocument.spreadsheet', false);
        $zip->addFile('META-INF/manifest.xml', $this->manifest());
        $zip->addFile('meta.xml', $this->meta($sheet));
        $zip->addFile('styles.xml', $this->styles());
        $zip->addFile('content.xml', $this->content($sheet));

        return $zip->finish();
    }

    private function manifest(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.2">'
            . '<manifest:file-entry manifest:full-path="/" manifest:version="1.2" manifest:media-type="application/vnd.oasis.opendocument.spreadsheet"/>'
            . '<manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/>'
            . '<manifest:file-entry manifest:full-path="styles.xml" manifest:media-type="text/xml"/>'
            . '<manifest:file-entry manifest:full-path="meta.xml" manifest:media-type="text/xml"/>'
            . '</manifest:manifest>';
    }

    private function meta(Spreadsheet $sheet): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<office:document-meta ' . self::NS . ' office:version="1.2"><office:meta>'
            . '<meta:generator>Open Inventory</meta:generator>'
            . '<dc:title>' . Spreadsheet::xml($sheet->title) . '</dc:title>'
            . '<meta:creation-date>' . gmdate('Y-m-d\TH:i:s') . '</meta:creation-date>'
            . '</office:meta></office:document-meta>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<office:document-styles ' . self::NS . ' office:version="1.2"><office:styles>'
            . '<style:default-style style:family="table-cell"><style:text-properties fo:font-size="10pt"/></style:default-style>'
            . '</office:styles></office:document-styles>';
    }

    private function content(Spreadsheet $sheet): string
    {
        $symbol = Spreadsheet::xml($sheet->currencySymbol);
        $currencyNumber = '<number:number number:decimal-places="2" number:min-decimal-places="2" number:min-integer-digits="1" number:grouping="true"/>';
        $currencyStyle = $sheet->language === 'de'
            ? $currencyNumber . '<number:text> </number:text><number:currency-symbol>' . $symbol . '</number:currency-symbol>'
            : '<number:currency-symbol>' . $symbol . '</number:currency-symbol>' . $currencyNumber;

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<office:document-content ' . self::NS . ' office:version="1.2">'
            . '<office:automatic-styles>'
            . '<number:currency-style style:name="NCUR">' . $currencyStyle . '</number:currency-style>'
            . '<style:style style:name="ce_bold" style:family="table-cell"><style:text-properties fo:font-weight="bold"/></style:style>'
            . '<style:style style:name="ce_head" style:family="table-cell"><style:table-cell-properties fo:background-color="#e6e6e6"/><style:text-properties fo:font-weight="bold"/></style:style>'
            . '<style:style style:name="ce_cur" style:family="table-cell" style:data-style-name="NCUR"/>'
            . '<style:style style:name="ce_cur_bold" style:family="table-cell" style:data-style-name="NCUR"><style:text-properties fo:font-weight="bold"/></style:style>';

        $widths = [];
        foreach ($sheet->sheets as $s) {
            foreach ($s['widths'] as $width) {
                $widths[$width] = true;
            }
        }
        foreach (array_keys($widths) as $width) {
            $xml .= '<style:style style:name="co' . $width . '" style:family="table-column"><style:table-column-properties style:column-width="'
                . number_format($width * 0.21, 2, '.', '') . 'cm"/></style:style>';
        }
        $xml .= '</office:automatic-styles><office:body><office:spreadsheet>';

        foreach ($sheet->sheets as $s) {
            $xml .= '<table:table table:name="' . Spreadsheet::xml($s['name']) . '">';
            foreach ($s['widths'] as $width) {
                $xml .= '<table:table-column table:style-name="co' . $width . '"/>';
            }
            foreach ($s['rows'] as $row) {
                $xml .= '<table:table-row>';
                if ($row === []) {
                    $xml .= '<table:table-cell/>';
                }
                foreach ($row as $cell) {
                    $xml .= $this->cell($cell, $sheet->currencyCode);
                }
                $xml .= '</table:table-row>';
            }
            $xml .= '</table:table>';
        }

        return $xml . '</office:spreadsheet></office:body></office:document-content>';
    }

    /** @param array<string,mixed> $cell */
    private function cell(array $cell, string $currencyCode): string
    {
        $type = $cell['t'] ?? 'e';
        $bold = !empty($cell['b']);
        if ($type === 'e') {
            return '<table:table-cell/>';
        }
        if ($type === 's') {
            $style = !empty($cell['h']) ? ' table:style-name="ce_head"' : ($bold ? ' table:style-name="ce_bold"' : '');

            return '<table:table-cell office:value-type="string"' . $style . '><text:p>'
                . Spreadsheet::xml((string) $cell['v']) . '</text:p></table:table-cell>';
        }

        $value = self::number((float) $cell['v']);
        $formula = '';
        if (isset($cell['f']) && is_array($cell['f'])) {
            [$op, $a, $b] = $cell['f'];
            $formula = $op === 'mul'
                ? ' table:formula="of:=ROUND([.' . $a . ']*[.' . $b . '];2)"'
                : ' table:formula="of:=SUM([.' . $a . ':.' . $b . '])"';
        }
        if ($type === 'c') {
            return '<table:table-cell table:style-name="' . ($bold ? 'ce_cur_bold' : 'ce_cur') . '"' . $formula
                . ' office:value-type="currency" office:currency="' . Spreadsheet::xml($currencyCode) . '" office:value="' . $value . '"/>';
        }

        return '<table:table-cell' . ($bold ? ' table:style-name="ce_bold"' : '') . $formula
            . ' office:value-type="float" office:value="' . $value . '"/>';
    }

    private static function number(float $value): string
    {
        $formatted = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return $formatted === '' || $formatted === '-0' ? '0' : $formatted;
    }
}
