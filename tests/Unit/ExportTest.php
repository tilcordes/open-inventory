<?php

declare(strict_types=1);

namespace OpenInventory\Tests\Unit;

use OpenInventory\Export\CsvWriter;
use OpenInventory\Export\ExportData;
use OpenInventory\Export\FontMetrics;
use OpenInventory\Export\InventoryExporter;
use OpenInventory\Export\Pdf;
use OpenInventory\Export\ZipWriter;
use OpenInventory\I18n;
use OpenInventory\Tests\TestCase;

final class ExportTest extends TestCase
{
    private function data(bool $withQuantities = true): ExportData
    {
        $items = [];
        for ($i = 1; $i <= 70; $i++) {
            $items[] = [
                'name' => 'Rohr DN' . $i . ' x 250 mm – Länge „Spezial“ (Ø 50) mit sehr langer Bezeichnung, die umbrochen werden muss',
                'article_no' => '=SUM(A1)',
                'quantity' => $withQuantities ? (float) $i : null,
                'unit' => 'Stck.',
                'price' => 1.55,
                'total' => $withQuantities ? round($i * 1.55, 2) : null,
                'note' => $i % 10 === 0 ? 'Bemerkung' : '',
                'counted_by' => 'Ada',
                'counted_at' => '2026-12-22 10:00:00',
            ];
        }
        $total = $withQuantities ? round(array_sum(array_column($items, 'total')), 2) : 0.0;

        return new ExportData('Inventur 2026', 'Musterfirma GmbH', '2026-12-22', 'completed', $withQuantities, [
            ['name' => 'HT-Abflussmaterial', 'location' => 'HT-Lager', 'total' => $total, 'items' => $items],
            ['name' => 'Leer', 'location' => '', 'total' => 0.0, 'items' => []],
        ], $total, 70, $withQuantities ? 70 : 0);
    }

    private function exporter(string $language = 'de'): InventoryExporter
    {
        return new InventoryExporter(new I18n(OI_ROOT . '/lang', $language), '€', 'EUR', null, 'erstellt am 22.12.2026 10:00', '22.12.2026');
    }

    public function testWinAnsiEncoding(): void
    {
        $this->assertSame("\x80 \xE4\xF6\xFC\xDF \xB0", FontMetrics::toWinAnsi('€ äöüß °'));
        $this->assertSame('?', FontMetrics::toWinAnsi('漢'));
        $this->assertSame("\x84Test\x93", FontMetrics::toWinAnsi('„Test“'));
        $this->assertEqualsFloat(5.56 * 3, FontMetrics::width('000', false, 10));
    }

    public function testPdfStructureIsValid(): void
    {
        $file = $this->exporter()->export($this->data(), 'pdf');
        $pdf = $file['content'];
        $this->assertSame('Inventur_2026.pdf', $file['filename']);
        $this->assertSame('%PDF-1.4', substr($pdf, 0, 8));
        $this->assertTrue(str_ends_with($pdf, "%%EOF\n"));

        // The cross-reference table must point exactly at every object.
        preg_match('/startxref\n(\d+)\n%%EOF/', $pdf, $m);
        $xref = (int) $m[1];
        $this->assertSame('xref', substr($pdf, $xref, 4));
        preg_match('/xref\n0 (\d+)\n/', substr($pdf, $xref), $count);
        $entries = (int) $count[1];
        $table = substr($pdf, $xref + strlen("xref\n0 " . $entries . "\n"), 20 * $entries);
        for ($id = 1; $id < $entries; $id++) {
            $offset = (int) substr($table, $id * 20, 10);
            $this->assertSame($id . ' 0 obj', substr($pdf, $offset, strlen($id . ' 0 obj')), 'object ' . $id);
        }
        // 70 rows need more than one sheet; plus a sheet for the empty list and the summary.
        $this->assertTrue(preg_match_all('#/Type /Page /Parent#', $pdf) >= 4, 'page count');
    }

    public function testPdfWithoutCompressionContainsText(): void
    {
        $pdf = new Pdf('T');
        $pdf->addPage();
        $pdf->setFont('bold', 10);
        $pdf->text(10, 10, 'Summe (a) \\ b: 12,00 €');
        $out = $pdf->output();
        if (!function_exists('gzcompress')) {
            $this->assertContains('(Summe \\(a\\) \\\\ b: 12,00 ' . "\x80" . ')', $out);
        }
        $this->assertContains('/BaseFont /Helvetica-Bold', $out);
    }

    public function testPdfWrapsLongText(): void
    {
        $pdf = new Pdf();
        $pdf->setFont('regular', 8.5);
        $lines = $pdf->wrap('Ein sehr langer Artikelname, der nicht in eine Zeile passt und deshalb umbrochen wird', 80, 3);
        $this->assertCount(3, $lines);
        foreach ($lines as $line) {
            $this->assertTrue($pdf->textWidth($line) <= 80.01, 'line fits: ' . $line);
        }
        $this->assertTrue(str_ends_with($lines[2], '…'));
        $this->assertSame(['Kurz'], $pdf->wrap('Kurz', 80));
        $long = $pdf->wrap(str_repeat('W', 50), 40, 2);
        $this->assertCount(2, $long);
    }

    public function testZipArchive(): void
    {
        $zip = new ZipWriter();
        $zip->addFile('mimetype', 'application/vnd.oasis.opendocument.spreadsheet', false);
        $zip->addFile('dir/äöü.xml', str_repeat('<a>content</a>', 100));
        $data = $zip->finish();
        $this->assertSame("PK\x03\x04", substr($data, 0, 4));
        $this->assertSame('mimetype', substr($data, 30, 8), 'mimetype is the first, uncompressed entry');
        $this->assertSame('application/vnd.oasis.opendocument.spreadsheet', substr($data, 38, 46));

        if (class_exists(\ZipArchive::class)) {
            $dir = OI_ROOT . '/storage/logs';
            $file = $dir . '/test-' . bin2hex(random_bytes(4)) . '.zip';
            file_put_contents($file, $data);
            $archive = new \ZipArchive();
            $this->assertTrue($archive->open($file, \ZipArchive::CHECKCONS) === true, 'archive opens');
            $this->assertSame(str_repeat('<a>content</a>', 100), $archive->getFromName('dir/äöü.xml'));
            $archive->close();
            unlink($file);
        }
    }

    public function testSpreadsheetsContainFormulasAndEscapedText(): void
    {
        foreach (['ods' => 'content.xml', 'xlsx' => 'xl/worksheets/sheet2.xml'] as $format => $entry) {
            $content = $this->exporter()->export($this->data(), $format)['content'];
            $xml = self::unzipEntry($content, $entry);
            $this->assertTrue($xml !== null, $format . ' entry ' . $entry);
            $this->assertContains('ROUND(', (string) $xml, $format . ' line total formula');
            $this->assertContains('SUM(', (string) $xml, $format . ' sum formula');
            $this->assertContains('„Spezial“', (string) $xml);
            $this->assertNotContains('<script', (string) $xml);
            $doc = new \DOMDocument();
            $this->assertTrue($doc->loadXML((string) $xml, LIBXML_NONET), $format . ' XML is well-formed');
        }
    }

    public function testTemplateExportHasNoQuantities(): void
    {
        $csv = $this->exporter()->export($this->data(false), 'csv')['content'];
        $lines = explode("\r\n", $csv);
        $fields = explode(';', $lines[1]);
        $this->assertSame('', $fields[4], 'quantity empty');
        $this->assertSame('1,55', $fields[6], 'price');
    }

    public function testCsvExportPreventsFormulaInjection(): void
    {
        $csv = $this->exporter()->export($this->data(), 'csv')['content'];
        $this->assertSame("\xEF\xBB\xBF", substr($csv, 0, 3));
        $this->assertContains(";'=SUM(A1);", $csv);
        $this->assertSame("'+1", CsvWriter::safe('+1'));
        $this->assertSame("'@cmd", CsvWriter::safe('@cmd'));
        $this->assertSame('Normal', CsvWriter::safe('Normal'));

        $en = $this->exporter('en')->export($this->data(), 'csv')['content'];
        $this->assertContains(',1.55,', $en);
    }

    private static function unzipEntry(string $zip, string $name): ?string
    {
        $offset = 0;
        while (($pos = strpos($zip, "PK\x03\x04", $offset)) !== false) {
            $header = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnamelen/vextralen', substr($zip, $pos + 4, 26));
            $entry = substr($zip, $pos + 30, $header['namelen']);
            $data = substr($zip, $pos + 30 + $header['namelen'] + $header['extralen'], $header['csize']);
            if ($entry === $name) {
                return $header['method'] === 8 ? (string) gzinflate($data) : $data;
            }
            $offset = $pos + 30 + $header['namelen'] + $header['extralen'] + $header['csize'];
        }

        return null;
    }
}
