<?php

declare(strict_types=1);

namespace OpenInventory\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * All timestamps are stored in UTC using the "Y-m-d H:i:s" format, which
 * compares correctly as a string in SQLite and MySQL.
 */
final class Clock
{
    private static ?int $frozen = null;

    public static function timestamp(): int
    {
        return self::$frozen ?? time();
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s', self::timestamp());
    }

    public static function inMinutes(int $minutes): string
    {
        return gmdate('Y-m-d H:i:s', self::timestamp() + $minutes * 60);
    }

    public static function agoSeconds(int $seconds): string
    {
        return gmdate('Y-m-d H:i:s', self::timestamp() - $seconds);
    }

    public static function today(DateTimeZone $timezone): string
    {
        return (new DateTimeImmutable('@' . self::timestamp()))->setTimezone($timezone)->format('Y-m-d');
    }

    public static function isValidDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    /** Used by tests to simulate the passing of time. */
    public static function freeze(?int $timestamp): void
    {
        self::$frozen = $timestamp;
    }
}
