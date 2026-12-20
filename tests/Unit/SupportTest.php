<?php

declare(strict_types=1);

namespace OpenInventory\Tests\Unit;

use OpenInventory\Config;
use OpenInventory\Http\Router;
use OpenInventory\I18n;
use OpenInventory\Permissions;
use OpenInventory\Routes;
use OpenInventory\Support\IpUtils;
use OpenInventory\Support\Num;
use OpenInventory\Support\Passwords;
use OpenInventory\Tests\TestCase;

final class SupportTest extends TestCase
{
    public function testParseNumbers(): void
    {
        $cases = [
            ['1,55', 'de', 1.55],
            ['1.55', 'de', 1.55],
            ['1.250', 'de', 1250.0],
            ['1.250', 'en', 1.25],
            ['1,250', 'en', 1250.0],
            ['1,5', 'en', 1.5],
            ['0.250', 'de', 0.25],
            ['1.234,56', 'de', 1234.56],
            ['1,234.56', 'en', 1234.56],
            ['1.234.567', 'de', 1234567.0],
            ['12 €', 'de', 12.0],
            ["1\u{00A0}234,5", 'de', 1234.5],
            ['-3', 'en', -3.0],
            ['0', 'de', 0.0],
        ];
        foreach ($cases as [$input, $language, $expected]) {
            $result = Num::parse($input, $language);
            $this->assertEqualsFloat($expected, is_float($result) ? $result : null, 0.000001, $input);
        }
        $this->assertSame(null, Num::parse('  ', 'de'));
        foreach (['abc', '1,2,3,4', '12.34.56', '1e5', '--1', ',', '1.2.3'] as $invalid) {
            $this->assertFalse(Num::parse($invalid, 'de'), $invalid);
        }
        $this->assertFalse(Num::parse('99999999999999', 'en'), 'too large');
    }

    public function testFormatNumbers(): void
    {
        $this->assertSame('1.234,5', Num::format(1234.5, 'de', 0, 3));
        $this->assertSame('1,234.5', Num::format(1234.5, 'en', 0, 3));
        $this->assertSame('1,50', Num::format(1.5, 'de', 2, 4));
        $this->assertSame('0,0125', Num::format(0.0125, 'de', 2, 4));
        $this->assertSame('1234,5', Num::format(1234.5, 'de', 0, 3, false));
        $this->assertSame('0', Num::format(-0.0001, 'de', 0, 3));
        $this->assertSame("1.234,56\u{00A0}€", Num::money(1234.56, 'de', '€'));
        $this->assertSame('€1,234.56', Num::money(1234.56, 'en', '€'));
        $this->assertSame("CHF\u{00A0}12.00", Num::money(12, 'en', 'CHF'));
    }

    public function testLineTotalIsRoundedToCents(): void
    {
        $this->assertEqualsFloat(86.8, Num::lineTotal(56, 1.55));
        $this->assertEqualsFloat(0.01, Num::lineTotal(1, 0.005));
        $this->assertSame(null, Num::lineTotal(null, 1.0));
        $this->assertSame(null, Num::lineTotal(3.0, null));
    }

    public function testPermissionsSanitizeAndCover(): void
    {
        $this->assertSame(['templates', 'users'], Permissions::sanitize(['users', 'bogus', 'templates', 'users', ['x']]));
        $this->assertTrue(Permissions::covers(['users', 'templates'], ['templates']));
        $this->assertTrue(Permissions::covers(['users'], []));
        $this->assertFalse(Permissions::covers(['users'], ['users', 'rights']));
    }

    public function testPasswordRules(): void
    {
        $this->assertSame('password.too_short', Passwords::validate('short', 10));
        $this->assertSame('password.too_long', Passwords::validate(str_repeat('ab', 40), 10));
        $this->assertSame('password.equals_email', Passwords::validate('admin@example.com', 10, 'Admin@Example.com'));
        $this->assertSame('password.too_simple', Passwords::validate('aaaaaaaaaaaa', 10));
        $this->assertSame(null, Passwords::validate('correct horse battery', 10));

        $generated = Passwords::generate();
        $this->assertSame(14, strlen($generated));
        $this->assertSame(null, Passwords::validate($generated, 10));
        $this->assertTrue(Passwords::verify($generated, Passwords::hash($generated)));
        $this->assertFalse(Passwords::verify('wrong', Passwords::hash($generated)));
    }

    public function testIpRanges(): void
    {
        $this->assertTrue(IpUtils::inRange('10.1.2.3', '10.0.0.0/8'));
        $this->assertFalse(IpUtils::inRange('11.1.2.3', '10.0.0.0/8'));
        $this->assertTrue(IpUtils::inRange('192.168.1.130', '192.168.1.128/25'));
        $this->assertFalse(IpUtils::inRange('192.168.1.127', '192.168.1.128/25'));
        $this->assertTrue(IpUtils::inRange('2001:db8::1', '2001:db8::/32'));
        $this->assertFalse(IpUtils::inRange('2001:db9::1', '2001:db8::/32'));
        $this->assertTrue(IpUtils::matches('127.0.0.1', ['127.0.0.1']));
        $this->assertFalse(IpUtils::matches('127.0.0.1', ['10.0.0.0/8', 'invalid']));
        $this->assertTrue(IpUtils::matches('8.8.8.8', ['*']));
    }

    public function testConfigEnvironmentOverrides(): void
    {
        $config = Config::load('/nonexistent/config.php', [
            'OI_DB_DRIVER' => 'mysql',
            'OI_DB_PORT' => '3307',
            'OI_DEBUG' => 'true',
            'OI_TRUSTED_PROXIES' => '10.0.0.0/8, 172.16.0.0/12',
            'OI_STORAGE_PATH' => '/data/',
        ]);
        $this->assertSame('mysql', $config->string('database.driver'));
        $this->assertSame(3307, $config->int('database.port'));
        $this->assertTrue($config->bool('app.debug'));
        $this->assertSame(['10.0.0.0/8', '172.16.0.0/12'], $config->get('app.trusted_proxies'));
        $this->assertSame('/data', $config->storagePath());
        $this->assertSame('/data/database/open-inventory.sqlite', $config->string('database.path'));
        $this->assertSame('tls', $config->string('mail.encryption'));
    }

    public function testVersionIsDocumentedInChangelog(): void
    {
        $this->assertSame(1, preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/', \OpenInventory\App::VERSION), 'semantic version');
        $changelog = (string) file_get_contents(OI_ROOT . '/CHANGELOG.md');
        preg_match_all('/^## (.+)$/m', $changelog, $headings);
        $this->assertSame(
            1,
            preg_match('/^' . preg_quote(\OpenInventory\App::VERSION, '/') . ' \(\d{4}-\d{2}-\d{2}\)$/', $headings[1][0] ?? ''),
            'the newest section of CHANGELOG.md is "## ' . \OpenInventory\App::VERSION . ' (YYYY-MM-DD)"'
        );
    }

    public function testRouterMatching(): void
    {
        $router = Routes::router();
        $match = $router->match('GET', '/templates/3/lists/7/items/9/edit');
        $this->assertSame(200, $match['status']);
        $this->assertSame(['ctx' => 'templates', 'owner' => '3', 'list' => '7', 'item' => '9'], $match['params'] ?? []);
        $this->assertSame(404, $router->match('GET', '/templates/abc')['status']);
        $this->assertSame(404, $router->match('GET', '/orders/1/lists/2')['status']);
        $this->assertSame(405, $router->match('GET', '/logout')['status']);
        $this->assertSame(200, $router->match('HEAD', '/login')['status']);
        $this->assertSame(200, $router->match('GET', '/password/reset/' . str_repeat('a1', 32))['status']);
        $this->assertSame(404, $router->match('GET', '/password/reset/' . str_repeat('a', 63))['status']);
        $this->assertSame(404, $router->match('GET', '/inventories/1/export/exe')['status']);

        $custom = new Router();
        $custom->get('/x/{code:[A-Z]{2}}', self::class, 'none', ['auth' => false]);
        $this->assertSame(200, $custom->match('GET', '/x/DE')['status']);
        $this->assertSame(404, $custom->match('GET', '/x/DEU')['status']);
    }

    public function testTranslationsAreComplete(): void
    {
        $i18n = new I18n(OI_ROOT . '/lang', 'en');
        $en = $i18n->messages('en');
        $de = $i18n->messages('de');
        $this->assertSame([], array_keys(array_diff_key($en, $de)), 'keys missing in German');
        $this->assertSame([], array_keys(array_diff_key($de, $en)), 'keys missing in English');

        foreach ($en as $key => $text) {
            preg_match_all('/:([a-z_]+)/', $text, $enParams);
            preg_match_all('/:([a-z_]+)/', $de[$key], $deParams);
            $a = array_unique($enParams[1]);
            $b = array_unique($deParams[1]);
            sort($a);
            sort($b);
            $this->assertSame($a, $b, 'placeholders of ' . $key);
        }

        $files = array_merge(
            glob(OI_ROOT . '/views/*/*.php') ?: [],
            glob(OI_ROOT . '/src/*.php') ?: [],
            glob(OI_ROOT . '/src/*/*.php') ?: []
        );
        foreach ($files as $file) {
            preg_match_all("/\\bt\\('([a-z0-9_.]+)'/", (string) file_get_contents($file), $matches);
            foreach ($matches[1] as $key) {
                if (str_ends_with($key, '.') || str_ends_with($key, '_')) {
                    continue;
                }
                $this->assertTrue(isset($en[$key]), 'missing translation "' . $key . '" used in ' . basename($file));
            }
        }

        foreach (glob(OI_ROOT . '/src/Controller/*.php') ?: [] as $file) {
            preg_match_all("/logAction\\('([a-z0-9_.]+)'/", (string) file_get_contents($file), $matches);
            foreach ($matches[1] as $action) {
                $this->assertTrue(isset($en['audit.action.' . $action]), 'missing activity log label for "' . $action . '" used in ' . basename($file));
            }
        }

        $dynamic = [];
        foreach (Permissions::ALL as $permission) {
            $dynamic[] = 'permission.' . $permission;
            $dynamic[] = 'permission.' . $permission . '.hint';
        }
        foreach (['no_inventory', 'done', 'skipped', 'in_use'] as $state) {
            $dynamic[] = 'count.state_' . $state . '_title';
            $dynamic[] = 'count.state_' . $state . '_text';
        }
        foreach (['system', 'light', 'dark'] as $theme) {
            $dynamic[] = 'theme.' . $theme;
        }
        foreach ([403, 404, 405, 413, 419, 500] as $status) {
            $dynamic[] = 'error.' . $status . '.title';
            $dynamic[] = 'error.' . $status . '.text';
        }
        foreach ($dynamic as $key) {
            $this->assertTrue(isset($en[$key]), 'missing dynamic translation ' . $key);
        }
        $this->assertSame('Inventur 2026', (new I18n(OI_ROOT . '/lang', 'de'))->t('inventory.default_name', ['year' => '2026']));
        $this->assertSame('de', I18n::negotiate('de-DE,de;q=0.9,en;q=0.8'));
        $this->assertSame('en', I18n::negotiate('fr-FR,en;q=0.5'));
        $this->assertSame('en', I18n::negotiate(''));
    }
}
