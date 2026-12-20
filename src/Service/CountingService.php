<?php

declare(strict_types=1);

namespace OpenInventory\Service;

use OpenInventory\Database;
use OpenInventory\Repository\ItemRepository;
use OpenInventory\Support\Clock;

/**
 * Hands out articles to counters. An article shown to a counter is reserved
 * for a limited time; storing a quantity is only possible while the article
 * is uncounted, which prevents counting the same article twice.
 */
final class CountingService
{
    public const SAVED = 'saved';
    public const ALREADY_COUNTED = 'already_counted';
    public const RESERVED_BY_OTHER = 'reserved_by_other';
    public const NOT_AVAILABLE = 'not_available';

    public function __construct(private Database $db, private int $reservationMinutes)
    {
    }

    /** @return list<array<string,mixed>> Inventories in progress */
    public function activeInventories(): array
    {
        return $this->db->fetchAll(
            'SELECT id, name, inventory_date FROM inventories WHERE status = ? ORDER BY inventory_date, id',
            [Owner::STATUS_IN_PROGRESS]
        );
    }

    /** @return list<array<string,mixed>> Lists of inventories in progress with progress figures */
    public function activeLists(): array
    {
        return $this->db->fetchAll(
            'SELECT l.id, l.name, l.location, l.inventory_id, inv.name AS inventory_name,
                COUNT(i.id) AS item_count,
                COALESCE(SUM(CASE WHEN i.quantity IS NOT NULL THEN 1 ELSE 0 END), 0) AS counted_count
             FROM lists l
             JOIN inventories inv ON inv.id = l.inventory_id
             LEFT JOIN items i ON i.list_id = l.id
             WHERE inv.status = ?
             GROUP BY l.id, l.name, l.location, l.inventory_id, inv.name, inv.inventory_date, l.sort_order
             ORDER BY inv.inventory_date, l.inventory_id, l.sort_order, l.id',
            [Owner::STATUS_IN_PROGRESS]
        );
    }

    /**
     * @param list<int> $skipped
     * @return array{total:int,counted:int,reserved_by_others:int,skipped:int}
     */
    public function progress(int $userId, ?int $listId, array $skipped): array
    {
        [$scopeSql, $scopeParams] = $this->scope($listId);
        $now = Clock::now();
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN i.quantity IS NOT NULL THEN 1 ELSE 0 END), 0) AS counted,
                COALESCE(SUM(CASE WHEN i.quantity IS NULL AND i.reserved_by IS NOT NULL AND i.reserved_by <> ? AND i.reserved_until >= ? THEN 1 ELSE 0 END), 0) AS reserved
             FROM items i
             JOIN lists l ON l.id = i.list_id
             JOIN inventories inv ON inv.id = l.inventory_id
             WHERE inv.status = ? $scopeSql",
            array_merge([$userId, $now, Owner::STATUS_IN_PROGRESS], $scopeParams)
        ) ?? [];

        $skippedOpen = 0;
        if ($skipped !== []) {
            $placeholders = implode(',', array_fill(0, count($skipped), '?'));
            $skippedOpen = (int) $this->db->fetchValue(
                "SELECT COUNT(*) FROM items i
                 JOIN lists l ON l.id = i.list_id
                 JOIN inventories inv ON inv.id = l.inventory_id
                 WHERE inv.status = ? AND i.quantity IS NULL AND i.id IN ($placeholders) $scopeSql",
                array_merge([Owner::STATUS_IN_PROGRESS], $skipped, $scopeParams)
            );
        }

        return [
            'total' => (int) ($row['total'] ?? 0),
            'counted' => (int) ($row['counted'] ?? 0),
            'reserved_by_others' => (int) ($row['reserved'] ?? 0),
            'skipped' => $skippedOpen,
        ];
    }

    /**
     * Returns the next article for the user and reserves it. An article the
     * user already holds a valid reservation for is returned first.
     *
     * @param list<int> $skipped
     * @return array<string,mixed>|null
     */
    public function next(int $userId, ?int $listId, array $skipped): ?array
    {
        [$scopeSql, $scopeParams] = $this->scope($listId);
        $skipSql = '';
        if ($skipped !== []) {
            $skipSql = ' AND i.id NOT IN (' . implode(',', array_fill(0, count($skipped), '?')) . ')';
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $now = Clock::now();
            $item = $this->db->fetch(
                "SELECT i.*, l.name AS list_name, l.location AS list_location,
                    inv.id AS inventory_id, inv.name AS inventory_name
                 FROM items i
                 JOIN lists l ON l.id = i.list_id
                 JOIN inventories inv ON inv.id = l.inventory_id
                 WHERE inv.status = ? AND i.quantity IS NULL
                   AND (i.reserved_by IS NULL OR i.reserved_until < ? OR i.reserved_by = ?)
                   $scopeSql $skipSql
                 ORDER BY CASE WHEN i.reserved_by = ? THEN 0 ELSE 1 END,
                    inv.inventory_date, inv.id, l.sort_order, l.id, i.sort_order, i.id
                 LIMIT 1",
                array_merge([Owner::STATUS_IN_PROGRESS, $now, $userId], $scopeParams, $skipped, [$userId])
            );
            if ($item === null) {
                return null;
            }

            $until = Clock::inMinutes($this->reservationMinutes);
            $claimed = $this->db->execute(
                'UPDATE items SET reserved_by = ?, reserved_until = ?
                 WHERE id = ? AND quantity IS NULL AND (reserved_by IS NULL OR reserved_until < ? OR reserved_by = ?)',
                [$userId, $until, (int) $item['id'], $now, $userId]
            );
            if ($claimed === 1) {
                $this->db->execute(
                    'UPDATE items SET reserved_by = NULL, reserved_until = NULL WHERE reserved_by = ? AND id <> ?',
                    [$userId, (int) $item['id']]
                );
                $item['reserved_by'] = $userId;
                $item['reserved_until'] = $until;

                return $item;
            }
            // Another counter claimed the article in the meantime; try the next one.
        }

        return null;
    }

    /** Stores the counted quantity if the article is still uncounted and not reserved by someone else. */
    public function save(int $itemId, int $userId, float $quantity): string
    {
        $now = Clock::now();
        $updated = $this->db->execute(
            'UPDATE items SET quantity = ?, counted_by = ?, counted_at = ?, reserved_by = NULL, reserved_until = NULL, updated_at = ?
             WHERE id = ? AND quantity IS NULL
               AND (reserved_by IS NULL OR reserved_by = ? OR reserved_until < ?)
               AND list_id IN (SELECT l.id FROM lists l JOIN inventories inv ON inv.id = l.inventory_id WHERE inv.status = ?)',
            [self::roundQuantity($quantity), $userId, $now, $now, $itemId, $userId, $now, Owner::STATUS_IN_PROGRESS]
        );
        if ($updated === 1) {
            return self::SAVED;
        }

        $item = $this->findActiveItem($itemId);
        if ($item === null) {
            return self::NOT_AVAILABLE;
        }

        return $item['quantity'] !== null ? self::ALREADY_COUNTED : self::RESERVED_BY_OTHER;
    }

    public function release(int $userId, int $itemId): void
    {
        $this->db->execute(
            'UPDATE items SET reserved_by = NULL, reserved_until = NULL WHERE id = ? AND reserved_by = ?',
            [$itemId, $userId]
        );
    }

    /** Changes or resets a quantity the user counted before, while the inventory is in progress. */
    public function correct(int $itemId, int $userId, ?float $quantity, bool $any = false): bool
    {
        $item = $this->findActiveItem($itemId);
        if ($item === null || $item['quantity'] === null) {
            return false;
        }
        if (!$any && (int) $item['counted_by'] !== $userId) {
            return false;
        }
        $now = Clock::now();
        $this->db->update('items', [
            'quantity' => $quantity === null ? null : self::roundQuantity($quantity),
            'counted_by' => $quantity === null ? null : $userId,
            'counted_at' => $quantity === null ? null : $now,
            'updated_at' => $now,
        ], 'id = ?', [$itemId]);

        return true;
    }

    /**
     * Adds an article that was found during counting but is missing from the list.
     *
     * @param array{name:string,article_no:string,unit:string,note:string} $data
     */
    public function addFound(int $listId, int $userId, array $data, float $quantity): int
    {
        $now = Clock::now();

        return (new ItemRepository($this->db))->create($listId, $data + [
            'quantity' => self::roundQuantity($quantity),
            'counted_by' => $userId,
            'counted_at' => $now,
            'added_by' => $userId,
        ]);
    }

    /** @return list<array<string,mixed>> Most recent counts of the user in inventories in progress */
    public function recentCounts(int $userId, int $limit = 50): array
    {
        return $this->db->fetchAll(
            'SELECT i.*, l.name AS list_name, l.location AS list_location, inv.name AS inventory_name
             FROM items i
             JOIN lists l ON l.id = i.list_id
             JOIN inventories inv ON inv.id = l.inventory_id
             WHERE inv.status = ? AND i.counted_by = ? AND i.quantity IS NOT NULL
             ORDER BY i.counted_at DESC, i.id DESC
             LIMIT ?',
            [Owner::STATUS_IN_PROGRESS, $userId, $limit]
        );
    }

    /** @return array<string,mixed>|null Item of an inventory in progress */
    public function findActiveItem(int $itemId): ?array
    {
        return $this->db->fetch(
            'SELECT i.*, l.name AS list_name, l.inventory_id
             FROM items i
             JOIN lists l ON l.id = i.list_id
             JOIN inventories inv ON inv.id = l.inventory_id
             WHERE i.id = ? AND inv.status = ?',
            [$itemId, Owner::STATUS_IN_PROGRESS]
        );
    }

    /** @return array<string,mixed>|null List of an inventory in progress */
    public function findActiveList(int $listId): ?array
    {
        return $this->db->fetch(
            'SELECT l.*, inv.name AS inventory_name FROM lists l
             JOIN inventories inv ON inv.id = l.inventory_id
             WHERE l.id = ? AND inv.status = ?',
            [$listId, Owner::STATUS_IN_PROGRESS]
        );
    }

    public static function roundQuantity(float $quantity): float
    {
        return round($quantity, 3);
    }

    /** @return array{0:string,1:list<int>} */
    private function scope(?int $listId): array
    {
        if ($listId === null) {
            return ['', []];
        }

        return [' AND l.id = ?', [$listId]];
    }
}
