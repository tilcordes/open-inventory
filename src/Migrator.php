<?php

declare(strict_types=1);

namespace OpenInventory;

use OpenInventory\Support\Clock;
use PDOException;
use RuntimeException;

/**
 * Applies the numbered schema migrations from the "migrations" directory.
 * Each migration file returns an array with one list of statements per driver.
 */
final class Migrator
{
    public function __construct(private Database $db, private string $directory)
    {
    }

    /** @return array<int,string> version => file */
    public function available(): array
    {
        $result = [];
        foreach (glob($this->directory . '/*.php') ?: [] as $file) {
            if (preg_match('/^(\d+)_[a-z0-9_]+\.php$/', basename($file), $m) === 1) {
                $result[(int) $m[1]] = $file;
            }
        }
        ksort($result);

        return $result;
    }

    public function currentVersion(): int
    {
        try {
            return (int) $this->db->fetchValue('SELECT MAX(version) FROM schema_migrations');
        } catch (PDOException) {
            return 0;
        }
    }

    public function isUpToDate(): bool
    {
        $available = $this->available();

        return $available === [] || $this->currentVersion() >= max(array_keys($available));
    }

    public function migrateIfNeeded(): void
    {
        if (!$this->isUpToDate()) {
            $this->migrate();
        }
    }

    /** @return list<int> applied versions */
    public function migrate(): array
    {
        $driver = $this->db->driver();
        $this->db->pdo()->exec($driver === 'mysql'
            ? 'CREATE TABLE IF NOT EXISTS schema_migrations (version INT UNSIGNED NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            : 'CREATE TABLE IF NOT EXISTS schema_migrations (version INTEGER NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL)');

        if ($driver === 'mysql') {
            $locked = (int) $this->db->fetchValue("SELECT GET_LOCK('open_inventory_migrations', 30)");
            if ($locked !== 1) {
                throw new RuntimeException('Could not acquire the migration lock.');
            }
            try {
                return $this->applyPending($driver);
            } finally {
                $this->db->fetchValue("SELECT RELEASE_LOCK('open_inventory_migrations')");
            }
        }

        return $this->applyPending($driver);
    }

    /** @return list<int> */
    private function applyPending(string $driver): array
    {
        $applied = [];
        foreach ($this->available() as $version => $file) {
            $definition = require $file;
            $statements = is_array($definition) ? ($definition[$driver] ?? null) : null;
            if (!is_array($statements)) {
                throw new RuntimeException(sprintf('Migration %d has no statements for driver "%s".', $version, $driver));
            }

            $apply = function () use ($version, $statements): bool {
                $exists = $this->db->fetchValue('SELECT COUNT(*) FROM schema_migrations WHERE version = ?', [$version]);
                if ((int) $exists > 0) {
                    return false;
                }
                foreach ($statements as $statement) {
                    $this->db->pdo()->exec($statement);
                }
                $this->db->insert('schema_migrations', ['version' => $version, 'applied_at' => Clock::now()]);

                return true;
            };

            // MySQL commits DDL implicitly, so a transaction would not protect anything there.
            $done = $driver === 'sqlite' ? $this->db->transaction($apply) : $apply();
            if ($done) {
                $applied[] = $version;
            }
        }

        return $applied;
    }
}
