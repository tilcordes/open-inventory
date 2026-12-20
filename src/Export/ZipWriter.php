<?php

declare(strict_types=1);

namespace OpenInventory\Export;

/**
 * Creates ZIP archives in memory without requiring the zip extension.
 * Used for the OpenDocument and Office Open XML formats.
 */
final class ZipWriter
{
    private string $data = '';

    /** @var list<string> */
    private array $centralDirectory = [];

    private int $dosTime;

    private int $dosDate;

    public function __construct(?int $timestamp = null)
    {
        $time = getdate($timestamp ?? time());
        $this->dosTime = ($time['hours'] << 11) | ($time['minutes'] << 5) | intdiv($time['seconds'], 2);
        $this->dosDate = ((max(1980, $time['year']) - 1980) << 9) | ($time['mon'] << 5) | $time['mday'];
    }

    public function addFile(string $name, string $content, bool $compress = true): void
    {
        $crc = crc32($content);
        $size = strlen($content);
        $method = 0;
        $stored = $content;
        if ($compress && function_exists('gzdeflate')) {
            $deflated = gzdeflate($content, 6);
            if ($deflated !== false && strlen($deflated) < $size) {
                $stored = $deflated;
                $method = 8;
            }
        }
        $compressedSize = strlen($stored);
        $offset = strlen($this->data);
        $flags = 0x0800; // file names are UTF-8

        $this->data .= pack('VvvvvvVVVvv', 0x04034b50, 20, $flags, $method, $this->dosTime, $this->dosDate, $crc, $compressedSize, $size, strlen($name), 0)
            . $name
            . $stored;

        $this->centralDirectory[] = pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, $flags, $method, $this->dosTime, $this->dosDate, $crc, $compressedSize, $size, strlen($name), 0, 0, 0, 0, 0, $offset)
            . $name;
    }

    public function finish(): string
    {
        $directory = implode('', $this->centralDirectory);
        $count = count($this->centralDirectory);

        return $this->data
            . $directory
            . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($directory), strlen($this->data), 0);
    }
}
