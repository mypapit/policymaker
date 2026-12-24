<?php
/*
 * PolicyMaker test runner. No dependencies.
 *
 *     php tests/run.php            run everything
 *     php tests/run.php Migration  run files whose name contains "Migration"
 *     php tests/run.php Http 2/4   run the second quarter of them, so that parts
 *                                  can run side by side
 *
 * Every run uses a throwaway data directory. It never touches <app>/data.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

error_reporting(-1);
ini_set('display_errors', '1');

$GLOBALS['test_root'] = str_replace('\\', '/', sys_get_temp_dir()) . '/policymaker-tests-' . bin2hex(random_bytes(6));
mkdir($GLOBALS['test_root'] . '/app', 0700, true);
putenv('POLICYMAKER_DATA_DIR=' . $GLOBALS['test_root'] . '/app');

ob_start();
require_once dirname(__DIR__) . '/includes/app.php';
ini_set('display_errors', '1');

ini_set('error_log', $GLOBALS['test_root'] . '/php-errors.log');

set_error_handler(static function (int $no, string $message, string $file, int $line): bool {
    if ((error_reporting() & $no) === 0) {
        return false;
    }
    throw new ErrorException($message, 0, $no, $file, $line);
});

$GLOBALS['tests'] = [];

function test(string $name, callable $body): void
{
    $GLOBALS['tests'][] = [$name, $body];
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(trim($message . ' expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)));
    }
}

function contains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        throw new RuntimeException(trim($message . ' missing "' . $needle . '" in: ' . substr($haystack, 0, 600)));
    }
}

function lacks(string $needle, string $haystack, string $message = ''): void
{
    if (str_contains($haystack, $needle)) {
        throw new RuntimeException(trim($message . ' did not expect "' . $needle . '"'));
    }
}

function scratch_dir(): string
{
    $dir = $GLOBALS['test_root'] . '/' . bin2hex(random_bytes(5));
    mkdir($dir, 0700, true);

    return $dir;
}

function remove_tree(string $dir): void
{
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        is_dir($path) ? remove_tree($path) : @unlink($path);
    }
    @rmdir($dir);
}

require_once __DIR__ . '/fixtures.php';

$filter = $argv[1] ?? '';
foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    if ($filter === '' || stripos(basename($file), $filter) !== false) {
        require $file;
    }
}
ob_end_clean();

if (preg_match('~^(\d+)/(\d+)$~', $argv[2] ?? '', $part) === 1) {
    $GLOBALS['tests'] = array_filter($GLOBALS['tests'], static fn (int $i): bool => $i % (int) $part[2] === (int) $part[1] - 1, ARRAY_FILTER_USE_KEY);
}

$failed = 0;
foreach ($GLOBALS['tests'] as [$name, $body]) {
    try {
        $body();
        echo "ok    $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL  $name\n      " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}

if (function_exists('stop_test_server')) {
    stop_test_server();
}
gc_collect_cycles();
remove_tree($GLOBALS['test_root']);

echo "\n" . count($GLOBALS['tests']) . ' tests, ' . $failed . " failed, PHP " . PHP_VERSION . "\n";
exit($failed === 0 && $GLOBALS['tests'] !== [] ? 0 : 1);
