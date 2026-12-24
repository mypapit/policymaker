<?php
declare(strict_types=1);

/* Invented data in the exact layout that releases before 2.0.0 created. */

function open_sqlite(string $path): PDO
{
    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    return $pdo;
}

function legacy_database(string $dir): PDO
{
    $pdo = open_sqlite($dir . '/policymaker.sqlite');
    $pdo->exec("CREATE TABLE admins (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, display_name TEXT NOT NULL, organization TEXT, email TEXT, website TEXT, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, last_login_at TEXT)");
    $pdo->exec("CREATE TABLE policies (id INTEGER PRIMARY KEY AUTOINCREMENT, app_name TEXT NOT NULL, app_website TEXT, package_name TEXT, platform TEXT NOT NULL DEFAULT 'Android', developer_name TEXT, organization TEXT, contact_email TEXT, organization_website TEXT, style TEXT NOT NULL DEFAULT 'clean', status TEXT NOT NULL DEFAULT 'draft', content TEXT NOT NULL, answers_json TEXT NOT NULL, created_by INTEGER, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, activated_at TEXT, FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL)");
    $pdo->exec('CREATE TABLE pm_throttle (key TEXT PRIMARY KEY, failures INTEGER NOT NULL DEFAULT 0)');

    $pdo->prepare("INSERT INTO admins (username, password_hash, display_name, email, created_at, updated_at) VALUES ('admin', ?, 'Test Admin', 'admin@example.test', '2026-01-01 00:00:00', '2026-01-01 00:00:00')")
        ->execute([password_hash('correct horse battery', PASSWORD_BCRYPT, ['cost' => 4])]);

    $insert = $pdo->prepare("INSERT INTO policies (id, app_name, package_name, developer_name, contact_email, style, status, content, answers_json, created_by, created_at, updated_at, activated_at) VALUES (?, ?, ?, 'Test Dev', 'dev@example.test', ?, ?, ?, ?, 1, '2026-02-01 10:00:00', '2026-02-02 11:00:00', '2026-02-02 11:00:00')");
    $insert->execute([1, 'Old Notes', 'test.example.notes', 'formal', 'active', "# Privacy Policy for Old Notes\n\nEffective date: 2026-02-01\n\n## Introduction\n\nTest Dev operates Old Notes for Android.\n\n## Information We Collect\n\nNothing.\n\n## Contact Us\n\n- Email: dev@example.test\n", '{"app_name":"Old Notes","children_privacy_mode":"offline_no_collection","service_provider_mode":"no_section","data_retention_mode":"no_section","effective_date":"2026-02-01"}']);
    $insert->execute([2, "Kids' <Paint>", 'Example.Paint', 'clean', 'active', "# Privacy Policy for Kids' <Paint>\r\n\r\nHand edited \u{2014} text.\r\n", '{"app_name":"Kids","camera_microphone":"1","camera_microphone_purpose":"To take photos","children_privacy_mode":"directed_with_consent"}']);
    $insert->execute([9, 'Deleted later', '', 'clean', 'draft', 'x', '{}']);
    $pdo->exec('DELETE FROM policies WHERE id = 9');

    return $pdo;
}

function answers(array $override = []): array
{
    return array_merge([
        'app_name' => 'Example Racer',
        'stores' => ['google_play'],
        'package_name' => 'test.example.racer',
        'effective_date' => '2026-05-01',
        'developer_name' => 'Test Dev',
        'contact_email' => 'dev@example.test',
        'data_mode' => 'none',
        'audience' => 'not_directed',
        'data_retention_mode' => 'only_as_needed',
    ], $override);
}
