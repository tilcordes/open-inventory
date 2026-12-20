<?php

declare(strict_types=1);

namespace OpenInventory\Export;

/**
 * Format independent spreadsheet model shared by the ODS and XLSX writers.
 *
 * A cell is an array with the keys:
 *  - t: 's' (text), 'n' (number), 'c' (currency), 'e' (empty)
 *  - v: value
 *  - b: bold (optional)
 *  - h: header style (optional)
 *  - f: formula, ['mul', 'C7', 'E7'] (rounded product) or ['sum', 'F7', 'F20'] (optional)
 */
final class Spreadsheet
{
    /**
     * @param list<array{name:string,widths:list<int>,rows:list<list<array<string,mixed>>>}> $sheets
     */
    public function __construct(
        public readonly array $sheets,
        public readonly string $currencyCode,
        public readonly string $currencySymbol,
        public readonly string $language,
        public readonly string $title,
    ) {
    }

    /**
     * @param array<string,string> $labels Translated labels, see InventoryExporter::labels()
     */
    public static function fromExport(ExportData $data, array $labels, string $currencyCode, string $currencySymbol, string $language): self
    {
        $sheets = [];
        $used = [];
        $companyTitle = $data->company !== '' ? $labels['title'] . ': ' . $data->company : $labels['title'];

        foreach ($data->lists as $list) {
            $rows = [
                [self::text($companyTitle, true)],
            ];
            if ($data->withQuantities) {
                $rows[] = [self::text($labels['date'] . ':', true), self::text($data->date === '' ? '' : $labels['date_value'])];
            } else {
                $rows[] = [self::text($labels['template'] . ':', true), self::text($data->title)];
            }
            $rows[] = [self::text($labels['location'] . ':', true), self::text($list['location'])];
            $rows[] = [self::text($labels['list'] . ':', true), self::text($list['name'])];
            $rows[] = [];
            $rows[] = array_map(static fn (string $h): array => ['t' => 's', 'v' => $h, 'h' => true], [
                $labels['col_name'], $labels['col_article_no'], $labels['col_quantity'], $labels['col_unit'],
                $labels['col_price'], $labels['col_total'], $labels['col_note'],
            ]);

            $firstRow = count($rows) + 1;
            foreach ($list['items'] as $item) {
                $rowNumber = count($rows) + 1;
                $total = ['t' => 'e'];
                if ($data->withQuantities && $item['quantity'] !== null && $item['price'] !== null) {
                    $total = ['t' => 'c', 'v' => (float) $item['total'], 'f' => ['mul', 'C' . $rowNumber, 'E' . $rowNumber]];
                }
                $rows[] = [
                    self::text($item['name']),
                    self::text($item['article_no']),
                    $item['quantity'] === null ? ['t' => 'e'] : ['t' => 'n', 'v' => $item['quantity']],
                    self::text($item['unit']),
                    $item['price'] === null ? ['t' => 'e'] : ['t' => 'c', 'v' => $item['price']],
                    $total,
                    self::text($item['note']),
                ];
            }
            $lastRow = count($rows);

            if ($data->withQuantities) {
                $sum = $lastRow >= $firstRow
                    ? ['t' => 'c', 'v' => $list['total'], 'b' => true, 'f' => ['sum', 'F' . $firstRow, 'F' . $lastRow]]
                    : ['t' => 'c', 'v' => 0.0, 'b' => true];
                $rows[] = [self::text($labels['sum'], true), ['t' => 'e'], ['t' => 'e'], ['t' => 'e'], ['t' => 'e'], $sum];
            }

            $sheets[] = [
                'name' => self::sheetName($list['name'], $used),
                'widths' => [42, 16, 10, 10, 14, 14, 30],
                'rows' => $rows,
            ];
        }

        $summary = [
            [self::text($companyTitle, true)],
            $data->withQuantities
                ? [self::text($labels['date'] . ':', true), self::text($data->date === '' ? '' : $labels['date_value'])]
                : [self::text($labels['template'] . ':', true), self::text($data->title)],
        ];
        if ($data->isPreliminary()) {
            $summary[] = [self::text($labels['preliminary'], true)];
        }
        $summary[] = [];
        $summary[] = array_map(static fn (string $h): array => ['t' => 's', 'v' => $h, 'h' => true], [
            $labels['list'], $labels['location'], $labels['positions'], $labels['col_total'],
        ]);
        $first = count($summary) + 1;
        foreach ($data->lists as $list) {
            $summary[] = [
                self::text($list['name']),
                self::text($list['location']),
                ['t' => 'n', 'v' => count($list['items'])],
                $data->withQuantities ? ['t' => 'c', 'v' => $list['total']] : ['t' => 'e'],
            ];
        }
        $last = count($summary);
        if ($data->withQuantities) {
            $summary[] = [
                self::text($labels['grand_total'], true),
                ['t' => 'e'],
                ['t' => 'n', 'v' => $data->itemCount, 'b' => true],
                $last >= $first
                    ? ['t' => 'c', 'v' => $data->total, 'b' => true, 'f' => ['sum', 'D' . $first, 'D' . $last]]
                    : ['t' => 'c', 'v' => 0.0, 'b' => true],
            ];
        }
        array_unshift($sheets, [
            'name' => self::sheetName($labels['summary'], $used),
            'widths' => [42, 30, 12, 16],
            'rows' => $summary,
        ]);

        return new self($sheets, $currencyCode, $currencySymbol, $language, $data->title);
    }

    public static function columnLetter(int $index): string
    {
        $letter = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }

    /** Removes characters that are not allowed in XML 1.0. */
    public static function xml(string $value): string
    {
        $value = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @return array<string,mixed> */
    private static function text(string $value, bool $bold = false): array
    {
        return $value === '' ? ['t' => 'e'] : ['t' => 's', 'v' => $value, 'b' => $bold];
    }

    /** @param array<string,true> $used */
    private static function sheetName(string $name, array &$used): string
    {
        $clean = trim((string) preg_replace('/[\[\]\*\?:\/\\\\\']/u', ' ', $name));
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));
        if ($clean === '') {
            $clean = 'Sheet';
        }
        $clean = mb_substr($clean, 0, 31);
        $candidate = $clean;
        $counter = 2;
        while (isset($used[mb_strtolower($candidate)])) {
            $suffix = ' (' . $counter++ . ')';
            $candidate = mb_substr($clean, 0, 31 - mb_strlen($suffix)) . $suffix;
        }
        $used[mb_strtolower($candidate)] = true;

        return $candidate;
    }
}
