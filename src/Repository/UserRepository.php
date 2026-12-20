<?php

declare(strict_types=1);

namespace OpenInventory\Repository;

use OpenInventory\Database;
use OpenInventory\Permissions;
use OpenInventory\Support\Clock;

final class UserRepository
{
    public function __construct(private Database $db)
    {
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->fetch('SELECT * FROM users WHERE email = ?', [self::normalizeEmail($email)]);
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll('SELECT * FROM users ORDER BY name, email');
    }

    public function count(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM users');
    }

    public function exists(): bool
    {
        return $this->db->fetchValue('SELECT id FROM users LIMIT 1') !== null;
    }

    /** @return list<string> */
    public function permissions(int $userId): array
    {
        $values = array_map('strval', $this->db->fetchColumn('SELECT permission FROM user_permissions WHERE user_id = ?', [$userId]));

        return Permissions::sanitize($values);
    }

    /** @return array<int,list<string>> */
    public function permissionsByUser(): array
    {
        $map = [];
        foreach ($this->db->fetchAll('SELECT user_id, permission FROM user_permissions') as $row) {
            $map[(int) $row['user_id']][] = (string) $row['permission'];
        }
        foreach ($map as $id => $permissions) {
            $map[$id] = Permissions::sanitize($permissions);
        }

        return $map;
    }

    /** @param list<string> $permissions */
    public function create(string $name, string $email, string $passwordHash, bool $mustChangePassword, array $permissions): int
    {
        return $this->db->transaction(function () use ($name, $email, $passwordHash, $mustChangePassword, $permissions): int {
            $now = Clock::now();
            $id = $this->db->insert('users', [
                'email' => self::normalizeEmail($email),
                'name' => $name,
                'password_hash' => $passwordHash,
                'is_active' => 1,
                'must_change_password' => $mustChangePassword ? 1 : 0,
                'session_version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->setPermissions($id, $permissions);

            return $id;
        });
    }

    /** @param array<string,mixed> $fields */
    public function update(int $id, array $fields): void
    {
        if (isset($fields['email'])) {
            $fields['email'] = self::normalizeEmail((string) $fields['email']);
        }
        $fields['updated_at'] = Clock::now();
        $this->db->update('users', $fields, 'id = ?', [$id]);
    }

    /** @param list<string> $permissions */
    public function setPermissions(int $id, array $permissions): void
    {
        $this->db->transaction(function () use ($id, $permissions): void {
            $this->db->execute('DELETE FROM user_permissions WHERE user_id = ?', [$id]);
            foreach (Permissions::sanitize($permissions) as $permission) {
                $this->db->insert('user_permissions', ['user_id' => $id, 'permission' => $permission]);
            }
        });
    }

    public function delete(int $id): void
    {
        $this->db->transaction(function () use ($id): void {
            $this->db->execute('UPDATE items SET reserved_by = NULL, reserved_until = NULL WHERE reserved_by = ?', [$id]);
            $this->db->execute('DELETE FROM users WHERE id = ?', [$id]);
        });
    }

    /** Invalidates all sessions of the user and returns the new version. */
    public function bumpSessionVersion(int $id): int
    {
        $this->db->execute('UPDATE users SET session_version = session_version + 1, updated_at = ? WHERE id = ?', [Clock::now(), $id]);

        return (int) $this->db->fetchValue('SELECT session_version FROM users WHERE id = ?', [$id]);
    }

    public function countActiveWithPermission(string $permission, ?int $excludeUserId = null): int
    {
        $sql = 'SELECT COUNT(*) FROM users u JOIN user_permissions p ON p.user_id = u.id WHERE u.is_active = 1 AND p.permission = ?';
        $params = [$permission];
        if ($excludeUserId !== null) {
            $sql .= ' AND u.id <> ?';
            $params[] = $excludeUserId;
        }

        return (int) $this->db->fetchValue($sql, $params);
    }

    public function emailTaken(string $email, ?int $exceptId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM users WHERE email = ?';
        $params = [self::normalizeEmail($email)];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        return (int) $this->db->fetchValue($sql, $params) > 0;
    }

    public function touchLogin(int $id): void
    {
        $this->db->execute('UPDATE users SET last_login_at = ? WHERE id = ?', [Clock::now(), $id]);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function isValidEmail(string $email): bool
    {
        return strlen($email) <= 190
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && preg_match('/[\r\n]/', $email) !== 1;
    }
}
