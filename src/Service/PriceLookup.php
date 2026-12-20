<?php

declare(strict_types=1);

namespace OpenInventory\Service;

/**
 * Finds the price of an article in another inventory. Articles are matched by
 * (in this order) their internal key, the article number, list and name, or
 * a unique name.
 */
final class PriceLookup
{
    /** @var array<string,float> */
    private array $byKey = [];

    /** @var array<string,float> */
    private array $byArticle = [];

    /** @var array<string,float> */
    private array $byListAndName = [];

    /** @var array<string,float|null> null marks ambiguous names */
    private array $byName = [];

    /** @param list<array<string,mixed>> $rows */
    public function __construct(array $rows)
    {
        foreach ($rows as $row) {
            if ($row['price'] === null) {
                continue;
            }
            $price = (float) $row['price'];
            $key = (string) $row['item_key'];
            if ($key !== '' && !isset($this->byKey[$key])) {
                $this->byKey[$key] = $price;
            }
            $article = self::normalize((string) $row['article_no']);
            if ($article !== '' && !isset($this->byArticle[$article])) {
                $this->byArticle[$article] = $price;
            }
            $nameKey = self::normalize((string) $row['name']) . '|' . self::normalize((string) $row['unit']);
            $listKey = self::normalize((string) $row['list_name']) . '|' . $nameKey;
            if (!isset($this->byListAndName[$listKey])) {
                $this->byListAndName[$listKey] = $price;
            }
            if (array_key_exists($nameKey, $this->byName) && $this->byName[$nameKey] !== $price) {
                $this->byName[$nameKey] = null;
            } elseif (!array_key_exists($nameKey, $this->byName)) {
                $this->byName[$nameKey] = $price;
            }
        }
    }

    /** @param array<string,mixed> $item */
    public function find(array $item): ?float
    {
        $key = (string) ($item['item_key'] ?? '');
        if ($key !== '' && isset($this->byKey[$key])) {
            return $this->byKey[$key];
        }
        $article = self::normalize((string) ($item['article_no'] ?? ''));
        if ($article !== '' && isset($this->byArticle[$article])) {
            return $this->byArticle[$article];
        }
        $nameKey = self::normalize((string) ($item['name'] ?? '')) . '|' . self::normalize((string) ($item['unit'] ?? ''));
        $listKey = self::normalize((string) ($item['list_name'] ?? '')) . '|' . $nameKey;
        if (isset($this->byListAndName[$listKey])) {
            return $this->byListAndName[$listKey];
        }

        return $this->byName[$nameKey] ?? null;
    }

    public static function normalize(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }
}
