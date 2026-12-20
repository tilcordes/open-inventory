<?php

declare(strict_types=1);

namespace OpenInventory\Service;

use OpenInventory\Database;
use OpenInventory\Support\Clock;

/**
 * Life cycle of templates and inventories: templates become inventories in
 * progress, completed inventories can become new templates.
 */
final class InventoryService
{
    public function __construct(private Database $db)
    {
    }

    public function start(string $name, string $date, ?int $templateId, ?int $userId): int
    {
        return $this->db->transaction(function () use ($name, $date, $templateId, $userId): int {
            $now = Clock::now();
            $inventoryId = $this->db->insert('inventories', [
                'name' => $name,
                'inventory_date' => $date,
                'status' => Owner::STATUS_IN_PROGRESS,
                'template_id' => $templateId,
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($templateId !== null) {
                $this->copyLists('template_id', $templateId, 'inventory_id', $inventoryId);
            }

            return $inventoryId;
        });
    }

    public function createTemplateFromInventory(int $inventoryId, string $name, string $description = ''): int
    {
        return $this->db->transaction(function () use ($inventoryId, $name, $description): int {
            $templateId = $this->createTemplate($name, $description);
            $this->copyLists('inventory_id', $inventoryId, 'template_id', $templateId);

            return $templateId;
        });
    }

    public function duplicateTemplate(int $templateId, string $name): int
    {
        return $this->db->transaction(function () use ($templateId, $name): int {
            $source = $this->db->fetch('SELECT description FROM templates WHERE id = ?', [$templateId]);
            $newId = $this->createTemplate($name, (string) ($source['description'] ?? ''));
            $this->copyLists('template_id', $templateId, 'template_id', $newId);

            return $newId;
        });
    }

    /**
     * Marks the inventory as completed. Optionally records all uncounted
     * articles with a quantity of zero.
     */
    public function complete(int $inventoryId, ?int $userId, bool $zeroUncounted): void
    {
        $this->db->transaction(function () use ($inventoryId, $userId, $zeroUncounted): void {
            $now = Clock::now();
            if ($zeroUncounted) {
                $this->db->execute(
                    'UPDATE items SET quantity = 0, counted_by = ?, counted_at = ?, updated_at = ?
                     WHERE quantity IS NULL AND list_id IN (SELECT id FROM lists WHERE inventory_id = ?)',
                    [$userId, $now, $now, $inventoryId]
                );
            }
            $this->releaseReservations($inventoryId);
            $this->db->update('inventories', [
                'status' => Owner::STATUS_COMPLETED,
                'completed_at' => $now,
                'completed_by' => $userId,
                'updated_at' => $now,
            ], 'id = ?', [$inventoryId]);
        });
    }

    public function reopen(int $inventoryId): void
    {
        $this->db->update('inventories', [
            'status' => Owner::STATUS_IN_PROGRESS,
            'completed_at' => null,
            'completed_by' => null,
            'updated_at' => Clock::now(),
        ], 'id = ?', [$inventoryId]);
    }

    public function uncountedCount(int $inventoryId): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM items i JOIN lists l ON l.id = i.list_id WHERE l.inventory_id = ? AND i.quantity IS NULL',
            [$inventoryId]
        );
    }

    private function releaseReservations(int $inventoryId): void
    {
        $this->db->execute(
            'UPDATE items SET reserved_by = NULL, reserved_until = NULL WHERE list_id IN (SELECT id FROM lists WHERE inventory_id = ?)',
            [$inventoryId]
        );
    }

    private function createTemplate(string $name, string $description): int
    {
        $now = Clock::now();

        return $this->db->insert('templates', [
            'name' => $name,
            'description' => $description,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Copies lists and items (without counting data) from one owner to another.
     * The item key is kept so that articles can be matched across inventories.
     */
    private function copyLists(string $fromColumn, int $fromId, string $toColumn, int $toId): void
    {
        $allowed = ['template_id', 'inventory_id'];
        if (!in_array($fromColumn, $allowed, true) || !in_array($toColumn, $allowed, true)) {
            throw new \InvalidArgumentException('Invalid owner column.');
        }
        $now = Clock::now();
        $lists = $this->db->fetchAll("SELECT * FROM lists WHERE $fromColumn = ? ORDER BY sort_order, id", [$fromId]);
        $position = 0;
        foreach ($lists as $list) {
            $position += 10;
            $newListId = $this->db->insert('lists', [
                $toColumn => $toId,
                'name' => $list['name'],
                'location' => $list['location'],
                'sort_order' => $position,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->db->execute(
                'INSERT INTO items (list_id, item_key, name, article_no, unit, price, note, sort_order, created_at, updated_at)
                 SELECT ?, item_key, name, article_no, unit, price, note, sort_order, ?, ?
                 FROM items WHERE list_id = ? ORDER BY sort_order, id',
                [$newListId, $now, $now, (int) $list['id']]
            );
        }
    }
}
