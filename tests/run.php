<?php

/*
 * Test runner: php tests/run.php [filter]
 *
 * Runs every public method starting with "test" in tests/Unit/*Test.php.
 * Set OI_TEST_DB_DRIVER=mysql and OI_TEST_DB_HOST/PORT/NAME/USER/PASSWORD to
 * run the database tests against MySQL or MariaDB.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/TestCase.php';

use OpenInventory\Tests\AssertionFailed;
use OpenInventory\Tests\TestCase;

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
ini_set('zend.exception_ignore_args', '1');

$filter = $argv[1] ?? '';
$files = glob(__DIR__ . '/Unit/*Test.php') ?: [];
sort($files);

$passed = 0;
$failed = 0;
$assertions = 0;
$failures = [];
$start = microtime(true);

foreach ($files as $file) {
    require_once $file;
    $class = 'OpenInventory\\Tests\\Unit\\' . basename($file, '.php');
    if (!class_exists($class)) {
        fwrite(STDERR, "Class $class not found in $file\n");
        exit(2);
    }
    foreach (get_class_methods($class) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        $name = basename($file, '.php') . '::' . $method;
        if ($filter !== '' && !str_contains($name, $filter)) {
            continue;
        }
        /** @var TestCase $test */
        $test = new $class();
        try {
            $test->setUp();
            $test->$method();
            $test->tearDown();
            $passed++;
            echo '.';
        } catch (AssertionFailed $e) {
            $failed++;
            $failures[] = $name . ': ' . $e->getMessage();
            echo 'F';
        } catch (Throwable $e) {
            $failed++;
            $failures[] = $name . ': ' . $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine();
            echo 'E';
        }
        $assertions += $test->assertions;
    }
}

echo PHP_EOL . PHP_EOL;
foreach ($failures as $failure) {
    echo 'FAILED ' . $failure . PHP_EOL;
}
printf(
    "%d tests, %d assertions, %d failures (%.2fs, PHP %s, database: %s)\n",
    $passed + $failed,
    $assertions,
    $failed,
    microtime(true) - $start,
    PHP_VERSION,
    getenv('OI_TEST_DB_DRIVER') ?: 'sqlite'
);
exit($failed > 0 ? 1 : 0);
