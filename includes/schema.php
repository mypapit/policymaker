<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/app.php';

function create_schema(): void
{
    $sql = [
        "CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            display_name TEXT NOT NULL,
            organization TEXT,
            email TEXT,
            website TEXT,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            last_login_at TEXT
        )",
        "CREATE TABLE IF NOT EXISTS policies (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            app_name TEXT NOT NULL,
            app_website TEXT,
            package_name TEXT,
            platform TEXT NOT NULL DEFAULT 'Android',
            developer_name TEXT,
            organization TEXT,
            contact_email TEXT,
            organization_website TEXT,
            style TEXT NOT NULL DEFAULT 'clean',
            status TEXT NOT NULL DEFAULT 'draft',
            content TEXT NOT NULL,
            answers_json TEXT NOT NULL,
            created_by INTEGER,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            activated_at TEXT,
            FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_policies_status ON policies(status)",
        "CREATE INDEX IF NOT EXISTS idx_policies_app_name ON policies(app_name)",
        "CREATE TABLE IF NOT EXISTS login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ip TEXT NOT NULL DEFAULT '',
            username TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_login_attempts_ip ON login_attempts(ip, created_at)",
        "CREATE INDEX IF NOT EXISTS idx_login_attempts_user ON login_attempts(username, created_at)",
    ];

    foreach ($sql as $statement) {
        db()->exec($statement);
    }

    if (schema_version(db()) < SCHEMA_VERSION) {
        apply_schema_v2(db());
    }
}

function login_throttle_window(): string
{
    return date('Y-m-d H:i:s', time() - (LOGIN_LOCKOUT_MINUTES * 60));
}

function record_login_failure(string $ip, string $username): void
{
    try {
        $stmt = db()->prepare('INSERT INTO login_attempts (ip, username, created_at) VALUES (:ip, :username, :created_at)');
        $stmt->execute([
            ':ip' => $ip,
            ':username' => $username,
            ':created_at' => now_sql(),
        ]);
    } catch (Throwable $e) {
        // Never let audit bookkeeping break the login path.
    }
}

function clear_login_failures(string $username): void
{
    try {
        $stmt = db()->prepare('DELETE FROM login_attempts WHERE username = :username');
        $stmt->execute([':username' => $username]);
    } catch (Throwable $e) {
        // Ignore.
    }
}

/*
 * Seconds the caller must wait, or 0 when allowed.
 * Counting both dimensions stops one attacker from spraying many usernames,
 * and stops a botnet from cheaply locking a single account out.
 */
function login_lockout_seconds(string $ip, string $username): int
{
    if (!table_exists('login_attempts')) {
        return 0;
    }

    $since = login_throttle_window();

    try {
        $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE username = :username AND created_at >= :since');
        $stmt->execute([':username' => $username, ':since' => $since]);
        $byUser = (int) $stmt->fetchColumn();

        $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = :ip AND created_at >= :since');
        $stmt->execute([':ip' => $ip, ':since' => $since]);
        $byIp = (int) $stmt->fetchColumn();

        if ($byUser < LOGIN_MAX_ATTEMPTS_PER_USER && $byIp < LOGIN_MAX_ATTEMPTS_PER_IP) {
            return 0;
        }

        $stmt = db()->prepare('SELECT MAX(created_at) FROM login_attempts WHERE (username = :username OR ip = :ip) AND created_at >= :since');
        $stmt->execute([':username' => $username, ':ip' => $ip, ':since' => $since]);
        $last = (string) $stmt->fetchColumn();

        if ($last === '') {
            return LOGIN_LOCKOUT_MINUTES * 60;
        }

        $unlockAt = strtotime($last) + (LOGIN_LOCKOUT_MINUTES * 60);

        return max(0, $unlockAt - time());
    } catch (Throwable $e) {
        return 0;
    }
}

function prune_login_attempts(): void
{
    try {
        $stmt = db()->prepare('DELETE FROM login_attempts WHERE created_at < :since');
        $stmt->execute([':since' => date('Y-m-d H:i:s', time() - 86400)]);
    } catch (Throwable $e) {
        // Ignore.
    }
}

function client_ip(): string
{
    // REMOTE_ADDR only. X-Forwarded-For is client-controlled and would let an
    // attacker reset their own counter by sending a new header value.
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}
