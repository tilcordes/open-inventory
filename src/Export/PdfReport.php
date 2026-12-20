<?php

declare(strict_types=1);

namespace OpenInventory\Export;

use OpenInventory\Support\Num;

/**
 * Inventory document in the classic paper form: one or more numbered sheets
 * per list with a sum per sheet, followed by a summary page.
 */
final class PdfReport
{
    private const MARGIN = 36.0;
    private const CONTENT_WIDTH = Pdf::WIDTH - 2 * self::MARGIN;
    private const TABLE_TOP = 128.0;
    private const BODY_TOP = 158.0;
    private const BODY_BOTTOM = Pdf::HEIGHT - 72.0;
    private const LINE_HEIGHT = 10.5;
    private const FONT_SIZE = 8.5;

    private const GRAY = [0.45, 0.45, 0.45];
    private const LIGHT = [0.82, 0.82, 0.82];
    private const HEAD_FILL = [0.92, 0.92, 0.92];

    /** key, width, alignment */
    private const COLUMNS = [
        ['name', 165.0, 'left'],
        ['article_no', 70.0, 'left'],
        ['quantity', 48.0, 'right'],
        ['unit', 42.0, 'left'],
        ['price', 58.0, 'right'],
        ['total', 62.0, 'right'],
        ['note', 78.28, 'left'],
    ];

    private Pdf $pdf;

    /** @param array<string,string> $labels */
    public function __construct(
        private array $labels,
        private string $language,
        private string $currencySymbol,
        private ?string $logoFile,
        private string $generatedAt,
    ) {
    }

    public function render(ExportData $data): string
    {
        $this->pdf = new Pdf($data->title, $data->company);
        $sheet = 0;

        foreach ($data->lists as $list) {
            $sheet++;
            $this->startSheet($data, $list, $sheet);
            $y = self::BODY_TOP;
            $pageSum = 0.0;

            if ($list['items'] === []) {
                $this->pdf->setFont('italic', self::FONT_SIZE);
                $this->pdf->text(self::MARGIN + 3, $y + 11, $this->labels['no_items'], 'left', self::GRAY);
                $y += 16;
            }

            foreach ($list['items'] as $index => $item) {
                $this->pdf->setFont('regular', self::FONT_SIZE);
                $nameLines = $this->pdf->wrap($item['name'], self::COLUMNS[0][1] - 6, 3);
                $noteLines = $this->pdf->wrap($item['note'], self::COLUMNS[6][1] - 6, 3);
                $height = max(count($nameLines), count($noteLines)) * self::LINE_HEIGHT + 4;

                if ($y + $height > self::BODY_BOTTOM) {
                    $this->sheetSum($sheet, $pageSum, $data->withQuantities);
                    $sheet++;
                    $this->startSheet($data, $list, $sheet);
                    $y = self::BODY_TOP;
                    $pageSum = 0.0;
                }

                $this->row($y, $height, $item, $nameLines, $noteLines, $data->withQuantities, $index % 2 === 1);
                $pageSum += $item['total'] ?? 0.0;
                $y += $height;
            }

            if ($data->withQuantities) {
                if ($y + 18 > self::BODY_BOTTOM) {
                    $this->sheetSum($sheet, $pageSum, true);
                    $sheet++;
                    $this->startSheet($data, $list, $sheet);
                    $y = self::BODY_TOP;
                    $pageSum = 0.0;
                }
                $this->pdf->line(self::MARGIN, $y + 2, self::MARGIN + self::CONTENT_WIDTH, $y + 2, 0.8);
                $this->pdf->setFont('bold', 9);
                $totalRight = $this->columnX(6);
                $this->pdf->text($this->columnX(4) - 4, $y + 14, $this->pdf->fit(strtr($this->labels['list_sum'], [':list' => $list['name']]), 300), 'right');
                $this->pdf->text($totalRight - 3, $y + 14, $this->money($list['total']), 'right');
            }
            $this->sheetSum($sheet, $pageSum, $data->withQuantities);
        }

        $this->summary($data);
        $this->footers($data);

        return $this->pdf->output();
    }

    /** @param array{name:string,location:string} $list */
    private function startSheet(ExportData $data, array $list, int $sheet): void
    {
        $pdf = $this->pdf;
        $pdf->addPage();
        $this->pageHeader($data);

        $pdf->setFont('bold', 9);
        $rows = [];
        if ($data->withQuantities) {
            $rows[] = [$this->labels['date'], $this->labels['date_value']];
        } else {
            $rows[] = [$this->labels['template'], $data->title];
        }
        $rows[] = [$this->labels['location'], $list['location']];
        $rows[] = [$this->labels['list'], $list['name']];
        $y = 84.0;
        foreach ($rows as $i => [$label, $value]) {
            $pdf->setFont('bold', 9);
            $pdf->text(self::MARGIN, $y, $label . ':');
            $pdf->setFont('regular', 9);
            $pdf->text(self::MARGIN + 125, $y, $pdf->fit($value, 300));
            if ($i === 0) {
                $pdf->setFont('bold', 9);
                $pdf->text(self::MARGIN + self::CONTENT_WIDTH, $y, $this->labels['sheet'] . ': ' . $sheet, 'right');
            }
            $y += 13;
        }

        // Table header
        $top = self::TABLE_TOP;
        $pdf->rect(self::MARGIN, $top, self::CONTENT_WIDTH, 26, self::HEAD_FILL);
        $pdf->setFont('bold', 7.5);
        $valueLeft = $this->columnX(4);
        $valueRight = $this->columnX(6);
        $pdf->text(($valueLeft + $valueRight) / 2, $top + 9, $this->labels['value_header'], 'center');
        $pdf->line($valueLeft + 4, $top + 12, $valueRight - 4, $top + 12, 0.4, self::GRAY);
        $pdf->setFont('bold', 8);
        foreach (self::COLUMNS as $index => [$key, $width, $align]) {
            $x = $this->columnX($index);
            $label = $this->labels['col_' . $key];
            $pdf->text($align === 'right' ? $x + $width - 3 : $x + 3, $top + 21, $pdf->fit($label, $width - 6), $align);
        }
        $pdf->line(self::MARGIN, $top + 26, self::MARGIN + self::CONTENT_WIDTH, $top + 26, 0.8);
    }

    private function pageHeader(ExportData $data): void
    {
        $pdf = $this->pdf;
        $titleWidth = self::CONTENT_WIDTH;
        if ($this->logoFile !== null) {
            $size = $pdf->imageSize($this->logoFile);
            if ($size !== null) {
                [$w, $h] = $size;
                $scale = min(140 / $w, 42 / $h);
                $drawW = $w * $scale;
                $drawH = $h * $scale;
                $pdf->image($this->logoFile, self::MARGIN + self::CONTENT_WIDTH - $drawW, 24, $drawW, $drawH);
                $titleWidth -= $drawW + 12;
            }
        }
        $title = $data->company !== '' ? $this->labels['title'] . ': ' . $data->company : $this->labels['title'];
        $pdf->setFont('bold', 14);
        $pdf->text(self::MARGIN, 46, $pdf->fit($title, $titleWidth));
        if ($data->isPreliminary()) {
            $pdf->setFont('italic', 8.5);
            $pdf->text(self::MARGIN, 60, $this->labels['preliminary'], 'left', [0.7, 0.25, 0.1]);
        }
    }

    /**
     * @param array{name:string,article_no:string,quantity:?float,unit:string,price:?float,total:?float,note:string} $item
     * @param list<string> $nameLines
     * @param list<string> $noteLines
     */
    private function row(float $y, float $height, array $item, array $nameLines, array $noteLines, bool $withQuantities, bool $shaded): void
    {
        $pdf = $this->pdf;
        if ($shaded) {
            $pdf->rect(self::MARGIN, $y, self::CONTENT_WIDTH, $height, [0.975, 0.975, 0.975]);
        }
        $pdf->setFont('regular', self::FONT_SIZE);
        $baseline = $y + 2 + self::FONT_SIZE;

        $values = [
            'article_no' => $item['article_no'],
            'quantity' => $withQuantities && $item['quantity'] !== null ? Num::format($item['quantity'], $this->language, 0, 3) : '',
            'unit' => $item['unit'],
            'price' => $item['price'] !== null ? Num::money($item['price'], $this->language, $this->currencySymbol, 2, 4) : '',
            'total' => $withQuantities && $item['total'] !== null ? $this->money($item['total']) : '',
        ];
        foreach (self::COLUMNS as $index => [$key, $width, $align]) {
            $x = $this->columnX($index);
            if ($key === 'name' || $key === 'note') {
                foreach ($key === 'name' ? $nameLines : $noteLines as $lineIndex => $line) {
                    $pdf->text($x + 3, $baseline + $lineIndex * self::LINE_HEIGHT, $line);
                }
                continue;
            }
            $text = $pdf->fit($values[$key], $width - 6);
            $pdf->text($align === 'right' ? $x + $width - 3 : $x + 3, $baseline, $text, $align);
        }
        $pdf->line(self::MARGIN, $y + $height, self::MARGIN + self::CONTENT_WIDTH, $y + $height, 0.3, self::LIGHT);
    }

    private function sheetSum(int $sheet, float $sum, bool $withQuantities): void
    {
        if (!$withQuantities) {
            return;
        }
        $pdf = $this->pdf;
        $y = Pdf::HEIGHT - 52;
        $pdf->line(self::MARGIN, $y - 12, self::MARGIN + self::CONTENT_WIDTH, $y - 12, 0.5, self::GRAY);
        $pdf->setFont('bold', 9);
        $pdf->text($this->columnX(4) - 4, $y, strtr($this->labels['sheet_sum'], [':sheet' => (string) $sheet]), 'right');
        $pdf->text($this->columnX(6) - 3, $y, $this->money(round($sum, 2)), 'right');
    }

    private function summary(ExportData $data): void
    {
        $pdf = $this->pdf;
        $pdf->addPage();
        $this->pageHeader($data);

        $pdf->setFont('bold', 11);
        $pdf->text(self::MARGIN, 84, $this->labels['summary']);
        $pdf->setFont('regular', 9);
        $meta = $data->withQuantities
            ? $this->labels['date'] . ': ' . $this->labels['date_value']
            : $this->labels['template'] . ': ' . $data->title;
        $pdf->text(self::MARGIN, 98, $pdf->fit($meta, self::CONTENT_WIDTH));
        if ($data->withQuantities) {
            $pdf->text(self::MARGIN, 111, $this->labels['counted']);
        }

        $columns = [[$this->labels['list'], 230.0, 'left'], [$this->labels['location'], 150.0, 'left'], [$this->labels['positions'], 60.0, 'right'], [$this->labels['col_total'], self::CONTENT_WIDTH - 440.0, 'right']];
        $y = self::TABLE_TOP;
        $pdf->rect(self::MARGIN, $y, self::CONTENT_WIDTH, 18, self::HEAD_FILL);
        $pdf->setFont('bold', 8.5);
        $x = self::MARGIN;
        foreach ($columns as [$label, $width, $align]) {
            $pdf->text($align === 'right' ? $x + $width - 3 : $x + 3, $y + 12, $label, $align);
            $x += $width;
        }
        $y += 18;

        $pdf->setFont('regular', self::FONT_SIZE);
        foreach ($data->lists as $list) {
            if ($y + 14 > self::BODY_BOTTOM) {
                $pdf->addPage();
                $this->pageHeader($data);
                $y = self::TABLE_TOP;
                $pdf->setFont('regular', self::FONT_SIZE);
            }
            $cells = [$list['name'], $list['location'], (string) count($list['items']), $data->withQuantities ? $this->money($list['total']) : ''];
            $x = self::MARGIN;
            foreach ($columns as $i => [, $width, $align]) {
                $text = $pdf->fit($cells[$i], $width - 6);
                $pdf->text($align === 'right' ? $x + $width - 3 : $x + 3, $y + 10, $text, $align);
                $x += $width;
            }
            $pdf->line(self::MARGIN, $y + 14, self::MARGIN + self::CONTENT_WIDTH, $y + 14, 0.3, self::LIGHT);
            $y += 14;
        }

        if ($data->withQuantities) {
            $pdf->line(self::MARGIN, $y + 2, self::MARGIN + self::CONTENT_WIDTH, $y + 2, 0.8);
            $pdf->setFont('bold', 10);
            $pdf->text(self::MARGIN + 3, $y + 16, $this->labels['grand_total']);
            $pdf->text(self::MARGIN + 440 - 3, $y + 16, (string) $data->itemCount, 'right');
            $pdf->text(self::MARGIN + self::CONTENT_WIDTH - 3, $y + 16, $this->money($data->total), 'right');
        }
    }

    private function footers(ExportData $data): void
    {
        $pdf = $this->pdf;
        $count = $pdf->pageCount();
        for ($i = 0; $i < $count; $i++) {
            $pdf->setPage($i);
            $pdf->setFont('regular', 7.5);
            $left = $data->title . ' · ' . $this->generatedAt;
            $pdf->text(self::MARGIN, Pdf::HEIGHT - 24, $pdf->fit($left, 380), 'left', self::GRAY);
            $pdf->text(self::MARGIN + self::CONTENT_WIDTH, Pdf::HEIGHT - 24, strtr($this->labels['page'], [':page' => (string) ($i + 1), ':pages' => (string) $count]), 'right', self::GRAY);
        }
    }

    private function columnX(int $index): float
    {
        $x = self::MARGIN;
        for ($i = 0; $i < $index; $i++) {
            $x += self::COLUMNS[$i][1];
        }

        return $x;
    }

    private function money(float $value): string
    {
        return Num::money($value, $this->language, $this->currencySymbol);
    }
}
