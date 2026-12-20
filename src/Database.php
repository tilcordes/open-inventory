<?php

declare(strict_types=1);

namespace OpenInventory;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Thin PDO wrapper supporting SQLite and MySQL/MariaDB.
 *
 * All queries use positional placeholders; identifiers passed to insert() and
 * update() are validated and must never originate from user input.
 */
final class Database
{
    private int $transactionDepth = 0;

    private function __construct(private PDO $pdo, private string $driver)
    {
    }

    /** @param array<string,mixed> $config */
    public static function connect(array $config): self
    {
        $driver = (string) ($config['driver'] ?? 'sqlite');
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];

        if ($driver === 'sqlite') {
            if (!extension_loaded('pdo_sqlite')) {
                throw new ConfigurationException('The PHP extension "pdo_sqlite" is required for SQLite databases.');
            }
            $path = (string) ($config['path'] ?? '');
            if ($path === '') {
                throw new ConfigurationException('No SQLite database path is configured.');
            }
            if ($path !== ':memory:') {
                $dir = dirname($path);
                if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
                    throw new ConfigurationException('The database directory could not be created. Please check the permissions of the storage directory.');
                }
            }
            try {
                $pdo = new PDO('sqlite:' . $path, null, null, $options);
            } catch (PDOException $e) {
                throw new ConfigurationException('The SQLite database could not be opened. Please check the permissions of the storage directory.', $e->getMessage());
            }
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 10000');
            if (!empty($config['sqlite_wal'])) {
                $pdo->exec('PRAGMA journal_mode = WAL');
            }

            return new self($pdo, 'sqlite');
        }

        if ($driver === 'mysql') {
            if (!extension_loaded('pdo_mysql')) {
                throw new ConfigurationException('The PHP extension "pdo_mysql" is required for MySQL/MariaDB databases.');
            }
            $socket = (string) ($config['socket'] ?? '');
            $dsn = $socket !== ''
                ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, (string) $config['name'])
                : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', (string) $config['host'], (int) $config['port'], (string) $config['name']);
            $options[PDO::ATTR_EMULATE_PREPARES] = false;
            $options[self::mysqlFoundRowsAttribute()] = true;
            try {
                $pdo = new PDO($dsn, (string) ($config['user'] ?? ''), (string) ($config['password'] ?? ''), $options);
            } catch (PDOException $e) {
                // Re-thrown without the original trace, which may contain the credentials.
                throw new ConfigurationException('The database connection failed. Please check the database settings.', $e->getMessage());
            }
            $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
            $pdo->exec("SET time_zone = '+00:00'");

            return new self($pdo, 'mysql');
        }

        throw new ConfigurationException(sprintf('Unsupported database driver "%s".', $driver));
    }

    private static function mysqlFoundRowsAttribute(): int
    {
        // PHP 8.4 introduced driver specific classes; the generic constant is deprecated later on.
        if (class_exists('Pdo\\Mysql')) {
            return (int) constant('Pdo\\Mysql::ATTR_FOUND_ROWS');
        }

        return (int) constant('PDO::MYSQL_ATTR_FOUND_ROWS');
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** @param array<int,mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $position = 1;
        foreach ($params as $value) {
            if ($value === null) {
                $stmt->bindValue($position, null, PDO::PARAM_NULL);
            } elseif (is_int($value)) {
                $stmt->bindValue($position, $value, PDO::PARAM_INT);
            } elseif (is_bool($value)) {
                $stmt->bindValue($position, $value ? 1 : 0, PDO::PARAM_INT);
            } elseif (is_float($value)) {
                $stmt->bindValue($position, self::floatToString($value), PDO::PARAM_STR);
            } else {
                $stmt->bindValue($position, (string) $value, PDO::PARAM_STR);
            }
            $position++;
        }
        $stmt->execute();

        return $stmt;
    }

    /**
     * @param array<int,mixed> $params
     * @return array<string,mixed>|null
     */
    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int,mixed> $params
     * @return list<array<string,mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** @param array<int,mixed> $params */
    public function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @param array<int,mixed> $params
     * @return list<mixed>
     */
    public function fetchColumn(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @param array<int,mixed> $params */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /** @param array<string,mixed> $data */
    public function insert(string $table, array $data): int
    {
        self::assertIdentifier($table);
        $columns = array_keys($data);
        array_walk($columns, [self::class, 'assertIdentifier']);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', array_fill(0, count($columns), '?'))
        );
        $this->run($sql, array_values($data));

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string,mixed> $data
     * @param array<int,mixed> $whereParams
     */
    public function update(string $table, array $data, string $where, array $whereParams): int
    {
        self::assertIdentifier($table);
        $sets = [];
        foreach (array_keys($data) as $column) {
            self::assertIdentifier($column);
            $sets[] = $column . ' = ?';
        }
        $sql = sprintf('UPDATE %s SET %s WHERE %s', $table, implode(', ', $sets), $where);

        return $this->execute($sql, array_merge(array_values($data), $whereParams));
    }

    /**
     * Runs the callback inside a transaction. Nested calls join the outer
     * transaction. SQLite transactions are started with BEGIN IMMEDIATE to
     * avoid lock upgrade conflicts between concurrent writers.
     *
     * @template T
     * @param callable(self):T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        if ($this->transactionDepth > 0) {
            $this->transactionDepth++;
            try {
                return $callback($this);
            } finally {
                $this->transactionDepth--;
            }
        }

        if ($this->driver === 'sqlite') {
            $this->pdo->exec('BEGIN IMMEDIATE');
        } else {
            $this->pdo->beginTransaction();
        }
        $this->transactionDepth = 1;

        try {
            $result = $callback($this);
            if ($this->driver === 'sqlite') {
                $this->pdo->exec('COMMIT');
            } else {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $e) {
            try {
                if ($this->driver === 'sqlite') {
                    $this->pdo->exec('ROLLBACK');
                } elseif ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable) {
                // The original exception is more relevant.
            }
            throw $e;
        } finally {
            $this->transactionDepth = 0;
        }
    }

    public static function floatToString(float $value, int $decimals = 6): string
    {
        $formatted = number_format($value, $decimals, '.', '');
        if (str_contains($formatted, '.')) {
            $formatted = rtrim(rtrim($formatted, '0'), '.');
        }

        return $formatted === '-0' ? '0' : $formatted;
    }

    private static function assertIdentifier(string $name): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
            throw new RuntimeException('Invalid SQL identifier.');
        }
    }
}
