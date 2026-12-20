<?php

declare(strict_types=1);

namespace OpenInventory;

/**
 * Translations loaded from lang/<code>.php. English is the fallback.
 */
final class I18n
{
    public const LANGUAGES = ['en' => 'English', 'de' => 'Deutsch'];

    /** @var array<string,string> */
    private array $messages;

    /** @var array<string,string> */
    private array $fallback;

    private string $language;

    public function __construct(private string $directory, string $language)
    {
        $this->language = isset(self::LANGUAGES[$language]) ? $language : 'en';
        $this->fallback = $this->load('en');
        $this->messages = $this->language === 'en' ? $this->fallback : $this->load($this->language);
    }

    public function language(): string
    {
        return $this->language;
    }

    /** @param array<string,string|int|float> $params */
    public function t(string $key, array $params = []): string
    {
        $text = $this->messages[$key] ?? $this->fallback[$key] ?? $key;
        if ($params === []) {
            return $text;
        }
        $replace = [];
        foreach ($params as $name => $value) {
            $replace[':' . $name] = (string) $value;
        }

        return strtr($text, $replace);
    }

    public function has(string $key): bool
    {
        return isset($this->messages[$key]) || isset($this->fallback[$key]);
    }

    /** @return array<string,string> */
    public function messages(string $language): array
    {
        return $this->load($language);
    }

    public static function negotiate(string $acceptLanguage, string $default = 'en'): string
    {
        $best = $default;
        $bestQ = -1.0;
        foreach (explode(',', $acceptLanguage) as $part) {
            $pieces = explode(';', trim($part));
            $code = strtolower(substr(trim($pieces[0]), 0, 2));
            $q = 1.0;
            foreach (array_slice($pieces, 1) as $param) {
                if (str_starts_with(trim($param), 'q=')) {
                    $q = (float) substr(trim($param), 2);
                }
            }
            if (isset(self::LANGUAGES[$code]) && $q > $bestQ) {
                $best = $code;
                $bestQ = $q;
            }
        }

        return $best;
    }

    /** @return array<string,string> */
    private function load(string $language): array
    {
        if (!isset(self::LANGUAGES[$language])) {
            return [];
        }
        $file = $this->directory . '/' . $language . '.php';
        $messages = is_file($file) ? require $file : [];

        return is_array($messages) ? $messages : [];
    }
}
