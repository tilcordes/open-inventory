<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use DateTimeImmutable;
use OpenInventory\Export\ExportData;
use OpenInventory\Export\InventoryExporter;
use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Service\Logo;

final class ExportController extends Controller
{
    /** @param array<string,string> $params */
    public function export(Request $request, array $params): Response
    {
        $owner = $this->owner($params);
        if (!$this->access->canExport($owner)) {
            $this->deny();
        }
        $format = $params['format'] ?? '';
        if (!isset(InventoryExporter::FORMATS[$format])) {
            $this->notFound();
        }

        $settings = $this->app->settings;
        $data = ExportData::fromOwner($this->db, $owner, $settings->companyName());
        $logo = $settings->logoOnExports() ? (new Logo($settings, $this->app->config->storagePath('uploads')))->path() : null;
        $generated = (new DateTimeImmutable('now', $this->app->timezone()))->format($this->app->i18n->language() === 'de' ? 'd.m.Y H:i' : 'Y-m-d H:i');

        $exporter = new InventoryExporter(
            $this->app->i18n,
            $settings->currencySymbol(),
            $settings->currencyCode(),
            $logo,
            $this->t('export.generated', ['date' => $generated]),
            fmt_date($data->date),
        );
        $file = $exporter->export($data, $format);
        $this->logAction('export.created', [$owner->type => $owner->id(), 'format' => $format]);

        return Response::download($file['content'], $file['filename'], $file['mime']);
    }
}
