<?php

declare(strict_types=1);

namespace OpenInventory\Tests\Unit;

use OpenInventory\Database;
use OpenInventory\Export\ExportData;
use OpenInventory\Migrator;
use OpenInventory\Permissions;
use OpenInventory\Repository\InventoryRepository;
use OpenInventory\Repository\ItemRepository;
use OpenInventory\Repository\ListRepository;
use OpenInventory\Repository\TemplateRepository;
use OpenInventory\Repository\UserRepository;
use OpenInventory\Service\CountingService;
use OpenInventory\Service\CsvImporter;
use OpenInventory\Service\InventoryService;
use OpenInventory\Service\Owner;
use OpenInventory\Service\PricingService;
use OpenInventory\Settings;
use OpenInventory\Support\Clock;
use OpenInventory\Support\RateLimiter;
use OpenInventory\Tests\TestCase;

final class InventoryTest extends TestCase
{
    private Database $db;
    private int $alice;
    private int $bob;
    private int $templateId;

    public function setUp(): void
    {
        Clock::freeze(null);
        $this->db = $this->database();
        $users = new UserRepository($this->db);
        $this->alice = $users->create('Alice', 'alice@example.com', 'x', false, Permissions::ALL);
        $this->bob = $users->create('Bob', 'bob@example.com', 'x', false, []);

        $this->templateId = (new TemplateRepository($this->db))->create('Standard');
        $template = Owner::template((new TemplateRepository($this->db))->find($this->templateId) ?? []);
        $lists = new ListRepository($this->db);
        $items = new ItemRepository($this->db);
        $ht = $lists->create($template, 'HT-Abflussmaterial', 'HT-Lager');
        $items->create($ht, ['name' => 'Bogen DN32', 'unit' => 'Stck.', 'price' => 1.55]);
        $items->create($ht, ['name' => 'Rohr DN32 x 250 mm', 'unit' => 'Stck.', 'price' => 1.85, 'article_no' => 'A-1']);
        $items->create($ht, ['name' => 'Muffe DN40', 'unit' => 'Stck.']);
        $iso = $lists->create($template, 'Isolierung', 'Keller');
        $items->create($iso, ['name' => 'Schlauchfilz 18 mm', 'unit' => 'Rollen', 'price' => 15.0]);
    }

    public function tearDown(): void
    {
        Clock::freeze(null);
    }

    private function startInventory(string $name = 'Inventur 2026'): Owner
    {
        $id = (new InventoryService($this->db))->start($name, '2026-12-22', $this->templateId, $this->alice);

        return Owner::inventory((new InventoryRepository($this->db))->find($id) ?? []);
    }

    public function testMigrationsAreIdempotent(): void
    {
        $migrator = new Migrator($this->db, OI_ROOT . '/migrations');
        $this->assertTrue($migrator->isUpToDate());
        $this->assertSame([], $migrator->migrate());
    }

    public function testLogoOnExportsIsEnabledUnlessSwitchedOff(): void
    {
        $settings = new Settings($this->db);
        $this->assertTrue($settings->logoOnExports());
        $settings->set(Settings::LOGO_ON_EXPORTS, '0');
        $this->assertFalse((new Settings($this->db))->logoOnExports());
        $settings->set(Settings::LOGO_ON_EXPORTS, '1');
        $this->assertTrue((new Settings($this->db))->logoOnExports());
    }

    public function testStartingAnInventoryCopiesTheTemplate(): void
    {
        $inventory = $this->startInventory();
        $stats = (new InventoryRepository($this->db))->stats($inventory->id());
        $this->assertSame(4, $stats['item_count']);
        $this->assertSame(0, $stats['counted_count']);
        $this->assertSame(1, $stats['missing_price_count']);
        $this->assertSame(2, $stats['list_count']);

        $templateKeys = $this->db->fetchColumn('SELECT item_key FROM items i JOIN lists l ON l.id = i.list_id WHERE l.template_id = ? ORDER BY item_key', [$this->templateId]);
        $inventoryKeys = $this->db->fetchColumn('SELECT item_key FROM items i JOIN lists l ON l.id = i.list_id WHERE l.inventory_id = ? ORDER BY item_key', [$inventory->id()]);
        $this->assertSame($templateKeys, $inventoryKeys, 'item keys are kept');

        // Changing the template afterwards does not change the inventory.
        $this->db->execute("UPDATE items SET name = 'changed' WHERE list_id IN (SELECT id FROM lists WHERE template_id = ?)", [$this->templateId]);
        $this->assertSame(0, (int) $this->db->fetchValue("SELECT COUNT(*) FROM items i JOIN lists l ON l.id = i.list_id WHERE l.inventory_id = ? AND i.name = 'changed'", [$inventory->id()]));
    }

    public function testCountersNeverGetTheSameArticle(): void
    {
        $this->startInventory();
        $counting = new CountingService($this->db, 10);
        $a = $counting->next($this->alice, null, []);
        $b = $counting->next($this->bob, null, []);
        $this->assertTrue($a !== null && $b !== null);
        $this->assertTrue((int) $a['id'] !== (int) $b['id'], 'different articles');
        $this->assertSame('Bogen DN32', $a['name'], 'list order is respected');

        // The reservation is stable for the same user.
        $again = $counting->next($this->alice, null, []);
        $this->assertSame((int) $a['id'], (int) ($again['id'] ?? 0));

        // Bob cannot store a quantity for Alice's article, Alice can.
        $this->assertSame(CountingService::RESERVED_BY_OTHER, $counting->save((int) $a['id'], $this->bob, 3));
        $this->assertSame(CountingService::SAVED, $counting->save((int) $a['id'], $this->alice, 56));
        $this->assertSame(CountingService::ALREADY_COUNTED, $counting->save((int) $a['id'], $this->bob, 1));
        $this->assertEqualsFloat(56.0, (float) $this->db->fetchValue('SELECT quantity FROM items WHERE id = ?', [(int) $a['id']]));

        // After the reservation expired another counter may take over.
        Clock::freeze(time() + 11 * 60);
        $c = $counting->next($this->alice, null, []);
        $this->assertSame((int) $b['id'], (int) ($c['id'] ?? 0), 'expired reservation is handed out again');
        $this->assertSame(CountingService::RESERVED_BY_OTHER, $counting->save((int) $b['id'], $this->bob, 2));
    }

    public function testSkippingScopeAndProgress(): void
    {
        $inventory = $this->startInventory();
        $counting = new CountingService($this->db, 10);
        $lists = (new ListRepository($this->db))->forOwner($inventory);
        $isolation = (int) $lists[1]['id'];

        $item = $counting->next($this->alice, $isolation, []);
        $this->assertSame('Schlauchfilz 18 mm', $item['name'] ?? null, 'list scope');
        $counting->release($this->alice, (int) $item['id']);
        $this->assertSame(null, $counting->next($this->alice, $isolation, [(int) $item['id']]), 'skipped article excluded');
        $progress = $counting->progress($this->alice, $isolation, [(int) $item['id']]);
        $this->assertSame(['total' => 1, 'counted' => 0, 'reserved_by_others' => 0, 'skipped' => 1], $progress);

        $counting->save((int) $item['id'], $this->alice, 11);
        $this->assertSame(1, $counting->progress($this->alice, $isolation, [])['counted']);
        $this->assertTrue($counting->correct((int) $item['id'], $this->alice, 12.5));
        $this->assertFalse($counting->correct((int) $item['id'], $this->bob, 1), 'others cannot correct');
        $this->assertTrue($counting->correct((int) $item['id'], $this->alice, null), 'reset');
        $this->assertSame(0, $counting->progress($this->alice, $isolation, [])['counted']);

        $found = $counting->addFound($isolation, $this->bob, ['name' => 'Fund', 'article_no' => '', 'unit' => 'Stck.', 'note' => ''], 4);
        $row = $this->db->fetch('SELECT * FROM items WHERE id = ?', [$found]);
        $this->assertSame($this->bob, (int) $row['added_by']);
        $this->assertEqualsFloat(4.0, (float) $row['quantity']);
        $this->assertCount(1, $counting->recentCounts($this->bob));
    }

    public function testCompletedInventoriesCannotBeCounted(): void
    {
        $inventory = $this->startInventory();
        $service = new InventoryService($this->db);
        $counting = new CountingService($this->db, 10);
        $item = $counting->next($this->bob, null, []);
        $counting->save((int) $item['id'], $this->bob, 5);
        $this->assertSame(3, $service->uncountedCount($inventory->id()));

        $service->complete($inventory->id(), $this->alice, true);
        $this->assertSame(0, $service->uncountedCount($inventory->id()));
        $this->assertSame([], $counting->activeInventories());
        $this->assertSame(null, $counting->next($this->bob, null, []));
        $this->assertSame(CountingService::NOT_AVAILABLE, $counting->save((int) $item['id'], $this->bob, 9));
        $this->assertSame(null, $this->db->fetchValue('SELECT reserved_by FROM items WHERE reserved_by IS NOT NULL'));

        $service->reopen($inventory->id());
        $this->assertCount(1, $counting->activeInventories());
    }

    public function testPricesAreAdoptedFromThePreviousInventory(): void
    {
        $first = $this->startInventory('Inventur 2025');
        $service = new InventoryService($this->db);
        $service->complete($first->id(), $this->alice, true);

        // The next year is started from a template created from the completed inventory.
        $templateId = $service->createTemplateFromInventory($first->id(), 'Vorlage 2025');
        $secondId = $service->start('Inventur 2026', '2026-12-22', $templateId, $this->alice);
        $second = Owner::inventory((new InventoryRepository($this->db))->find($secondId) ?? []);
        $this->db->execute('UPDATE items SET price = NULL WHERE list_id IN (SELECT id FROM lists WHERE inventory_id = ?)', [$secondId]);
        // A renamed article is still found through its key, a new article has no previous price.
        $this->db->execute("UPDATE items SET name = 'Bogen DN32 (neu)' WHERE name = 'Bogen DN32' AND list_id IN (SELECT id FROM lists WHERE inventory_id = ?)", [$secondId]);
        $newList = (new ListRepository($this->db))->create($second, 'Neu', '');
        (new ItemRepository($this->db))->create($newList, ['name' => 'Rohr DN32 x 250 mm', 'unit' => 'Stck.', 'article_no' => 'A-1']);
        (new ItemRepository($this->db))->create($newList, ['name' => 'Unbekannt', 'unit' => 'Stck.']);

        $pricing = new PricingService($this->db);
        $result = $pricing->adopt($second, null, (string) $first->id(), 3.0, 0.10, false, true);
        $this->assertSame(['updated' => 4, 'unmatched' => 2, 'skipped' => 0], $result);

        $prices = [];
        foreach ((new ItemRepository($this->db))->forOwner($second) as $item) {
            $prices[$item['list_name'] . '/' . $item['name']] = $item['price'] === null ? null : round((float) $item['price'], 4);
        }
        $this->assertSame(1.70, $prices['HT-Abflussmaterial/Bogen DN32 (neu)'], '1.55 * 1.03 + 0.10');
        $this->assertSame(2.01, $prices['HT-Abflussmaterial/Rohr DN32 x 250 mm'], '1.85 * 1.03 + 0.10');
        $this->assertSame(2.01, $prices['Neu/Rohr DN32 x 250 mm'], 'matched by article number');
        $this->assertSame(null, $prices['HT-Abflussmaterial/Muffe DN40'], 'no previous price');
        $this->assertSame(null, $prices['Neu/Unbekannt']);

        // Only one list, only missing prices, fixed amount only.
        $htList = (int) (new ListRepository($this->db))->forOwner($second)[0]['id'];
        $result = $pricing->adopt($second, $htList, PricingService::SOURCE_CURRENT, 0, 1, true, true);
        $this->assertSame(['updated' => 0, 'unmatched' => 1, 'skipped' => 2], $result);
        $result = $pricing->adopt($second, $htList, PricingService::SOURCE_CURRENT, 10, 0, false, false);
        $this->assertSame(2, $result['updated']);
        $this->assertEqualsFloat(1.87, (float) $this->db->fetchValue("SELECT price FROM items WHERE name = 'Bogen DN32 (neu)'"));

        $this->assertEqualsFloat(0.0, PricingService::applyIncrement(1.0, -150, 0, true), 0.0001, 'never negative');
        $this->assertEqualsFloat(1.0345, PricingService::applyIncrement(1.0, 3.45, 0, false), 0.00001);
        $this->assertCount(4, $pricing->previousPrices($second, $first->id()));
    }

    public function testExportDataTotals(): void
    {
        $inventory = $this->startInventory();
        $counting = new CountingService($this->db, 10);
        foreach ([56, 4, 2, 3] as $quantity) {
            $item = $counting->next($this->alice, null, []);
            $counting->save((int) $item['id'], $this->alice, $quantity);
        }
        $data = ExportData::fromOwner($this->db, $inventory, 'ACME');
        $this->assertSame(4, $data->countedCount);
        // 56 * 1.55 + 4 * 1.85 + 2 * (no price) + 3 * 15.00
        $this->assertEqualsFloat(86.8 + 7.4 + 45.0, $data->total);
        $this->assertEqualsFloat(94.2, $data->lists[0]['total']);
        $this->assertSame('Alice', $data->lists[0]['items'][0]['counted_by']);
        $this->assertEqualsFloat(
            (float) (new InventoryRepository($this->db))->stats($inventory->id())['total_value'],
            $data->total,
            0.001,
            'SQL and PHP totals match'
        );
    }

    public function testCsvImport(): void
    {
        $template = Owner::template((new TemplateRepository($this->db))->find($this->templateId) ?? []);
        $importer = new CsvImporter($this->db, 'de');
        $csv = "\xEF\xBB\xBFArtikelgruppe;Lagerstelle;Gegenstand;Bestell-Nr.;Einheit;Einzelpreis;Bemerkung\n"
            . "Isolierung;Keller;Gewebeklebeband;;Rollen;6,21 €;\n"
            . "Neue Gruppe;;\"Rohr; lang\";4711;m;1.234,5;\"Zeile 1\nZeile 2\"\n"
            . "Neue Gruppe;;;;;;\n"
            . "Neue Gruppe;;Ohne Preis;;Stck.;abc;\n";
        $result = $importer->import($template, $csv, null, '');
        $this->assertSame(null, $result['error']);
        $this->assertSame(3, $result['items_imported']);
        $this->assertSame(1, $result['lists_created'], 'existing list "Isolierung/Keller" is reused');
        $this->assertSame(1, $result['rows_skipped']);
        $this->assertSame(['5'], $result['warnings']);
        $row = $this->db->fetch("SELECT * FROM items WHERE name = 'Rohr; lang'");
        $this->assertEqualsFloat(1234.5, (float) $row['price']);
        $this->assertSame('Zeile 1 Zeile 2', preg_replace('/\s+/', ' ', (string) $row['note']));
        $this->assertSame('4711', $row['article_no']);

        $this->assertSame('import.error_no_name_column', $importer->import($template, "a;b\n1;2\n", null, '')['error']);
        $this->assertSame('import.error_no_list', $importer->import($template, "Name\nX\n", null, '')['error']);
        $this->assertSame('import.error_empty', $importer->import($template, "Name\n", null, '')['error']);
        $result = $importer->import($template, "Name,Unit\n\"=HYPERLINK(\"\"x\"\")\",m\n", null, 'Formeln');
        $this->assertSame(1, $result['items_imported']);
    }

    public function testListAndItemOrdering(): void
    {
        $template = Owner::template((new TemplateRepository($this->db))->find($this->templateId) ?? []);
        $lists = new ListRepository($this->db);
        $before = array_column($lists->forOwner($template), 'name');
        $lists->move($template, (int) $lists->forOwner($template)[1]['id'], 'up');
        $after = array_column($lists->forOwner($template), 'name');
        $this->assertSame(array_reverse($before), $after);
        $lists->move($template, (int) $lists->forOwner($template)[0]['id'], 'up');
        $this->assertSame($after, array_column($lists->forOwner($template), 'name'), 'first list cannot move up');

        $items = new ItemRepository($this->db);
        $listId = (int) $lists->forOwner($template)[1]['id'];
        $names = array_column($items->forList($listId), 'name');
        $items->move($listId, (int) $items->forList($listId)[0]['id'], 'down');
        $this->assertSame([$names[1], $names[0], $names[2]], array_column($items->forList($listId), 'name'));
    }

    public function testDeletingAUserKeepsCountsAndReleasesReservations(): void
    {
        $this->startInventory();
        $counting = new CountingService($this->db, 10);
        $counted = $counting->next($this->bob, null, []);
        $counting->save((int) $counted['id'], $this->bob, 1);
        $reserved = $counting->next($this->bob, null, []);
        (new UserRepository($this->db))->delete($this->bob);
        $this->assertEqualsFloat(1.0, (float) $this->db->fetchValue('SELECT quantity FROM items WHERE id = ?', [(int) $counted['id']]));
        $this->assertSame(null, $this->db->fetchValue('SELECT counted_by FROM items WHERE id = ?', [(int) $counted['id']]));
        $this->assertSame(null, $this->db->fetchValue('SELECT reserved_by FROM items WHERE id = ?', [(int) $reserved['id']]));
    }

    public function testUserRepositoryAndRateLimiter(): void
    {
        $users = new UserRepository($this->db);
        $this->assertTrue($users->emailTaken('ALICE@example.com'));
        $this->assertFalse($users->emailTaken('alice@example.com', $this->alice));
        $this->assertSame(['templates', 'inventory_view', 'inventory_history', 'inventory_manage', 'prices', 'export', 'users', 'rights', 'settings'], $users->permissions($this->alice));
        $this->assertSame(1, $users->countActiveWithPermission(Permissions::RIGHTS));
        $this->assertSame(0, $users->countActiveWithPermission(Permissions::RIGHTS, $this->alice));
        $this->assertSame(2, $users->bumpSessionVersion($this->bob));

        $limiter = new RateLimiter($this->db);
        $key = RateLimiter::key('email|bob@example.com');
        for ($i = 0; $i < 4; $i++) {
            $limiter->hit('login', $key);
        }
        $this->assertFalse($limiter->tooMany('login', $key, 5, 900));
        $limiter->hit('login', $key);
        $this->assertTrue($limiter->tooMany('login', $key, 5, 900));
        Clock::freeze(time() + 901);
        $this->assertFalse($limiter->tooMany('login', $key, 5, 900), 'window expired');
        Clock::freeze(null);
        $limiter->clear('login', $key);
        $this->assertSame(0, $limiter->count('login', $key, 900));
    }
}
