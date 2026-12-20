<?php

declare(strict_types=1);

namespace OpenInventory\Support;

use OpenInventory\Database;

/**
 * Counts events (e.g. failed logins) per scope and key in a sliding window.
 * Keys are stored hashed so that the table contains no e-mail or IP addresses.
 */
final class RateLimiter
{
    public function __construct(private Database $db)
    {
    }

    public static function key(string $value): string
    {
        return hash('sha256', mb_strtolower(trim($value)));
    }

    public function tooMany(string $scope, string $key, int $max, int $windowSeconds): bool
    {
        return $this->count($scope, $key, $windowSeconds) >= $max;
    }

    public function count(string $scope, string $key, int $windowSeconds): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM login_attempts WHERE scope = ? AND key_hash = ? AND created_at >= ?',
            [$scope, $key, Clock::agoSeconds($windowSeconds)]
        );
    }

    public function hit(string $scope, string $key): void
    {
        $this->db->insert('login_attempts', ['scope' => $scope, 'key_hash' => $key, 'created_at' => Clock::now()]);
        if (random_int(1, 50) === 1) {
            $this->db->execute('DELETE FROM login_attempts WHERE created_at < ?', [Clock::agoSeconds(86400)]);
        }
    }

    public function clear(string $scope, string $key): void
    {
        $this->db->execute('DELETE FROM login_attempts WHERE scope = ? AND key_hash = ?', [$scope, $key]);
    }
}
