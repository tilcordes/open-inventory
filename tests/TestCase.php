<?php

declare(strict_types=1);

namespace OpenInventory\Tests;

use OpenInventory\Database;
use OpenInventory\Migrator;
use RuntimeException;

/**
 * Minimal base class for the test suite (no external dependencies).
 */
abstract class TestCase
{
    public int $assertions = 0;

    public function setUp(): void
    {
    }

    public function tearDown(): void
    {
    }

    protected function assertTrue(mixed $value, string $message = ''): void
    {
        $this->assertions++;
        if ($value !== true) {
            throw new AssertionFailed($message !== '' ? $message : 'Expected true, got ' . var_export($value, true));
        }
    }

    protected function assertFalse(mixed $value, string $message = ''): void
    {
        $this->assertions++;
        if ($value !== false) {
            throw new AssertionFailed($message !== '' ? $message : 'Expected false, got ' . var_export($value, true));
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new AssertionFailed(($message !== '' ? $message . ': ' : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    protected function assertEqualsFloat(float $expected, ?float $actual, float $delta = 0.00001, string $message = ''): void
    {
        $this->assertions++;
        if ($actual === null || abs($expected - $actual) > $delta) {
            throw new AssertionFailed(($message !== '' ? $message . ': ' : '') . 'expected ' . $expected . ', got ' . var_export($actual, true));
        }
    }

    protected function assertContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new AssertionFailed(($message !== '' ? $message . ': ' : '') . 'string does not contain ' . var_export($needle, true));
        }
    }

    protected function assertNotContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (str_contains($haystack, $needle)) {
            throw new AssertionFailed(($message !== '' ? $message . ': ' : '') . 'string contains ' . var_export($needle, true));
        }
    }

    protected function assertCount(int $expected, array $value, string $message = ''): void
    {
        $this->assertSame($expected, count($value), $message !== '' ? $message : 'count');
    }

    /** @param class-string<\Throwable> $class */
    protected function assertThrows(string $class, callable $callback, string $message = ''): void
    {
        $this->assertions++;
        try {
            $callback();
        } catch (\Throwable $e) {
            if ($e instanceof $class) {
                return;
            }
            throw new AssertionFailed(($message !== '' ? $message . ': ' : '') . 'expected ' . $class . ', got ' . $e::class . ' (' . $e->getMessage() . ')');
        }
        throw new AssertionFailed(($message !== '' ? $message . ': ' : '') . 'expected exception ' . $class);
    }

    /**
     * A migrated, empty database. SQLite in memory by default; MySQL when
     * OI_TEST_DB_DRIVER=mysql and the OI_TEST_DB_* variables are set.
     * Warning: all tables of the MySQL test database are dropped.
     */
    protected function database(): Database
    {
        $driver = getenv('OI_TEST_DB_DRIVER') ?: 'sqlite';
        if ($driver === 'mysql') {
            $db = Database::connect([
                'driver' => 'mysql',
                'host' => getenv('OI_TEST_DB_HOST') ?: '127.0.0.1',
                'port' => (int) (getenv('OI_TEST_DB_PORT') ?: 3306),
                'name' => getenv('OI_TEST_DB_NAME') ?: 'open_inventory_test',
                'user' => getenv('OI_TEST_DB_USER') ?: 'root',
                'password' => getenv('OI_TEST_DB_PASSWORD') ?: '',
            ]);
            $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($db->fetchColumn('SHOW TABLES') as $table) {
                $db->pdo()->exec('DROP TABLE `' . str_replace('`', '', (string) $table) . '`');
            }
            $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
        } elseif ($driver === 'sqlite') {
            $db = Database::connect(['driver' => 'sqlite', 'path' => ':memory:']);
        } else {
            throw new RuntimeException('Unsupported test database driver.');
        }
        (new Migrator($db, OI_ROOT . '/migrations'))->migrate();

        return $db;
    }
}

final class AssertionFailed extends RuntimeException
{
}
