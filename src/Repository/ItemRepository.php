<?php

declare(strict_types=1);

namespace OpenInventory\Repository;

use OpenInventory\Database;
use OpenInventory\Service\Owner;
use OpenInventory\Support\Clock;

final class ItemRepository
{
    public function __construct(private Database $db)
    {
    }

    public static function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    /** @return list<array<string,mixed>> */
    public function forList(int $listId): array
    {
        return $this->db->fetchAll(
            'SELECT i.*, cu.name AS counted_by_name, au.name AS added_by_name
             FROM items i
             LEFT JOIN users cu ON cu.id = i.counted_by
             LEFT JOIN users au ON au.id = i.added_by
             WHERE i.list_id = ?
             ORDER BY i.sort_order, i.id',
            [$listId]
        );
    }

    /** @return list<array<string,mixed>> All items of the owner with their list data, in display order */
    public function forOwner(Owner $owner, ?int $listId = null): array
    {
        $column = $owner->column();
        $sql = "SELECT i.*, l.name AS list_name, l.location AS list_location, cu.name AS counted_by_name
                FROM items i
                JOIN lists l ON l.id = i.list_id
                LEFT JOIN users cu ON cu.id = i.counted_by
                WHERE l.$column = ?";
        $params = [$owner->id()];
        if ($listId !== null) {
            $sql .= ' AND l.id = ?';
            $params[] = $listId;
        }
        $sql .= ' ORDER BY l.sort_order, l.id, i.sort_order, i.id';

        return $this->db->fetchAll($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function findInList(int $listId, int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM items WHERE id = ? AND list_id = ?', [$id, $listId]);
    }

    /** @param array<string,mixed> $data */
    public function create(int $listId, array $data): int
    {
        $max = (int) $this->db->fetchValue('SELECT COALESCE(MAX(sort_order), 0) FROM items WHERE list_id = ?', [$listId]);
        $now = Clock::now();

        return $this->db->insert('items', [
            'list_id' => $listId,
            'item_key' => $data['item_key'] ?? self::newKey(),
            'name' => $data['name'],
            'article_no' => $data['article_no'] ?? '',
            'unit' => $data['unit'] ?? '',
            'price' => $data['price'] ?? null,
            'note' => $data['note'] ?? '',
            'sort_order' => $max + 10,
            'quantity' => $data['quantity'] ?? null,
            'counted_by' => $data['counted_by'] ?? null,
            'counted_at' => $data['counted_at'] ?? null,
            'added_by' => $data['added_by'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $data['updated_at'] = Clock::now();
        $this->db->update('items', $data, 'id = ?', [$id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM items WHERE id = ?', [$id]);
    }

    public function move(int $listId, int $id, string $direction): void
    {
        $this->db->transaction(function () use ($listId, $id, $direction): void {
            $ids = array_map('intval', $this->db->fetchColumn('SELECT id FROM items WHERE list_id = ? ORDER BY sort_order, id', [$listId]));
            (new ListRepository($this->db))->reorder('items', $ids, $id, $direction);
        });
    }

    /** @return list<string> Units used so far, for suggestions */
    public function knownUnits(): array
    {
        return array_map('strval', $this->db->fetchColumn(
            "SELECT unit FROM items WHERE unit <> '' GROUP BY unit ORDER BY COUNT(*) DESC, unit LIMIT 30"
        ));
    }
}
