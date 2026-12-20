<?php

declare(strict_types=1);

namespace OpenInventory\Export;

use OpenInventory\Support\Num;

/**
 * Writes a single CSV table (UTF-8 with BOM). German exports use semicolons
 * and decimal commas so that they open correctly in German spreadsheet
 * applications.
 */
final class CsvWriter
{
    /** @param array<string,string> $labels */
    public function write(ExportData $data, array $labels, string $language): string
    {
        $delimiter = $language === 'de' ? ';' : ',';
        $lines = [];
        $lines[] = $this->line([
            $labels['list'], $labels['location'], $labels['col_name'], $labels['col_article_no'],
            $labels['col_quantity'], $labels['col_unit'], $labels['col_price'], $labels['col_total'],
            $labels['col_note'], $labels['col_counted_by'], $labels['col_counted_at'],
        ], $delimiter);

        foreach ($data->lists as $list) {
            foreach ($list['items'] as $item) {
                $lines[] = $this->line([
                    self::safe($list['name']),
                    self::safe($list['location']),
                    self::safe($item['name']),
                    self::safe($item['article_no']),
                    $item['quantity'] === null ? '' : Num::format($item['quantity'], $language, 0, 3, false),
                    self::safe($item['unit']),
                    $item['price'] === null ? '' : Num::format($item['price'], $language, 2, 4, false),
                    $item['total'] === null ? '' : Num::format($item['total'], $language, 2, 2, false),
                    self::safe($item['note']),
                    self::safe($item['counted_by']),
                    $item['counted_at'],
                ], $delimiter);
            }
        }

        return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
    }

    /** @param list<string> $fields */
    private function line(array $fields, string $delimiter): string
    {
        return implode($delimiter, array_map(static function (string $field) use ($delimiter): string {
            if ($field === '' || strpbrk($field, $delimiter . "\"\r\n") === false) {
                return $field;
            }

            return '"' . str_replace('"', '""', $field) . '"';
        }, $fields));
    }

    /** Prevents spreadsheet applications from interpreting text as a formula. */
    public static function safe(string $value): string
    {
        if ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) {
            return "'" . $value;
        }

        return $value;
    }
}
