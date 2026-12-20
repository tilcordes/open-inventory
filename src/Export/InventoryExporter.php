<?php

declare(strict_types=1);

namespace OpenInventory\Export;

use OpenInventory\I18n;
use OpenInventory\Support\Num;

/**
 * Produces the export files of a template or inventory.
 */
final class InventoryExporter
{
    public const FORMATS = [
        'pdf' => 'application/pdf',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=utf-8',
    ];

    public function __construct(
        private I18n $i18n,
        private string $currencySymbol,
        private string $currencyCode,
        private ?string $logoFile,
        private string $generatedAt,
        private string $formattedDate,
    ) {
    }

    /** @return array{content:string,filename:string,mime:string} */
    public function export(ExportData $data, string $format): array
    {
        if (!isset(self::FORMATS[$format])) {
            throw new \InvalidArgumentException('Unsupported export format.');
        }
        $labels = $this->labels($data);
        $language = $this->i18n->language();

        $content = match ($format) {
            'pdf' => (new PdfReport($labels, $language, $this->currencySymbol, $this->logoFile, $this->generatedAt))->render($data),
            'ods' => (new OdsWriter())->write(Spreadsheet::fromExport($data, $labels, $this->currencyCode, $this->currencySymbol, $language)),
            'xlsx' => (new XlsxWriter())->write(Spreadsheet::fromExport($data, $labels, $this->currencyCode, $this->currencySymbol, $language)),
            'csv' => (new CsvWriter())->write($data, $labels, $language),
        };

        return [
            'content' => $content,
            'filename' => self::filename($data->title) . '.' . $format,
            'mime' => self::FORMATS[$format],
        ];
    }

    /** @return array<string,string> */
    public function labels(ExportData $data): array
    {
        $keys = [
            'title', 'date', 'sheet', 'location', 'list', 'template', 'value_header', 'col_name', 'col_article_no',
            'col_quantity', 'col_unit', 'col_price', 'col_total', 'col_note', 'col_counted_by', 'col_counted_at',
            'sheet_sum', 'list_sum', 'summary', 'grand_total', 'positions', 'preliminary', 'page', 'no_items', 'sum',
        ];
        $labels = [];
        foreach ($keys as $key) {
            $labels[$key] = $this->i18n->t('export.' . $key);
        }
        $labels['date_value'] = $this->formattedDate;
        $labels['counted'] = $this->i18n->t('export.counted', [
            'counted' => Num::format((float) $data->countedCount, $this->i18n->language(), 0, 0),
            'total' => Num::format((float) $data->itemCount, $this->i18n->language(), 0, 0),
        ]);

        return $labels;
    }

    public static function filename(string $title): string
    {
        $name = (string) preg_replace('/[^\p{L}\p{N}._ -]+/u', '', $title);
        $name = trim((string) preg_replace('/\s+/u', '_', $name), '._-');

        return $name === '' ? 'export' : mb_substr($name, 0, 80);
    }
}
