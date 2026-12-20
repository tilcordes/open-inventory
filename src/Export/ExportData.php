<?php

declare(strict_types=1);

namespace OpenInventory\Export;

use OpenInventory\Database;
use OpenInventory\Repository\ItemRepository;
use OpenInventory\Repository\ListRepository;
use OpenInventory\Service\Owner;
use OpenInventory\Support\Num;

/**
 * Normalised content of a template or inventory for the export writers.
 */
final class ExportData
{
    /**
     * @param list<array{name:string,location:string,total:float,items:list<array{name:string,article_no:string,quantity:?float,unit:string,price:?float,total:?float,note:string,counted_by:string,counted_at:string}>}> $lists
     */
    public function __construct(
        public readonly string $title,
        public readonly string $company,
        public readonly string $date,
        public readonly string $status,
        public readonly bool $withQuantities,
        public readonly array $lists,
        public readonly float $total,
        public readonly int $itemCount,
        public readonly int $countedCount,
    ) {
    }

    public static function fromOwner(Database $db, Owner $owner, string $company): self
    {
        $listsById = [];
        foreach ((new ListRepository($db))->forOwner($owner) as $list) {
            $listsById[(int) $list['id']] = [
                'name' => (string) $list['name'],
                'location' => (string) $list['location'],
                'total' => 0.0,
                'items' => [],
            ];
        }

        $total = 0.0;
        $itemCount = 0;
        $counted = 0;
        foreach ((new ItemRepository($db))->forOwner($owner) as $item) {
            $listId = (int) $item['list_id'];
            if (!isset($listsById[$listId])) {
                continue;
            }
            $quantity = $owner->isInventory() ? Num::toFloat($item['quantity']) : null;
            $price = Num::toFloat($item['price']);
            $lineTotal = Num::lineTotal($quantity, $price);
            $listsById[$listId]['items'][] = [
                'name' => (string) $item['name'],
                'article_no' => (string) $item['article_no'],
                'quantity' => $quantity,
                'unit' => (string) $item['unit'],
                'price' => $price,
                'total' => $lineTotal,
                'note' => (string) $item['note'],
                'counted_by' => (string) ($item['counted_by_name'] ?? ''),
                'counted_at' => (string) ($item['counted_at'] ?? ''),
            ];
            $listsById[$listId]['total'] += $lineTotal ?? 0.0;
            $total += $lineTotal ?? 0.0;
            $itemCount++;
            if ($quantity !== null) {
                $counted++;
            }
        }
        foreach ($listsById as $id => $list) {
            $listsById[$id]['total'] = round($list['total'], 2);
        }

        return new self(
            $owner->name(),
            $company,
            $owner->isInventory() ? (string) $owner->record['inventory_date'] : '',
            $owner->isTemplate() ? 'template' : (string) $owner->record['status'],
            $owner->isInventory(),
            array_values($listsById),
            round($total, 2),
            $itemCount,
            $counted,
        );
    }

    public function isPreliminary(): bool
    {
        return $this->status === Owner::STATUS_IN_PROGRESS;
    }
}
