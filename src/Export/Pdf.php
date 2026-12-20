<?php

declare(strict_types=1);

namespace OpenInventory\Export;

/**
 * Small PDF 1.4 writer with the standard Helvetica fonts, lines, rectangles
 * and JPEG/PNG images. Coordinates are given in points from the top left
 * corner of an A4 portrait page.
 */
final class Pdf
{
    public const WIDTH = 595.28;
    public const HEIGHT = 841.89;

    private const FONTS = [
        'regular' => ['F1', 'Helvetica'],
        'bold' => ['F2', 'Helvetica-Bold'],
        'italic' => ['F3', 'Helvetica-Oblique'],
    ];

    /** @var list<string> */
    private array $pages = [];

    private int $current = -1;

    private string $style = 'regular';

    private float $size = 10.0;

    /** @var array<string,array<string,mixed>> */
    private array $images = [];

    public function __construct(private string $title = '', private string $author = '')
    {
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->current = count($this->pages) - 1;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    public function setPage(int $index): void
    {
        if (!isset($this->pages[$index])) {
            throw new \OutOfRangeException('Unknown page.');
        }
        $this->current = $index;
    }

    public function setFont(string $style, float $size): void
    {
        $this->style = isset(self::FONTS[$style]) ? $style : 'regular';
        $this->size = $size;
    }

    public function fontSize(): float
    {
        return $this->size;
    }

    /** @param array{0:float,1:float,2:float} $color */
    public function text(float $x, float $y, string $text, string $align = 'left', array $color = [0, 0, 0]): void
    {
        $encoded = FontMetrics::toWinAnsi($text);
        if ($encoded === '') {
            return;
        }
        $width = FontMetrics::width($encoded, $this->style === 'bold', $this->size);
        if ($align === 'right') {
            $x -= $width;
        } elseif ($align === 'center') {
            $x -= $width / 2;
        }
        $this->out(sprintf(
            'q %s rg BT /%s %s Tf %s %s Td (%s) Tj ET Q',
            self::color($color),
            self::FONTS[$this->style][0],
            self::num($this->size),
            self::num($x),
            self::num(self::HEIGHT - $y),
            self::escape($encoded)
        ));
    }

    public function textWidth(string $text): float
    {
        return FontMetrics::width(FontMetrics::toWinAnsi($text), $this->style === 'bold', $this->size);
    }

    /** Shortens the text with an ellipsis so that it fits into the width. */
    public function fit(string $text, float $maxWidth): string
    {
        if ($this->textWidth($text) <= $maxWidth) {
            return $text;
        }
        $chars = mb_str_split($text);
        while ($chars !== [] && $this->textWidth(implode('', $chars) . '…') > $maxWidth) {
            array_pop($chars);
        }

        return rtrim(implode('', $chars)) . '…';
    }

    /**
     * Wraps the text into lines fitting the width; the last line is shortened if needed.
     *
     * @return list<string>
     */
    public function wrap(string $text, float $maxWidth, int $maxLines = 3): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return [''];
        }
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if ($this->textWidth($candidate) <= $maxWidth) {
                $line = $candidate;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            $line = $word;
            while ($this->textWidth($line) > $maxWidth && mb_strlen($line) > 1) {
                $chars = mb_str_split($line);
                $part = '';
                foreach ($chars as $i => $char) {
                    if ($part !== '' && $this->textWidth($part . $char) > $maxWidth) {
                        $lines[] = $part;
                        $line = implode('', array_slice($chars, $i));
                        continue 2;
                    }
                    $part .= $char;
                }
                break;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        if (count($lines) > $maxLines) {
            $rest = implode(' ', array_slice($lines, $maxLines - 1));
            $lines = array_slice($lines, 0, $maxLines - 1);
            $lines[] = $this->fit($rest, $maxWidth);
        }

        return $lines;
    }

    /** @param array{0:float,1:float,2:float} $color */
    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, array $color = [0, 0, 0]): void
    {
        $this->out(sprintf(
            'q %s RG %s w %s %s m %s %s l S Q',
            self::color($color),
            self::num($width),
            self::num($x1),
            self::num(self::HEIGHT - $y1),
            self::num($x2),
            self::num(self::HEIGHT - $y2)
        ));
    }

    /**
     * @param array{0:float,1:float,2:float}|null $fill
     * @param array{0:float,1:float,2:float}|null $stroke
     */
    public function rect(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $stroke = null, float $lineWidth = 0.5): void
    {
        if ($fill === null && $stroke === null) {
            return;
        }
        $ops = 'q ';
        if ($fill !== null) {
            $ops .= self::color($fill) . ' rg ';
        }
        if ($stroke !== null) {
            $ops .= self::color($stroke) . ' RG ' . self::num($lineWidth) . ' w ';
        }
        $ops .= sprintf('%s %s %s %s re ', self::num($x), self::num(self::HEIGHT - $y - $h), self::num($w), self::num($h));
        $ops .= ($fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S')) . ' Q';
        $this->out($ops);
    }

    /**
     * Size of a supported image in pixels, or null if it cannot be embedded.
     *
     * @return array{0:int,1:int}|null
     */
    public function imageSize(string $file): ?array
    {
        $image = $this->loadImage($file);

        return $image === null ? null : [(int) $image['width'], (int) $image['height']];
    }

    public function image(string $file, float $x, float $y, float $w, float $h): bool
    {
        $image = $this->loadImage($file);
        if ($image === null) {
            return false;
        }
        $this->out(sprintf(
            'q %s 0 0 %s %s %s cm /%s Do Q',
            self::num($w),
            self::num($h),
            self::num($x),
            self::num(self::HEIGHT - $y - $h),
            $image['name']
        ));

        return true;
    }

    public function output(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }

        $objects = [];
        $nextId = 1;
        $catalogId = $nextId++;
        $pagesId = $nextId++;
        $infoId = $nextId++;
        $resourcesId = $nextId++;

        $fontIds = [];
        foreach (self::FONTS as [$name, $base]) {
            $fontIds[$name] = $nextId;
            $objects[$nextId++] = '<< /Type /Font /Subtype /Type1 /BaseFont /' . $base . ' /Encoding /WinAnsiEncoding >>';
        }

        $imageRefs = '';
        foreach ($this->images as $image) {
            $smaskRef = '';
            if (isset($image['smask'])) {
                $smaskId = $nextId++;
                $objects[$smaskId] = $this->stream(
                    '/Type /XObject /Subtype /Image /Width ' . $image['width'] . ' /Height ' . $image['height']
                    . ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode'
                    . ' /DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns ' . $image['width'] . ' >>',
                    (string) $image['smask'],
                    false
                );
                $smaskRef = ' /SMask ' . $smaskId . ' 0 R';
            }
            $imageId = $nextId++;
            $dict = '/Type /XObject /Subtype /Image /Width ' . $image['width'] . ' /Height ' . $image['height']
                . ' /ColorSpace ' . $image['colorspace'] . ' /BitsPerComponent 8 /Filter /' . $image['filter']
                . ($image['parms'] !== '' ? ' /DecodeParms << ' . $image['parms'] . ' >>' : '')
                . $smaskRef;
            $objects[$imageId] = $this->stream($dict, (string) $image['data'], false);
            $imageRefs .= ' /' . $image['name'] . ' ' . $imageId . ' 0 R';
        }

        $fontRefs = '';
        foreach ($fontIds as $name => $id) {
            $fontRefs .= ' /' . $name . ' ' . $id . ' 0 R';
        }
        $objects[$resourcesId] = '<< /ProcSet [/PDF /Text /ImageB /ImageC /ImageI] /Font <<' . $fontRefs . ' >>'
            . ($imageRefs !== '' ? ' /XObject <<' . $imageRefs . ' >>' : '') . ' >>';

        $kids = [];
        foreach ($this->pages as $content) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $kids[] = $pageId . ' 0 R';
            $objects[$pageId] = '<< /Type /Page /Parent ' . $pagesId . ' 0 R /MediaBox [0 0 ' . self::num(self::WIDTH) . ' ' . self::num(self::HEIGHT) . ']'
                . ' /Resources ' . $resourcesId . ' 0 R /Contents ' . $contentId . ' 0 R >>';
            $objects[$contentId] = $this->stream('', $content, true);
        }
        $objects[$pagesId] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objects[$catalogId] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';
        $objects[$infoId] = '<< /Producer ' . self::textString('Open Inventory')
            . ($this->title !== '' ? ' /Title ' . self::textString($this->title) : '')
            . ($this->author !== '' ? ' /Author ' . self::textString($this->author) : '')
            . ' /CreationDate (D:' . gmdate('YmdHis') . "+00'00') >>";

        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 " . $size . "\n0000000000 65535 f \n";
        for ($id = 1; $id < $size; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $pdf .= "trailer\n<< /Size " . $size . ' /Root ' . $catalogId . ' 0 R /Info ' . $infoId . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";

        return $pdf;
    }

    private function out(string $operation): void
    {
        if ($this->current < 0) {
            $this->addPage();
        }
        $this->pages[$this->current] .= $operation . "\n";
    }

    private function stream(string $dictionary, string $data, bool $compress): string
    {
        $filter = '';
        if ($compress && function_exists('gzcompress')) {
            $compressed = gzcompress($data, 6);
            if ($compressed !== false) {
                $data = $compressed;
                $filter = ' /Filter /FlateDecode';
            }
        }

        return '<< ' . ltrim($dictionary . $filter . ' /Length ' . strlen($data)) . " >>\nstream\n" . $data . "\nendstream";
    }

    /** @return array<string,mixed>|null */
    private function loadImage(string $file): ?array
    {
        $key = 'file:' . $file;
        if (isset($this->images[$key])) {
            return $this->images[$key];
        }
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }
        $data = (string) file_get_contents($file);
        $image = str_starts_with($data, "\x89PNG\r\n\x1a\n") ? self::parsePng($data) : self::parseJpeg($data);
        if ($image === null) {
            return null;
        }
        $image['name'] = 'Im' . (count($this->images) + 1);
        $this->images[$key] = $image;

        return $image;
    }

    /** @return array<string,mixed>|null */
    private static function parseJpeg(string $data): ?array
    {
        $info = @getimagesizefromstring($data);
        if ($info === false || $info[2] !== IMAGETYPE_JPEG) {
            return null;
        }
        $channels = (int) ($info['channels'] ?? 3);
        $colorspace = match ($channels) {
            1 => '/DeviceGray',
            4 => '/DeviceCMYK /Decode [1 0 1 0 1 0 1 0]',
            default => '/DeviceRGB',
        };

        return ['width' => $info[0], 'height' => $info[1], 'colorspace' => $colorspace, 'filter' => 'DCTDecode', 'parms' => '', 'data' => $data];
    }

    /** @return array<string,mixed>|null Supports 8-bit, non-interlaced PNG images */
    private static function parsePng(string $data): ?array
    {
        $pos = 8;
        $length = strlen($data);
        $header = null;
        $palette = '';
        $idat = '';
        while ($pos + 8 <= $length) {
            $chunkLength = unpack('N', substr($data, $pos, 4))[1];
            $type = substr($data, $pos + 4, 4);
            $chunk = substr($data, $pos + 8, $chunkLength);
            $pos += 12 + $chunkLength;
            if ($type === 'IHDR') {
                $header = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $chunk);
            } elseif ($type === 'PLTE') {
                $palette = $chunk;
            } elseif ($type === 'IDAT') {
                $idat .= $chunk;
            } elseif ($type === 'IEND') {
                break;
            }
        }
        if (!is_array($header) || $idat === '' || $header['depth'] !== 8 || $header['interlace'] !== 0 || $header['compression'] !== 0) {
            return null;
        }
        $width = (int) $header['width'];
        $height = (int) $header['height'];
        $colorType = (int) $header['color'];

        $image = ['width' => $width, 'height' => $height, 'filter' => 'FlateDecode'];
        if ($colorType === 0 || $colorType === 2 || $colorType === 3) {
            $colors = $colorType === 2 ? 3 : 1;
            if ($colorType === 3) {
                if ($palette === '') {
                    return null;
                }
                $image['colorspace'] = '[/Indexed /DeviceRGB ' . (intdiv(strlen($palette), 3) - 1) . ' <' . bin2hex($palette) . '>]';
            } else {
                $image['colorspace'] = $colorType === 2 ? '/DeviceRGB' : '/DeviceGray';
            }
            $image['parms'] = '/Predictor 15 /Colors ' . $colors . ' /BitsPerComponent 8 /Columns ' . $width;
            $image['data'] = $idat;

            return $image;
        }
        if (($colorType !== 4 && $colorType !== 6) || !function_exists('gzuncompress')) {
            return null;
        }

        // Separate the alpha channel into a soft mask. PNG filters work per
        // byte on the same channel, so the filtered rows can be split as is.
        $raw = @gzuncompress($idat);
        if ($raw === false) {
            return null;
        }
        $channels = $colorType === 6 ? 4 : 2;
        $colorBytes = $channels - 1;
        $rowLength = 1 + $width * $channels;
        if (strlen($raw) < $rowLength * $height) {
            return null;
        }
        $color = '';
        $alpha = '';
        for ($row = 0; $row < $height; $row++) {
            $offset = $row * $rowLength;
            $filter = $raw[$offset];
            $line = substr($raw, $offset + 1, $rowLength - 1);
            $colorLine = '';
            $alphaLine = '';
            for ($px = 0; $px < $width; $px++) {
                $start = $px * $channels;
                $colorLine .= substr($line, $start, $colorBytes);
                $alphaLine .= $line[$start + $colorBytes];
            }
            $color .= $filter . $colorLine;
            $alpha .= $filter . $alphaLine;
        }
        $image['colorspace'] = $colorType === 6 ? '/DeviceRGB' : '/DeviceGray';
        $image['parms'] = '/Predictor 15 /Colors ' . $colorBytes . ' /BitsPerComponent 8 /Columns ' . $width;
        $image['data'] = (string) gzcompress($color);
        $image['smask'] = (string) gzcompress($alpha);

        return $image;
    }

    /** @param array{0:float,1:float,2:float} $color */
    private static function color(array $color): string
    {
        return self::num($color[0]) . ' ' . self::num($color[1]) . ' ' . self::num($color[2]);
    }

    private static function num(float $value): string
    {
        $formatted = rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');

        return $formatted === '' || $formatted === '-0' ? '0' : $formatted;
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '\\r', "\n" => '\\n']);
    }

    private static function textString(string $text): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $text) === 1) {
            return '(' . self::escape($text) . ')';
        }

        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'))) . '>';
    }
}
