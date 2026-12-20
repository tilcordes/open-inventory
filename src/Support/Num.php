<?php

declare(strict_types=1);

namespace OpenInventory\Support;

/**
 * Parsing and formatting of decimal numbers for quantities and prices.
 */
final class Num
{
    public const MAX_VALUE = 1000000000000.0;

    /**
     * Parses user input such as "1,55", "1.234,56", "1,234.56", "12 €".
     * Returns null for empty input and false for invalid input.
     *
     * The language decides how a single separator followed by exactly three
     * digits is read: "1.250" is 1250 in German and 1.25 in English.
     */
    public static function parse(string $input, string $language = 'en'): float|false|null
    {
        $value = trim(str_replace(["\u{00A0}", "\u{202F}", ' ', "'"], '', $input));
        $value = preg_replace('/(€|eur|chf|usd|\$|£)/iu', '', $value) ?? '';
        if ($value === '') {
            return null;
        }
        if (preg_match('/^-?[0-9.,]+$/', $value) !== 1 || preg_match('/[0-9]/', $value) !== 1) {
            return false;
        }

        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        $dots = substr_count($value, '.');
        $commas = substr_count($value, ',');

        if ($dots > 0 && $commas > 0) {
            $decimal = strrpos($value, '.') > strrpos($value, ',') ? '.' : ',';
            $thousands = $decimal === '.' ? ',' : '.';
            if (substr_count($value, $decimal) > 1) {
                return false;
            }
            $value = str_replace($thousands, '', $value);
            $value = str_replace($decimal, '.', $value);
        } elseif ($dots + $commas > 0) {
            $separator = $dots > 0 ? '.' : ',';
            $count = max($dots, $commas);
            if ($count > 1) {
                if (preg_match('/^\d{1,3}(' . preg_quote($separator, '/') . '\d{3})+$/', $value) !== 1) {
                    return false;
                }
                $value = str_replace($separator, '', $value);
            } else {
                $thousandsSeparator = $language === 'de' ? '.' : ',';
                $isThousands = $separator === $thousandsSeparator
                    && preg_match('/^[1-9]\d{0,2}' . preg_quote($separator, '/') . '\d{3}$/', $value) === 1;
                $value = $isThousands ? str_replace($separator, '', $value) : str_replace($separator, '.', $value);
            }
        }

        if (!is_numeric($value)) {
            return false;
        }
        $number = (float) $value;
        if ($number > self::MAX_VALUE) {
            return false;
        }

        return $negative ? -$number : $number;
    }

    /**
     * Formats a number with at least $minDecimals and at most $maxDecimals decimals.
     */
    public static function format(float $value, string $language, int $minDecimals = 0, int $maxDecimals = 3, bool $grouping = true): string
    {
        [$decimal, $thousands] = $language === 'de' ? [',', '.'] : ['.', ','];
        $formatted = number_format($value, $maxDecimals, $decimal, $grouping ? $thousands : '');
        if ($maxDecimals > $minDecimals) {
            $pos = strrpos($formatted, $decimal);
            if ($pos !== false) {
                $intPart = substr($formatted, 0, $pos);
                $fraction = rtrim(substr($formatted, $pos + 1), '0');
                if (strlen($fraction) < $minDecimals) {
                    $fraction = str_pad($fraction, $minDecimals, '0');
                }
                $formatted = $fraction === '' ? $intPart : $intPart . $decimal . $fraction;
            }
        }
        if (preg_match('/^-0([.,]0+)?$/', $formatted) === 1) {
            $formatted = ltrim($formatted, '-');
        }

        return $formatted;
    }

    public static function money(float $value, string $language, string $symbol, int $minDecimals = 2, int $maxDecimals = 2): string
    {
        $number = self::format($value, $language, $minDecimals, $maxDecimals);
        if ($symbol === '') {
            return $number;
        }
        if ($language === 'de') {
            return $number . "\u{00A0}" . $symbol;
        }

        return mb_strlen($symbol) === 1 ? $symbol . $number : $symbol . "\u{00A0}" . $number;
    }

    /** Line total of an inventory position, rounded to cents. */
    public static function lineTotal(?float $quantity, ?float $price): ?float
    {
        if ($quantity === null || $price === null) {
            return null;
        }

        return round($quantity * $price, 2);
    }

    public static function toFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
