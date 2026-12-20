<?php

declare(strict_types=1);

namespace OpenInventory;

/**
 * Wrapper around the native PHP session with hardened cookie settings,
 * flash messages and the CSRF token.
 */
final class Session
{
    public const COOKIE_NAME = 'oi_session';

    private string $cookiePath = '/';

    private bool $secure = false;

    public function start(string $savePath, bool $secure, string $cookiePath, int $idleTimeout): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $this->cookiePath = $cookiePath === '' ? '/' : $cookiePath;
        $this->secure = $secure;

        if ($savePath !== '' && is_dir($savePath) && is_writable($savePath)) {
            session_save_path($savePath);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cache_limiter', '');
        ini_set('session.gc_maxlifetime', (string) max($idleTimeout, 1440));
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');

        session_name(self::COOKIE_NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $this->cookiePath,
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);

        return $value;
    }

    public function flash(string $type, string $message): void
    {
        $flashes = $_SESSION['_flash'] ?? [];
        $flashes[] = ['type' => $type, 'message' => $message];
        $_SESSION['_flash'] = array_slice($flashes, -10);
    }

    /** @return list<array{type:string,message:string}> */
    public function takeFlashes(): array
    {
        $flashes = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);

        return is_array($flashes) ? $flashes : [];
    }

    /** Issues a new session id and CSRF token, e.g. after login. */
    public function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['_csrf']);
    }

    public function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!headers_sent()) {
                setcookie(self::COOKIE_NAME, '', [
                    'expires' => time() - 3600,
                    'path' => $this->cookiePath,
                    'domain' => '',
                    'secure' => $this->secure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            session_destroy();
        }
    }

    public function csrfToken(): string
    {
        $token = $_SESSION['_csrf'] ?? null;
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['_csrf'] = $token;
        }

        return $token;
    }

    public function isValidCsrfToken(mixed $token): bool
    {
        $expected = $_SESSION['_csrf'] ?? null;

        return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }
}
