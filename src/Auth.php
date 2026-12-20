<?php

declare(strict_types=1);

namespace OpenInventory;

use OpenInventory\Repository\UserRepository;

/**
 * Tracks the signed-in user. A session stays valid only while the stored
 * session version matches the user's record, so changing a password,
 * deactivating an account or changing its rights ends all its sessions.
 */
final class Auth
{
    /** @var array<string,mixed>|null */
    private ?array $user = null;

    /** @var list<string> */
    private array $permissions = [];

    private bool $expired = false;

    public function __construct(private UserRepository $users, private Session $session, private int $idleTimeout)
    {
    }

    public function loadUser(): void
    {
        $id = $this->session->get('auth_user');
        if (!is_int($id)) {
            return;
        }
        $last = (int) $this->session->get('auth_last_activity', 0);
        if ($this->idleTimeout > 0 && time() - $last > $this->idleTimeout) {
            $this->clear();
            $this->expired = true;

            return;
        }
        $user = $this->users->find($id);
        if ($user === null
            || (int) $user['is_active'] !== 1
            || (int) $user['session_version'] !== (int) $this->session->get('auth_version')) {
            $this->clear();

            return;
        }
        $this->user = $user;
        $this->permissions = $this->users->permissions($id);
        $this->session->set('auth_last_activity', time());
    }

    /** @param array<string,mixed> $user */
    public function login(array $user): void
    {
        $this->session->regenerate();
        $this->session->set('auth_user', (int) $user['id']);
        $this->session->set('auth_version', (int) $user['session_version']);
        $this->session->set('auth_last_activity', time());
        $this->user = $user;
        $this->permissions = $this->users->permissions((int) $user['id']);
    }

    public function logout(): void
    {
        $this->session->destroy();
        $this->user = null;
        $this->permissions = [];
    }

    /** Keeps the current session valid after the session version was increased. */
    public function refreshSessionVersion(int $version): void
    {
        $this->session->regenerate();
        $this->session->set('auth_version', $version);
        if ($this->user !== null) {
            $this->user['session_version'] = $version;
        }
    }

    public function check(): bool
    {
        return $this->user !== null;
    }

    public function sessionExpired(): bool
    {
        return $this->expired;
    }

    /** @return array<string,mixed>|null */
    public function user(): ?array
    {
        return $this->user;
    }

    public function id(): ?int
    {
        return $this->user === null ? null : (int) $this->user['id'];
    }

    public function name(): string
    {
        return $this->user === null ? '' : (string) $this->user['name'];
    }

    public function mustChangePassword(): bool
    {
        return $this->user !== null && (int) $this->user['must_change_password'] === 1;
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return $this->permissions;
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function canAny(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->can($permission)) {
                return true;
            }
        }

        return false;
    }

    public function isAdmin(): bool
    {
        return $this->permissions !== [];
    }

    private function clear(): void
    {
        $this->session->remove('auth_user');
        $this->session->remove('auth_version');
        $this->session->remove('auth_last_activity');
        $this->user = null;
        $this->permissions = [];
    }
}
