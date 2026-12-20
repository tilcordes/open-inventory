<?php

declare(strict_types=1);

namespace OpenInventory\Repository;

use OpenInventory\Database;
use OpenInventory\Service\Owner;
use OpenInventory\Support\Clock;

final class InventoryRepository
{
    public function __construct(private Database $db)
    {
    }

    /** @return list<array<string,mixed>> */
    public function all(?string $status = null): array
    {
        $sql = 'SELECT inv.*,
                (SELECT COUNT(*) FROM items i JOIN lists l ON l.id = i.list_id WHERE l.inventory_id = inv.id) AS item_count,
                (SELECT COUNT(*) FROM items i JOIN lists l ON l.id = i.list_id WHERE l.inventory_id = inv.id AND i.quantity IS NOT NULL) AS counted_count,
                (SELECT COALESCE(SUM(ROUND(i.quantity * i.price, 2)), 0) FROM items i JOIN lists l ON l.id = i.list_id WHERE l.inventory_id = inv.id) AS total_value
            FROM inventories inv';
        $params = [];
        if ($status !== null) {
            $sql .= ' WHERE inv.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY inv.inventory_date DESC, inv.id DESC';

        return $this->db->fetchAll($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->fetch(
            'SELECT inv.*, cu.name AS created_by_name, co.name AS completed_by_name, t.name AS template_name
             FROM inventories inv
             LEFT JOIN users cu ON cu.id = inv.created_by
             LEFT JOIN users co ON co.id = inv.completed_by
             LEFT JOIN templates t ON t.id = inv.template_id
             WHERE inv.id = ?',
            [$id]
        );
    }

    /** @return list<array<string,mixed>> */
    public function inProgress(): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM inventories WHERE status = ? ORDER BY inventory_date, id',
            [Owner::STATUS_IN_PROGRESS]
        );
    }

    /** @return list<array<string,mixed>> Completed inventories, newest first */
    public function completed(?int $excludeId = null): array
    {
        $sql = 'SELECT * FROM inventories WHERE status = ?';
        $params = [Owner::STATUS_COMPLETED];
        if ($excludeId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $sql .= ' ORDER BY inventory_date DESC, completed_at DESC, id DESC';

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * @return array{item_count:int,counted_count:int,total_value:float,missing_price_count:int,added_count:int,list_count:int}
     */
    public function stats(int $id): array
    {
        $row = $this->db->fetch(
            'SELECT COUNT(i.id) AS item_count,
                COALESCE(SUM(CASE WHEN i.quantity IS NOT NULL THEN 1 ELSE 0 END), 0) AS counted_count,
                COALESCE(SUM(ROUND(i.quantity * i.price, 2)), 0) AS total_value,
                COALESCE(SUM(CASE WHEN i.price IS NULL THEN 1 ELSE 0 END), 0) AS missing_price_count,
                COALESCE(SUM(CASE WHEN i.added_by IS NOT NULL THEN 1 ELSE 0 END), 0) AS added_count
             FROM items i JOIN lists l ON l.id = i.list_id WHERE l.inventory_id = ?',
            [$id]
        ) ?? [];

        return [
            'item_count' => (int) ($row['item_count'] ?? 0),
            'counted_count' => (int) ($row['counted_count'] ?? 0),
            'total_value' => (float) ($row['total_value'] ?? 0),
            'missing_price_count' => (int) ($row['missing_price_count'] ?? 0),
            'added_count' => (int) ($row['added_count'] ?? 0),
            'list_count' => (int) $this->db->fetchValue('SELECT COUNT(*) FROM lists WHERE inventory_id = ?', [$id]),
        ];
    }

    public function update(int $id, string $name, string $date): void
    {
        $this->db->update('inventories', ['name' => $name, 'inventory_date' => $date, 'updated_at' => Clock::now()], 'id = ?', [$id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM inventories WHERE id = ?', [$id]);
    }
}
