<?php

declare(strict_types=1);

namespace OpenInventory\Repository;

use OpenInventory\Database;
use OpenInventory\Service\Owner;
use OpenInventory\Support\Clock;

final class ListRepository
{
    public function __construct(private Database $db)
    {
    }

    /** @return list<array<string,mixed>> Lists of the owner including statistics */
    public function forOwner(Owner $owner): array
    {
        $column = $owner->column();

        return $this->db->fetchAll(
            "SELECT l.id, l.name, l.location, l.sort_order,
                COUNT(i.id) AS item_count,
                COALESCE(SUM(CASE WHEN i.quantity IS NOT NULL THEN 1 ELSE 0 END), 0) AS counted_count,
                COALESCE(SUM(ROUND(i.quantity * i.price, 2)), 0) AS total_value,
                COALESCE(SUM(CASE WHEN i.id IS NOT NULL AND i.price IS NULL THEN 1 ELSE 0 END), 0) AS missing_price_count
             FROM lists l
             LEFT JOIN items i ON i.list_id = l.id
             WHERE l.$column = ?
             GROUP BY l.id, l.name, l.location, l.sort_order
             ORDER BY l.sort_order, l.id",
            [$owner->id()]
        );
    }

    /** @return array<string,mixed>|null */
    public function findForOwner(Owner $owner, int $id): ?array
    {
        $column = $owner->column();

        return $this->db->fetch("SELECT * FROM lists WHERE id = ? AND $column = ?", [$id, $owner->id()]);
    }

    /** @return array{item_count:int,counted_count:int,total_value:float} */
    public function stats(int $id): array
    {
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS item_count,
                COALESCE(SUM(CASE WHEN quantity IS NOT NULL THEN 1 ELSE 0 END), 0) AS counted_count,
                COALESCE(SUM(ROUND(quantity * price, 2)), 0) AS total_value
             FROM items WHERE list_id = ?',
            [$id]
        ) ?? [];

        return [
            'item_count' => (int) ($row['item_count'] ?? 0),
            'counted_count' => (int) ($row['counted_count'] ?? 0),
            'total_value' => (float) ($row['total_value'] ?? 0),
        ];
    }

    public function create(Owner $owner, string $name, string $location): int
    {
        $column = $owner->column();
        $max = (int) $this->db->fetchValue("SELECT COALESCE(MAX(sort_order), 0) FROM lists WHERE $column = ?", [$owner->id()]);
        $now = Clock::now();

        return $this->db->insert('lists', [
            $column => $owner->id(),
            'name' => $name,
            'location' => $location,
            'sort_order' => $max + 10,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function update(int $id, string $name, string $location): void
    {
        $this->db->update('lists', ['name' => $name, 'location' => $location, 'updated_at' => Clock::now()], 'id = ?', [$id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM lists WHERE id = ?', [$id]);
    }

    public function move(Owner $owner, int $id, string $direction): void
    {
        $column = $owner->column();
        $this->db->transaction(function () use ($column, $owner, $id, $direction): void {
            $ids = array_map('intval', $this->db->fetchColumn("SELECT id FROM lists WHERE $column = ? ORDER BY sort_order, id", [$owner->id()]));
            $this->reorder('lists', $ids, $id, $direction);
        });
    }

    /** @param list<int> $ids */
    public function reorder(string $table, array $ids, int $id, string $direction): void
    {
        $index = array_search($id, $ids, true);
        if ($index === false) {
            return;
        }
        $target = $direction === 'up' ? $index - 1 : $index + 1;
        if ($target < 0 || $target >= count($ids)) {
            return;
        }
        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
        foreach ($ids as $position => $rowId) {
            $this->db->update($table, ['sort_order' => ($position + 1) * 10], 'id = ?', [$rowId]);
        }
    }
}
