<?php

declare(strict_types=1);

namespace OpenInventory\Support;

use OpenInventory\Database;

/**
 * Records administrative actions for traceability.
 */
final class AuditLog
{
    public function __construct(private Database $db)
    {
    }

    /** @param array<string,mixed> $details */
    public function record(?int $userId, string $userName, string $action, array $details = [], string $ip = ''): void
    {
        $this->db->insert('audit_log', [
            'user_id' => $userId,
            'user_name' => mb_substr($userName, 0, 190),
            'action' => $action,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}',
            'ip' => mb_substr($ip, 0, 45),
            'created_at' => Clock::now(),
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function latest(int $limit = 200, int $offset = 0): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM audit_log ORDER BY id DESC LIMIT ? OFFSET ?',
            [max(1, $limit), max(0, $offset)]
        );
    }

    public function count(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM audit_log');
    }
}
