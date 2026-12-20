<?php

declare(strict_types=1);

namespace OpenInventory\Service;

use OpenInventory\Database;
use OpenInventory\Repository\ItemRepository;
use OpenInventory\Support\Clock;

/**
 * Sets prices in bulk, either from a previous (completed) inventory or from
 * the current prices, optionally increased by a percentage and/or a fixed
 * amount per unit.
 */
final class PricingService
{
    public const SOURCE_CURRENT = 'current';

    public function __construct(private Database $db)
    {
    }

    /**
     * @return array{updated:int,unmatched:int,skipped:int}
     */
    public function adopt(Owner $target, ?int $listId, string $source, float $percent, float $amount, bool $onlyMissing, bool $roundCents): array
    {
        $items = (new ItemRepository($this->db))->forOwner($target, $listId);
        $lookup = null;
        if ($source !== self::SOURCE_CURRENT) {
            $lookup = $this->priceLookup((int) $source);
        }

        $result = ['updated' => 0, 'unmatched' => 0, 'skipped' => 0];
        $this->db->transaction(function () use ($items, $lookup, $percent, $amount, $onlyMissing, $roundCents, &$result): void {
            $now = Clock::now();
            foreach ($items as $item) {
                $current = $item['price'] === null ? null : (float) $item['price'];
                if ($onlyMissing && $current !== null) {
                    $result['skipped']++;
                    continue;
                }
                $base = $lookup === null ? $current : $lookup->find($item);
                if ($base === null) {
                    $result['unmatched']++;
                    continue;
                }
                $price = self::applyIncrement($base, $percent, $amount, $roundCents);
                $this->db->execute('UPDATE items SET price = ?, updated_at = ? WHERE id = ?', [$price, $now, (int) $item['id']]);
                $result['updated']++;
            }
        });

        return $result;
    }

    /**
     * Prices of the given inventory for the target's items, keyed by item id.
     *
     * @return array<int,float>
     */
    public function previousPrices(Owner $target, int $sourceInventoryId): array
    {
        $lookup = $this->priceLookup($sourceInventoryId);
        $prices = [];
        foreach ((new ItemRepository($this->db))->forOwner($target) as $item) {
            $price = $lookup->find($item);
            if ($price !== null) {
                $prices[(int) $item['id']] = $price;
            }
        }

        return $prices;
    }

    public static function applyIncrement(float $price, float $percent, float $amount, bool $roundCents): float
    {
        $value = $price * (1 + $percent / 100) + $amount;
        $value = max(0.0, $value);

        return round($value, $roundCents ? 2 : 4);
    }

    public function priceLookup(int $inventoryId): PriceLookup
    {
        $rows = $this->db->fetchAll(
            'SELECT i.item_key, i.article_no, i.name, i.unit, i.price, l.name AS list_name
             FROM items i JOIN lists l ON l.id = i.list_id
             WHERE l.inventory_id = ? AND i.price IS NOT NULL
             ORDER BY l.sort_order, l.id, i.sort_order, i.id',
            [$inventoryId]
        );

        return new PriceLookup($rows);
    }
}
