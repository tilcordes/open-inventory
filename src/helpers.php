<?php

declare(strict_types=1);

/*
 * Helper functions used by the view templates.
 */

use OpenInventory\App;
use OpenInventory\Support\Num;

function app(): App
{
    return App::get();
}

function e(mixed $value): string
{
    if ($value === null || is_array($value) || is_object($value)) {
        return '';
    }

    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** @param array<string,string|int|float> $params */
function t(string $key, array $params = []): string
{
    return App::get()->i18n->t($key, $params);
}

/** @param array<string,string|int> $query */
function url(string $path = '/', array $query = []): string
{
    return App::get()->url($path, $query);
}

function asset(string $path): string
{
    return App::get()->asset($path);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(App::get()->session->csrfToken()) . '">';
}

function can(string ...$permissions): bool
{
    return App::get()->auth->canAny(...$permissions);
}

function lang(): string
{
    return App::get()->i18n->language();
}

function fmt_qty(mixed $value): string
{
    $number = Num::toFloat($value);

    return $number === null ? '' : Num::format($number, lang(), 0, 3);
}

/** Unit prices may have up to four decimals. */
function fmt_price(mixed $value): string
{
    $number = Num::toFloat($value);

    return $number === null ? '' : Num::money($number, lang(), App::get()->settings->currencySymbol(), 2, 4);
}

function fmt_money(mixed $value): string
{
    $number = Num::toFloat($value);

    return Num::money($number ?? 0.0, lang(), App::get()->settings->currencySymbol());
}

/** Value for a decimal input field, without grouping separators. */
function fmt_input(mixed $value, int $maxDecimals = 3): string
{
    $number = Num::toFloat($value);

    return $number === null ? '' : Num::format($number, lang(), 0, $maxDecimals, false);
}

function fmt_percent(float $value): string
{
    return Num::format($value, lang(), 0, 1) . "\u{00A0}%";
}

function fmt_date(mixed $date): string
{
    if (!is_string($date) || $date === '') {
        return '';
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
    if ($parsed === false) {
        return $date;
    }

    return $parsed->format(lang() === 'de' ? 'd.m.Y' : 'Y-m-d');
}

function fmt_datetime(mixed $utc): string
{
    if (!is_string($utc) || $utc === '') {
        return '';
    }
    $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $utc, new DateTimeZone('UTC'));
    if ($parsed === false) {
        return $utc;
    }
    $local = $parsed->setTimezone(App::get()->timezone());

    return $local->format(lang() === 'de' ? 'd.m.Y H:i' : 'Y-m-d H:i');
}

function percent(int $part, int $total): float
{
    return $total > 0 ? round($part / $total * 100, 1) : 0.0;
}

function selected(bool $condition): string
{
    return $condition ? ' selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? ' checked' : '';
}

/** @param array<string,string> $errors */
function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<p class="field-error">' . e($errors[$key]) . '</p>' : '';
}

/** @param array<string,string> $errors */
function invalid(array $errors, string $key): string
{
    return isset($errors[$key]) ? ' aria-invalid="true"' : '';
}

/** @param array<string,mixed> $old */
function old(array $old, string $key, string $default = ''): string
{
    $value = $old[$key] ?? $default;

    return is_scalar($value) ? (string) $value : $default;
}
