<?php

declare(strict_types=1);

namespace OpenInventory\Service;

use OpenInventory\Database;
use OpenInventory\Repository\ItemRepository;
use OpenInventory\Repository\ListRepository;
use OpenInventory\Support\Num;

/**
 * Imports articles from a CSV file into a template. The first row must contain
 * column headers; English and German names are recognised (the CSV export of
 * this application can be imported again).
 */
final class CsvImporter
{
    public const MAX_ROWS = 20000;

    private const ALIASES = [
        'list' => ['list', 'liste', 'artikelgruppe', 'gruppe', 'group', 'category', 'kategorie', 'warengruppe', 'articlegroup', 'itemgroup'],
        'location' => ['location', 'lagerstelle', 'lagerort', 'abteilung', 'lagerstelleabteilung', 'ort', 'storage', 'storagelocation', 'department', 'locationdepartment'],
        'name' => ['item', 'name', 'gegenstand', 'artikel', 'bezeichnung', 'description', 'article', 'artikelbezeichnung', 'itemname'],
        'article_no' => ['articleno', 'articlenumber', 'bestellnr', 'bestellnummer', 'artikelnr', 'artikelnummer', 'sku', 'orderno', 'ordernumber', 'itemno', 'partnumber'],
        'unit' => ['unit', 'einheit', 'me', 'mengeneinheit'],
        'price' => ['price', 'unitprice', 'preis', 'einzelpreis', 'einzeln', 'ek', 'ekpreis', 'stueckpreis', 'stuckpreis'],
        'note' => ['note', 'notes', 'bemerkung', 'bemerkungen', 'remark', 'remarks', 'comment', 'kommentar'],
    ];

    public function __construct(private Database $db, private string $language)
    {
    }

    /**
     * @return array{lists_created:int,items_imported:int,rows_skipped:int,warnings:list<string>,error:?string}
     */
    public function import(Owner $template, string $content, ?int $targetListId, string $newListName): array
    {
        $result = ['lists_created' => 0, 'items_imported' => 0, 'rows_skipped' => 0, 'warnings' => [], 'error' => null];

        $rows = self::parse($content);
        if (count($rows) < 2) {
            $result['error'] = 'import.error_empty';

            return $result;
        }
        if (count($rows) > self::MAX_ROWS + 1) {
            $result['error'] = 'import.error_too_many_rows';

            return $result;
        }

        $map = self::mapHeader(array_shift($rows));
        if (!isset($map['name'])) {
            $result['error'] = 'import.error_no_name_column';

            return $result;
        }
        if (!isset($map['list']) && $targetListId === null && trim($newListName) === '') {
            $result['error'] = 'import.error_no_list';

            return $result;
        }

        $lists = new ListRepository($this->db);
        $items = new ItemRepository($this->db);

        $this->db->transaction(function () use ($template, $rows, $map, $targetListId, $newListName, $lists, $items, &$result): void {
            $known = [];
            foreach ($lists->forOwner($template) as $list) {
                $known[self::listKey((string) $list['name'], (string) $list['location'])] = (int) $list['id'];
            }
            $fallbackListId = $targetListId;
            $line = 1;
            foreach ($rows as $row) {
                $line++;
                $value = static fn (string $field): string => isset($map[$field]) ? trim((string) ($row[$map[$field]] ?? '')) : '';
                $name = self::limit($value('name'), 255);
                if ($name === '') {
                    $result['rows_skipped']++;
                    continue;
                }

                $listName = self::limit($value('list'), 190);
                $location = self::limit($value('location'), 190);
                if ($listName !== '') {
                    $key = self::listKey($listName, $location);
                    if (!isset($known[$key])) {
                        $known[$key] = $lists->create($template, $listName, $location);
                        $result['lists_created']++;
                    }
                    $listId = $known[$key];
                } else {
                    if ($fallbackListId === null && trim($newListName) === '') {
                        $result['rows_skipped']++;
                        continue;
                    }
                    if ($fallbackListId === null) {
                        $key = self::listKey(trim($newListName), $location);
                        $fallbackListId = $known[$key] ?? $lists->create($template, self::limit(trim($newListName), 190), $location);
                        if (!isset($known[$key])) {
                            $known[$key] = $fallbackListId;
                            $result['lists_created']++;
                        }
                    }
                    $listId = $fallbackListId;
                }

                $price = null;
                $rawPrice = $value('price');
                if ($rawPrice !== '') {
                    $parsed = Num::parse($rawPrice, $this->language);
                    if ($parsed === false || $parsed === null || $parsed < 0) {
                        if (count($result['warnings']) < 20) {
                            $result['warnings'][] = (string) $line;
                        }
                    } else {
                        $price = round($parsed, 4);
                    }
                }

                $items->create($listId, [
                    'name' => $name,
                    'article_no' => self::limit($value('article_no'), 100),
                    'unit' => self::limit($value('unit'), 50),
                    'price' => $price,
                    'note' => self::limit($value('note'), 500),
                ]);
                $result['items_imported']++;
            }
        });

        return $result;
    }

    /** @return list<list<string>> */
    public static function parse(string $content): array
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $delimiter = self::detectDelimiter($content);

        $rows = [];
        $row = [];
        $field = '';
        $quoted = false;
        $length = strlen($content);
        for ($i = 0; $i < $length; $i++) {
            $char = $content[$i];
            if ($quoted) {
                if ($char === '"') {
                    if ($i + 1 < $length && $content[$i + 1] === '"') {
                        $field .= '"';
                        $i++;
                    } else {
                        $quoted = false;
                    }
                } else {
                    $field .= $char;
                }
                continue;
            }
            if ($char === '"' && $field === '') {
                $quoted = true;
            } elseif ($char === $delimiter) {
                $row[] = $field;
                $field = '';
            } elseif ($char === "\n") {
                $row[] = $field;
                $rows[] = $row;
                $row = [];
                $field = '';
                if (count($rows) > self::MAX_ROWS + 1) {
                    return $rows;
                }
            } else {
                $field .= $char;
            }
        }
        if ($field !== '' || $row !== []) {
            $row[] = $field;
            $rows[] = $row;
        }

        return array_values(array_filter($rows, static fn (array $r): bool => implode('', $r) !== ''));
    }

    /**
     * @param list<string> $header
     * @return array<string,int>
     */
    public static function mapHeader(array $header): array
    {
        $map = [];
        foreach ($header as $index => $title) {
            $normalized = self::normalizeHeader($title);
            foreach (self::ALIASES as $field => $aliases) {
                if (!isset($map[$field]) && in_array($normalized, $aliases, true)) {
                    $map[$field] = $index;
                    break;
                }
            }
        }

        return $map;
    }

    private static function normalizeHeader(string $title): string
    {
        $title = mb_strtolower(trim($title));
        $title = strtr($title, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return (string) preg_replace('/[^a-z0-9]/', '', $title);
    }

    private static function detectDelimiter(string $content): string
    {
        $firstLine = strtok($content, "\n") ?: '';
        $best = ',';
        $bestCount = 0;
        foreach ([';', ',', "\t"] as $candidate) {
            $count = substr_count($firstLine, $candidate);
            if ($count > $bestCount) {
                $best = $candidate;
                $bestCount = $count;
            }
        }

        return $best;
    }

    private static function listKey(string $name, string $location): string
    {
        return PriceLookup::normalize($name) . '|' . PriceLookup::normalize($location);
    }

    private static function limit(string $value, int $length): string
    {
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        // Undo the protection against formula injection added by the CSV export.
        if (preg_match("/^'[=+\-@]/", $value) === 1) {
            $value = substr($value, 1);
        }

        return mb_substr($value, 0, $length);
    }
}
