<?php

declare(strict_types=1);

namespace OpenInventory\Service;

use OpenInventory\Settings;

/**
 * Custom logo for branding. Only PNG and JPEG are accepted (no SVG, which
 * could contain scripts). If the GD extension is available, the image is
 * re-encoded, which also strips metadata and any appended data.
 */
final class Logo
{
    public const MAX_BYTES = 2 * 1024 * 1024;
    private const MAX_DIMENSION = 5000;
    private const TARGET_WIDTH = 800;
    private const TARGET_HEIGHT = 300;

    public function __construct(private Settings $settings, private string $directory)
    {
    }

    public function path(): ?string
    {
        $file = $this->settings->get(Settings::LOGO_FILE);
        if (preg_match('/^logo-[a-f0-9]{16}\.(png|jpg)$/', $file) !== 1) {
            return null;
        }
        $path = $this->directory . '/' . $file;

        return is_file($path) ? $path : null;
    }

    public function mime(): string
    {
        return $this->settings->get(Settings::LOGO_MIME) === 'image/jpeg' ? 'image/jpeg' : 'image/png';
    }

    public function version(): string
    {
        return $this->settings->get(Settings::LOGO_VERSION, '1');
    }

    /** @return string|null Translation key of the error, or null on success */
    public function store(string $sourceFile): ?string
    {
        $size = @filesize($sourceFile);
        if ($size === false || $size === 0) {
            return 'logo.error_upload';
        }
        if ($size > self::MAX_BYTES) {
            return 'logo.error_size';
        }
        $info = @getimagesize($sourceFile);
        if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            return 'logo.error_type';
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            return 'logo.error_dimensions';
        }

        $data = (string) file_get_contents($sourceFile);
        $extension = $info[2] === IMAGETYPE_PNG ? 'png' : 'jpg';
        $mime = $info[2] === IMAGETYPE_PNG ? 'image/png' : 'image/jpeg';

        if (function_exists('imagecreatefromstring') && function_exists('imagepng')) {
            if (!self::fitsIntoMemory($width, $height)) {
                return 'logo.error_dimensions';
            }
            $encoded = self::reencode($data, $width, $height);
            if ($encoded === null) {
                return 'logo.error_type';
            }
            $data = $encoded;
            $extension = 'png';
            $mime = 'image/png';
        }

        if (!is_dir($this->directory) && !@mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
            return 'logo.error_storage';
        }
        $file = 'logo-' . bin2hex(random_bytes(8)) . '.' . $extension;
        if (@file_put_contents($this->directory . '/' . $file, $data, LOCK_EX) === false) {
            return 'logo.error_storage';
        }

        $previous = $this->path();
        $this->settings->set(Settings::LOGO_FILE, $file);
        $this->settings->set(Settings::LOGO_MIME, $mime);
        $this->settings->set(Settings::LOGO_VERSION, (string) time());
        if ($previous !== null) {
            @unlink($previous);
        }

        return null;
    }

    public function delete(): void
    {
        $previous = $this->path();
        $this->settings->set(Settings::LOGO_FILE, null);
        $this->settings->set(Settings::LOGO_MIME, null);
        if ($previous !== null) {
            @unlink($previous);
        }
    }

    /** Rough estimate of the memory GD needs to decode and resize the image. */
    private static function fitsIntoMemory(int $width, int $height): bool
    {
        $limit = self::bytes((string) ini_get('memory_limit'));
        if ($limit <= 0) {
            return true;
        }
        $needed = $width * $height * 5 + self::TARGET_WIDTH * self::TARGET_HEIGHT * 5 + 4 * 1024 * 1024;

        return memory_get_usage() + $needed < $limit;
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private static function reencode(string $data, int $width, int $height): ?string
    {
        $source = @imagecreatefromstring($data);
        if ($source === false) {
            return null;
        }
        $scale = min(1.0, self::TARGET_WIDTH / $width, self::TARGET_HEIGHT / $height);
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($newWidth, $newHeight);
        if ($target === false) {
            return null;
        }
        imagealphablending($target, false);
        imagesavealpha($target, true);
        $transparent = imagecolorallocatealpha($target, 255, 255, 255, 127);
        if ($transparent !== false) {
            imagefilledrectangle($target, 0, 0, $newWidth, $newHeight, $transparent);
        }
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $ok = imagepng($target, null, 9);
        $png = (string) ob_get_clean();

        return $ok && $png !== '' ? $png : null;
    }
}
