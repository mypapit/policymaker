<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

/*
 * Database upgrades.
 *
 * PRAGMA user_version records the layout. Releases before 2.0.0 never set it,
 * so they read as 0. The upgrade only adds columns and tables: it never writes
 * to a policy's text, answers, status or dates.
 */
const SCHEMA_VERSION = 2;
const UPGRADE_RETRY_SECONDS = 300;

function schema_version(PDO $pdo): int
{
    return (int) $pdo->query('PRAGMA user_version')->fetchColumn();
}

function apply_schema_v2(PDO $pdo): void
{
    $statements = [
        "ALTER TABLE policies ADD COLUMN stores TEXT NOT NULL DEFAULT 'google_play'",
        'ALTER TABLE policies ADD COLUMN is_game INTEGER NOT NULL DEFAULT 0',
        'ALTER TABLE policies ADD COLUMN windows_identity TEXT',
        'ALTER TABLE policies ADD COLUMN answers_version INTEGER NOT NULL DEFAULT 1',
        'CREATE TABLE policy_revisions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            policy_id INTEGER NOT NULL,
            content TEXT NOT NULL,
            reason TEXT NOT NULL,
            created_by INTEGER,
            created_at TEXT NOT NULL,
            FOREIGN KEY (policy_id) REFERENCES policies(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
        )',
        'CREATE INDEX idx_policy_revisions_policy ON policy_revisions(policy_id, id)',
        'CREATE TABLE app_meta (key TEXT PRIMARY KEY, value TEXT NOT NULL)',
        // Before 2.0.0 only the installer created this table, so the login
        // lockout silently did nothing on every site that was upgraded.
        "CREATE TABLE IF NOT EXISTS login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ip TEXT NOT NULL DEFAULT '',
            username TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )",
        'CREATE INDEX IF NOT EXISTS idx_login_attempts_ip ON login_attempts(ip, created_at)',
        'CREATE INDEX IF NOT EXISTS idx_login_attempts_user ON login_attempts(username, created_at)',
        'PRAGMA user_version = 2',
    ];

    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }
}

function backup_database(PDO $pdo, string $dataDir): string
{
    $dir = $dataDir . '/backups';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create the backup folder.');
    }

    $path = $dir . '/policymaker-v' . schema_version($pdo) . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sqlite';
    $pdo->exec('VACUUM INTO ' . $pdo->quote($path));
    if (!is_file($path) || filesize($path) === 0) {
        throw new RuntimeException('The backup was not written.');
    }
    @chmod($path, 0600);

    return $path;
}

/*
 * Returns ['status' => empty|current|upgraded|failed, 'error' => string, 'backup' => ?string].
 */
function run_migrations(PDO $pdo, string $dataDir): array
{
    $result = static fn (string $status, string $error = '', ?string $backup = null): array => [
        'status' => $status,
        'error' => $error,
        'backup' => $backup,
    ];

    if (schema_version($pdo) >= SCHEMA_VERSION) {
        return $result('current');
    }

    $hasPolicies = "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'policies'";
    if ((int) $pdo->query($hasPolicies)->fetchColumn() === 0) {
        return $result('empty');
    }

    // Public pages trigger this too. Without a pause, a broken upgrade would
    // copy the whole database again for every visitor.
    $errorFile = $dataDir . '/upgrade-error.txt';
    if (is_file($errorFile) && time() - (int) filemtime($errorFile) < UPGRADE_RETRY_SECONDS) {
        return $result('failed', trim((string) file_get_contents($errorFile)));
    }

    $backup = null;
    $lock = @fopen($dataDir . '/upgrade.lock', 'c');

    try {
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock the data folder for the upgrade.');
        }

        // Another request may have finished while this one waited.
        if (schema_version($pdo) >= SCHEMA_VERSION) {
            return $result('current');
        }

        $backup = backup_database($pdo, $dataDir);

        $pdo->beginTransaction();
        apply_schema_v2($pdo);
        $meta = $pdo->prepare('INSERT INTO app_meta (key, value) VALUES (?, ?)');
        $meta->execute(['upgraded_at', date('Y-m-d H:i:s')]);
        $meta->execute(['upgrade_backup', basename($backup)]);
        $pdo->commit();
        @unlink($errorFile);

        return $result('upgraded', '', $backup);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Nothing was changed, so this copy would only be clutter.
        if ($backup !== null) {
            @unlink($backup);
        }
        error_log('PolicyMaker database upgrade failed: ' . $e->getMessage());
        @file_put_contents($errorFile, $e->getMessage());

        return $result('failed', $e->getMessage());
    } finally {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
