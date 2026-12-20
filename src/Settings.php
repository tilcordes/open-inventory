<?php

declare(strict_types=1);

namespace OpenInventory;

/**
 * Key/value settings that administrators change at runtime.
 */
final class Settings
{
    public const COMPANY_NAME = 'company_name';
    public const LANGUAGE = 'language';
    public const CURRENCY_SYMBOL = 'currency_symbol';
    public const CURRENCY_CODE = 'currency_code';
    public const LOGO_FILE = 'logo_file';
    public const LOGO_MIME = 'logo_mime';
    public const LOGO_VERSION = 'logo_version';
    public const LOGO_ON_EXPORTS = 'logo_on_exports';
    public const APP_URL = 'app_url';

    /** @var array<string,string> */
    private array $values = [];

    public function __construct(private Database $db)
    {
        foreach ($db->fetchAll('SELECT name, value FROM settings') as $row) {
            $this->values[(string) $row['name']] = (string) $row['value'];
        }
    }

    public function get(string $name, string $default = ''): string
    {
        return $this->values[$name] ?? $default;
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]) && $this->values[$name] !== '';
    }

    public function set(string $name, ?string $value): void
    {
        $this->db->transaction(function (Database $db) use ($name, $value): void {
            $db->execute('DELETE FROM settings WHERE name = ?', [$name]);
            if ($value !== null) {
                $db->insert('settings', ['name' => $name, 'value' => $value]);
            }
        });
        if ($value === null) {
            unset($this->values[$name]);
        } else {
            $this->values[$name] = $value;
        }
    }

    public function companyName(): string
    {
        return $this->get(self::COMPANY_NAME);
    }

    public function currencySymbol(): string
    {
        return $this->get(self::CURRENCY_SYMBOL, '€');
    }

    public function currencyCode(): string
    {
        return $this->get(self::CURRENCY_CODE, 'EUR');
    }

    public function hasLogo(): bool
    {
        return $this->has(self::LOGO_FILE);
    }

    /** Whether the logo is printed on PDF exports (enabled unless switched off). */
    public function logoOnExports(): bool
    {
        return $this->get(self::LOGO_ON_EXPORTS, '1') !== '0';
    }
}
