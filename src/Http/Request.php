<?php

declare(strict_types=1);

namespace OpenInventory\Http;

use OpenInventory\Support\IpUtils;

final class Request
{
    public string $path = '/';

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $post
     * @param array<string,mixed> $files
     * @param array<string,mixed> $server
     * @param array<string,mixed> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $uriPath,
        public readonly array $query,
        public readonly array $post,
        public readonly array $files,
        public readonly array $server,
        private readonly bool $secure,
        private readonly string $ip,
        public readonly array $cookies = [],
    ) {
        $this->path = $uriPath;
    }

    /** @param list<string> $trustedProxies */
    public static function fromGlobals(array $trustedProxies): self
    {
        $server = $_SERVER;
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($server['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? rawurldecode($path) : '/';
        if (str_contains($path, "\0") || !mb_check_encoding($path, 'UTF-8')) {
            $path = '/';
        }

        $remote = (string) ($server['REMOTE_ADDR'] ?? '');
        $trusted = $remote !== '' && IpUtils::matches($remote, $trustedProxies);

        $https = strtolower((string) ($server['HTTPS'] ?? ''));
        $secure = ($https !== '' && $https !== 'off') || strtolower((string) ($server['REQUEST_SCHEME'] ?? '')) === 'https';
        $ip = $remote;
        if ($trusted) {
            $proto = strtolower(trim(explode(',', (string) ($server['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
            if ($proto !== '') {
                $secure = $proto === 'https';
            }
            $forwarded = (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '');
            if ($forwarded !== '') {
                $chain = array_reverse(array_map('trim', explode(',', $forwarded)));
                foreach ($chain as $candidate) {
                    if (filter_var($candidate, FILTER_VALIDATE_IP) === false) {
                        break;
                    }
                    $ip = $candidate;
                    if (!IpUtils::matches($candidate, $trustedProxies)) {
                        break;
                    }
                }
            }
        }

        return new self($method, $path, $_GET, $_POST, $_FILES, $server, $secure, $ip, $_COOKIE);
    }

    public function applyBasePath(string $basePath): void
    {
        $path = $this->uriPath;
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath));
        }
        if ($path === '/index.php' || str_starts_with($path, '/index.php/')) {
            $path = substr($path, strlen('/index.php'));
        }
        $path = '/' . trim($path, '/');
        $this->path = $path;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    /** Scalar POST value as string; arrays yield the default. */
    public function input(string $key, string $default = ''): string
    {
        $value = $this->post[$key] ?? $default;

        return is_scalar($value) ? (string) $value : $default;
    }

    public function trimmed(string $key, string $default = ''): string
    {
        return trim($this->input($key, $default));
    }

    public function checked(string $key): bool
    {
        return $this->input($key) !== '' && $this->input($key) !== '0';
    }

    public function postInt(string $key): ?int
    {
        $value = $this->input($key);

        return ctype_digit($value) && strlen($value) < 10 ? (int) $value : null;
    }

    /** @return array<mixed> */
    public function inputArray(string $key): array
    {
        $value = $this->post[$key] ?? [];

        return is_array($value) ? $value : [];
    }

    public function query(string $key, string $default = ''): string
    {
        $value = $this->query[$key] ?? $default;

        return is_scalar($value) ? (string) $value : $default;
    }

    public function queryInt(string $key): ?int
    {
        $value = $this->query($key);

        return ctype_digit($value) && strlen($value) < 10 ? (int) $value : null;
    }

    /** @return array{name:string,tmp_name:string,size:int,error:int}|null */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        if (!is_array($file) || !isset($file['tmp_name'], $file['error']) || is_array($file['tmp_name'])) {
            return null;
        }

        return [
            'name' => (string) ($file['name'] ?? ''),
            'tmp_name' => (string) $file['tmp_name'],
            'size' => (int) ($file['size'] ?? 0),
            'error' => (int) $file['error'],
        ];
    }

    public function cookie(string $name): string
    {
        $value = $this->cookies[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return (string) ($this->server[$key] ?? '');
    }

    public function isSecure(): bool
    {
        return $this->secure;
    }

    public function ip(): string
    {
        return $this->ip;
    }

    public function host(): string
    {
        return (string) ($this->server['HTTP_HOST'] ?? $this->server['SERVER_NAME'] ?? 'localhost');
    }
}
