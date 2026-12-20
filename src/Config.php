<?php

declare(strict_types=1);

namespace OpenInventory;

use RuntimeException;

/**
 * Application configuration assembled from defaults, config/config.php and
 * environment variables (in increasing order of precedence).
 */
final class Config
{
    /** Environment variable => [config key, type] */
    private const ENV_MAP = [
        'OI_APP_URL' => ['app.url', 'string'],
        'OI_LANGUAGE' => ['app.language', 'string'],
        'OI_TIMEZONE' => ['app.timezone', 'string'],
        'OI_URL_REWRITE' => ['app.url_rewrite', 'bool'],
        'OI_BASE_PATH' => ['app.base_path', 'string'],
        'OI_TRUSTED_PROXIES' => ['app.trusted_proxies', 'list'],
        'OI_DEBUG' => ['app.debug', 'bool'],
        'OI_STORAGE_PATH' => ['storage_path', 'string'],
        'OI_DB_DRIVER' => ['database.driver', 'string'],
        'OI_DB_PATH' => ['database.path', 'string'],
        'OI_DB_HOST' => ['database.host', 'string'],
        'OI_DB_PORT' => ['database.port', 'int'],
        'OI_DB_NAME' => ['database.name', 'string'],
        'OI_DB_USER' => ['database.user', 'string'],
        'OI_DB_PASSWORD' => ['database.password', 'string'],
        'OI_DB_SOCKET' => ['database.socket', 'string'],
        'OI_MAIL_TRANSPORT' => ['mail.transport', 'string'],
        'OI_MAIL_HOST' => ['mail.host', 'string'],
        'OI_MAIL_PORT' => ['mail.port', 'int'],
        'OI_MAIL_ENCRYPTION' => ['mail.encryption', 'string'],
        'OI_MAIL_USERNAME' => ['mail.username', 'string'],
        'OI_MAIL_PASSWORD' => ['mail.password', 'string'],
        'OI_MAIL_FROM_ADDRESS' => ['mail.from_address', 'string'],
        'OI_MAIL_FROM_NAME' => ['mail.from_name', 'string'],
        'OI_MAIL_VERIFY_PEER' => ['mail.verify_peer', 'bool'],
        'OI_MAIL_ALLOW_INSECURE_AUTH' => ['mail.allow_insecure_auth', 'bool'],
        'OI_MAIL_TIMEOUT' => ['mail.timeout', 'int'],
        'OI_SESSION_IDLE_TIMEOUT' => ['security.session_idle_timeout', 'int'],
        'OI_LOGIN_MAX_ATTEMPTS' => ['security.login_max_attempts', 'int'],
        'OI_LOGIN_LOCKOUT_MINUTES' => ['security.login_lockout_minutes', 'int'],
        'OI_PASSWORD_MIN_LENGTH' => ['security.password_min_length', 'int'],
        'OI_RESERVATION_MINUTES' => ['security.reservation_minutes', 'int'],
    ];

    /** @param array<string,mixed> $data */
    public function __construct(private array $data)
    {
    }

    /**
     * @param array<string,string>|null $env Environment values, defaults to getenv()
     */
    public static function load(?string $file = null, ?array $env = null): self
    {
        $root = dirname(__DIR__);
        $env ??= self::environment();
        $data = self::defaults($root);

        $file ??= ($env['OI_CONFIG_FILE'] ?? '') !== '' ? $env['OI_CONFIG_FILE'] : $root . '/config/config.php';
        if (is_file($file)) {
            $fileData = require $file;
            if (!is_array($fileData)) {
                throw new RuntimeException('The configuration file must return an array.');
            }
            $data = self::merge($data, $fileData);
        }

        foreach (self::ENV_MAP as $name => [$key, $type]) {
            $value = self::envValue($env, $name);
            if ($value === null) {
                continue;
            }
            self::setPath($data, $key, self::cast($value, $type));
        }

        $data['storage_path'] = rtrim((string) $data['storage_path'], '/\\');
        if ((string) ($data['database']['path'] ?? '') === '') {
            $data['database']['path'] = $data['storage_path'] . '/database/open-inventory.sqlite';
        }
        if (!is_array($data['app']['trusted_proxies'])) {
            $data['app']['trusted_proxies'] = self::cast((string) $data['app']['trusted_proxies'], 'list');
        }

        return new self($data);
    }

    /** @return array<string,mixed> */
    private static function defaults(string $root): array
    {
        return [
            'app' => [
                'url' => '',
                'language' => 'en',
                'timezone' => 'Europe/Berlin',
                'url_rewrite' => true,
                'base_path' => '',
                'trusted_proxies' => [],
                'debug' => false,
            ],
            'storage_path' => $root . '/storage',
            'database' => [
                'driver' => 'sqlite',
                'path' => '',
                'sqlite_wal' => false,
                'host' => '127.0.0.1',
                'port' => 3306,
                'name' => 'open_inventory',
                'user' => '',
                'password' => '',
                'socket' => '',
            ],
            'mail' => [
                'transport' => 'smtp',
                'host' => '',
                'port' => 587,
                'encryption' => 'tls',
                'username' => '',
                'password' => '',
                'from_address' => '',
                'from_name' => 'Open Inventory',
                'verify_peer' => true,
                'allow_insecure_auth' => false,
                'timeout' => 15,
            ],
            'security' => [
                'session_idle_timeout' => 7200,
                'login_max_attempts' => 5,
                'login_lockout_minutes' => 15,
                'password_min_length' => 10,
                'reservation_minutes' => 10,
            ],
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->data;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key, $default);

        return is_scalar($value) ? (string) $value : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default);

        return is_bool($value) ? $value : self::cast((string) $value, 'bool');
    }

    public function storagePath(string $sub = ''): string
    {
        $base = (string) $this->data['storage_path'];

        return $sub === '' ? $base : $base . '/' . ltrim($sub, '/');
    }

    /** @return array<string,mixed> */
    public function section(string $key): array
    {
        $value = $this->get($key, []);

        return is_array($value) ? $value : [];
    }

    /**
     * Reads the relevant variables one by one: with Apache and mod_php,
     * getenv($name) also sees variables passed with SetEnv/PassEnv.
     *
     * @return array<string,string>
     */
    private static function environment(): array
    {
        $env = [];
        foreach (array_merge(['OI_CONFIG_FILE'], array_keys(self::ENV_MAP)) as $name) {
            foreach ([$name, $name . '_FILE'] as $variable) {
                $value = getenv($variable);
                if (is_string($value)) {
                    $env[$variable] = $value;
                } elseif (isset($_SERVER[$variable]) && is_string($_SERVER[$variable])) {
                    $env[$variable] = $_SERVER[$variable];
                }
            }
        }

        return $env;
    }

    /** @param array<string,string|false> $env */
    private static function envValue(array $env, string $name): ?string
    {
        $fileVar = $env[$name . '_FILE'] ?? '';
        if (is_string($fileVar) && $fileVar !== '') {
            if (!is_readable($fileVar)) {
                throw new RuntimeException(sprintf('The file referenced by %s_FILE is not readable.', $name));
            }

            return trim((string) file_get_contents($fileVar));
        }
        $value = $env[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    private static function cast(string $value, string $type): mixed
    {
        return match ($type) {
            'bool' => in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true),
            'int' => (int) trim($value),
            'list' => array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $v): bool => $v !== '')),
            default => $value,
        };
    }

    /** @param array<string,mixed> $data */
    private static function setPath(array &$data, string $key, mixed $value): void
    {
        $ref = &$data;
        foreach (explode('.', $key) as $segment) {
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }

    /**
     * @param array<string,mixed> $base
     * @param array<string,mixed> $override
     * @return array<string,mixed>
     */
    private static function merge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key]) && !array_is_list($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
