<?php

declare(strict_types=1);

namespace OpenInventory\Repository;

use OpenInventory\Database;
use OpenInventory\Support\Clock;

final class TemplateRepository
{
    public function __construct(private Database $db)
    {
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll(
            'SELECT t.*,
                (SELECT COUNT(*) FROM lists l WHERE l.template_id = t.id) AS list_count,
                (SELECT COUNT(*) FROM items i JOIN lists l ON l.id = i.list_id WHERE l.template_id = t.id) AS item_count
             FROM templates t ORDER BY t.name, t.id'
        );
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM templates WHERE id = ?', [$id]);
    }

    public function create(string $name, string $description = ''): int
    {
        $now = Clock::now();

        return $this->db->insert('templates', [
            'name' => $name,
            'description' => $description,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function update(int $id, string $name, string $description): void
    {
        $this->db->update('templates', ['name' => $name, 'description' => $description, 'updated_at' => Clock::now()], 'id = ?', [$id]);
    }

    public function touch(int $id): void
    {
        $this->db->execute('UPDATE templates SET updated_at = ? WHERE id = ?', [Clock::now(), $id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM templates WHERE id = ?', [$id]);
    }
}
