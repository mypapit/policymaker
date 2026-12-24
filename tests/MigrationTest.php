<?php
declare(strict_types=1);

@include_once dirname(__DIR__) . '/includes/migrations.php';
require_once dirname(__DIR__) . '/includes/schema.php';

const LEGACY_COLUMNS = 'id, app_name, app_website, package_name, platform, developer_name, organization, contact_email, organization_website, style, status, content, answers_json, created_by, created_at, updated_at, activated_at';

function snapshot(PDO $pdo): array
{
    return [
        'policies' => $pdo->query('SELECT ' . LEGACY_COLUMNS . ' FROM policies ORDER BY id')->fetchAll(),
        'admins' => $pdo->query('SELECT * FROM admins ORDER BY id')->fetchAll(),
        'sequence' => $pdo->query("SELECT name, seq FROM sqlite_sequence WHERE name IN ('policies', 'admins') ORDER BY name")->fetchAll(),
    ];
}

test('upgrade keeps every existing value identical', function (): void {
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    $before = snapshot($pdo);
    same('upgraded', run_migrations($pdo, $dir)['status']);
    same($before, snapshot($pdo));
    same(2, schema_version($pdo));
});

test('next policy number continues after a deleted policy', function (): void {
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    run_migrations($pdo, $dir);
    $pdo->exec("INSERT INTO policies (app_name, content, answers_json, created_at, updated_at) VALUES ('New', 'x', '{}', 'n', 'n')");
    same('10', (string) $pdo->lastInsertId());
});

test('upgrade labels old policies as Google Play and not games', function (): void {
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    run_migrations($pdo, $dir);
    $row = $pdo->query('SELECT stores, is_game, windows_identity, answers_version FROM policies WHERE id = 1')->fetch();
    same(['stores' => 'google_play', 'is_game' => 0, 'windows_identity' => null, 'answers_version' => 1], $row);
});

test('upgrade writes a readable backup of the old database first', function (): void {
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    $before = snapshot($pdo);
    $result = run_migrations($pdo, $dir);
    check(str_starts_with((string) $result['backup'], $dir . '/backups/') && str_ends_with((string) $result['backup'], '.sqlite'), 'backup path');
    $backup = open_sqlite($result['backup']);
    same($before, snapshot($backup));
    same(0, schema_version($backup));
});

test('upgrade creates the login lockout table the installer used to own', function (): void {
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    run_migrations($pdo, $dir);
    same(0, (int) $pdo->query('SELECT COUNT(*) FROM login_attempts')->fetchColumn());
});

test('second run changes nothing and makes no second backup', function (): void {
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    run_migrations($pdo, $dir);
    same('current', run_migrations($pdo, $dir)['status']);
    same(1, count(glob($dir . '/backups/*.sqlite')));
});

test('a failed upgrade rolls back completely and removes its backup', function (): void {
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    $pdo->exec('CREATE VIEW policy_revisions AS SELECT 1 AS id');
    $before = snapshot($pdo);
    $result = run_migrations($pdo, $dir);
    same('failed', $result['status']);
    check($result['error'] !== '', 'error text');
    same($before, snapshot($pdo));
    same(0, schema_version($pdo));
    same(false, in_array('stores', array_column($pdo->query('PRAGMA table_info(policies)')->fetchAll(), 'name'), true));
    same([], glob($dir . '/backups/*.sqlite'));
});

test('a failed upgrade is not retried on every request', function (): void {
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    $pdo->exec('CREATE VIEW policy_revisions AS SELECT 1 AS id');
    run_migrations($pdo, $dir);
    $pdo->exec('DROP VIEW policy_revisions');
    same('failed', run_migrations($pdo, $dir)['status'], 'inside cooldown');
    touch($dir . '/upgrade-error.txt', time() - 3600);
    clearstatcache();
    same('upgraded', run_migrations($pdo, $dir)['status'], 'after cooldown');
    same(false, is_file($dir . '/upgrade-error.txt'));
});

test('upgrade stops when the backup cannot be written', function (): void {
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    file_put_contents($dir . '/backups', 'a file is in the way');
    same('failed', run_migrations($pdo, $dir)['status']);
    same(0, schema_version($pdo));
});

test('two connections upgrade once', function (): void {
    $dir = scratch_dir();
    $first = legacy_database($dir);
    $second = open_sqlite($dir . '/policymaker.sqlite');
    schema_version($second);
    same('upgraded', run_migrations($first, $dir)['status']);
    same('current', run_migrations($second, $dir)['status']);
    same(1, count(glob($dir . '/backups/*.sqlite')));
});

test('an empty database is left for the installer', function (): void {
    $dir = scratch_dir();
    $pdo = open_sqlite($dir . '/policymaker.sqlite');
    same('empty', run_migrations($pdo, $dir)['status']);
});

test('a fresh install has the same policy columns as an upgraded one', function (): void {
    create_schema();
    $dir = scratch_dir();
    $upgraded = legacy_database($dir);
    run_migrations($upgraded, $dir);
    $columns = static fn (PDO $pdo): array => array_column($pdo->query('PRAGMA table_info(policies)')->fetchAll(), 'name');
    same($columns($upgraded), $columns(db()));
    same(2, schema_version(db()));
});

test('release and build are the published numbers', function (): void {
    same('2.1.0', APP_VERSION);
    same(3, APP_BUILD);
    same('2.1.0 (build 3)', app_version_label());
});
