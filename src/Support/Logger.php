<?php

declare(strict_types=1);

namespace OpenInventory\Support;

use Throwable;

final class Logger
{
    private const MAX_SIZE = 5 * 1024 * 1024;

    private static ?string $file = null;

    public static function init(string $directory): void
    {
        self::$file = rtrim($directory, '/') . '/app.log';
    }

    /** @param array<string,mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    /** @param array<string,mixed> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    public static function exception(Throwable $e): void
    {
        self::write('ERROR', sprintf(
            '%s: %s in %s:%d%s%s',
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            PHP_EOL,
            $e->getTraceAsString()
        ));
    }

    /** @param array<string,mixed> $context */
    private static function write(string $level, string $message, array $context = []): void
    {
        $line = sprintf('[%s] %s %s', gmdate('Y-m-d H:i:s'), $level, $message);
        if ($context !== []) {
            $line .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }
        $line .= PHP_EOL;

        $file = self::$file;
        if ($file === null || (!is_writable(dirname($file)) && !is_writable($file))) {
            error_log(rtrim($line));

            return;
        }
        if (is_file($file) && (int) @filesize($file) > self::MAX_SIZE) {
            @rename($file, $file . '.1');
        }
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}
