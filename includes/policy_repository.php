<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);


require_once __DIR__ . '/policy_builder.php';

/* Every change to a saved policy goes through here, so the text it replaces is always kept. */

function platform_value(array $stores): string
{
    return implode(', ', array_map(static fn (string $key): string => STORES[$key]['platform'], $stores));
}

function answers_columns(array $a): array
{
    return [
        ':app_name' => $a['app_name'],
        ':app_website' => $a['app_website'],
        ':package_name' => $a['package_name'],
        ':windows_identity' => $a['windows_identity'],
        ':platform' => platform_value($a['stores']),
        ':stores' => implode(',', $a['stores']),
        ':is_game' => $a['is_game'] === '1' ? 1 : 0,
        ':developer_name' => $a['developer_name'],
        ':organization' => $a['organization'],
        ':contact_email' => $a['contact_email'],
        ':organization_website' => $a['organization_website'],
    ];
}

const DETAIL_COLUMNS = 'app_name = :app_name, app_website = :app_website, package_name = :package_name, windows_identity = :windows_identity, platform = :platform, stores = :stores, is_game = :is_game, developer_name = :developer_name, organization = :organization, contact_email = :contact_email, organization_website = :organization_website';

function answers_to_json(array $a): string
{
    return json_encode($a, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
}

function fetch_policy(PDO $pdo, int $policyId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM policies WHERE id = :id');
    $stmt->execute([':id' => $policyId]);

    return $stmt->fetch() ?: null;
}

/* Run $work so that either all of it is saved or none of it. */
function in_transaction(PDO $pdo, callable $work): mixed
{
    // IMMEDIATE takes the write lock before reading, so a check made inside
    // $work still holds when $work writes.
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $result = $work();
        $pdo->exec('COMMIT');

        return $result;
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function keep_revision(PDO $pdo, array $policy, string $reason, int $adminId): void
{
    $stmt = $pdo->prepare('INSERT INTO policy_revisions (policy_id, content, reason, created_by, created_at) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$policy['id'], $policy['content'], $reason, $adminId, now_sql()]);
}

function create_policy(PDO $pdo, array $a, string $style, string $status, int $adminId): int
{
    $now = now_sql();
    $stmt = $pdo->prepare('INSERT INTO policies (app_name, app_website, package_name, windows_identity, platform, stores, is_game, developer_name, organization, contact_email, organization_website, style, status, content, answers_json, answers_version, created_by, created_at, updated_at, activated_at) VALUES (:app_name, :app_website, :package_name, :windows_identity, :platform, :stores, :is_game, :developer_name, :organization, :contact_email, :organization_website, :style, :status, :content, :answers_json, :answers_version, :created_by, :now, :now2, :activated_at)');
    $stmt->execute(answers_columns($a) + [
        ':style' => $style,
        ':status' => $status,
        ':content' => generate_policy_content($a),
        ':answers_json' => answers_to_json($a),
        ':answers_version' => ANSWERS_VERSION,
        ':created_by' => $adminId,
        ':now' => $now,
        ':now2' => $now,
        ':activated_at' => $status === 'active' ? $now : null,
    ]);

    return (int) $pdo->lastInsertId();
}

/* False when the text is no longer the text the administrator previewed. */
function replace_policy_from_answers(PDO $pdo, int $policyId, array $a, string $previewedHash, int $adminId): bool
{
    return in_transaction($pdo, static function () use ($pdo, $policyId, $a, $previewedHash, $adminId): bool {
        $policy = fetch_policy($pdo, $policyId);
        if ($policy === null || !hash_equals(sha1((string) $policy['content']), $previewedHash)) {
            return false;
        }

        $content = generate_policy_content($a);
        if ($content !== $policy['content']) {
            keep_revision($pdo, $policy, 'Replaced from the wizard', $adminId);
        }
        $stmt = $pdo->prepare('UPDATE policies SET ' . DETAIL_COLUMNS . ', content = :content, answers_json = :answers_json, answers_version = :answers_version, updated_at = :updated_at WHERE id = :id');
        $stmt->execute(answers_columns($a) + [
            ':content' => $content,
            ':answers_json' => answers_to_json($a),
            ':answers_version' => ANSWERS_VERSION,
            ':updated_at' => now_sql(),
            ':id' => $policyId,
        ]);

        return true;
    });
}

/* Returns a list of problems. Nothing is saved unless it is empty. */
function update_policy_from_editor(PDO $pdo, int $policyId, array $input, int $adminId): array
{
    $a = clean_answers($input);
    $content = str_replace(["\r\n", "\r"], "\n", is_string($input['content'] ?? null) ? $input['content'] : '');

    $errors = [];
    if ($a['app_name'] === '') {
        $errors[] = 'Application name is required.';
    }
    if (!$a['stores']) {
        $errors[] = 'Choose at least one store.';
    }
    if (trim($content) === '') {
        $errors[] = 'The policy text cannot be empty.';
    }
    if ($errors) {
        return $errors;
    }

    return in_transaction($pdo, static function () use ($pdo, $policyId, $input, $a, $content, $adminId): array {
        $policy = fetch_policy($pdo, $policyId);
        if ($policy === null) {
            return ['Policy not found.'];
        }

        // Browsers send CRLF for every line break. That alone is not an edit.
        if ($content === str_replace(["\r\n", "\r"], "\n", (string) $policy['content'])) {
            $content = $policy['content'];
        } else {
            keep_revision($pdo, $policy, 'Edited by hand', $adminId);
        }

        $style = array_key_exists((string) ($input['style'] ?? ''), POLICY_STYLES) ? $input['style'] : 'clean';
        $status = in_array($input['status'] ?? '', ['draft', 'active', 'inactive'], true) ? $input['status'] : 'draft';
        $now = now_sql();

        $stmt = $pdo->prepare('UPDATE policies SET ' . DETAIL_COLUMNS . ', style = :style, status = :status, content = :content, updated_at = :updated_at, activated_at = :activated_at WHERE id = :id');
        $stmt->execute(answers_columns($a) + [
            ':style' => $style,
            ':status' => $status,
            ':content' => $content,
            ':updated_at' => $now,
            ':activated_at' => $status === 'active' && empty($policy['activated_at']) ? $now : $policy['activated_at'],
            ':id' => $policyId,
        ]);

        return [];
    });
}

function policy_revisions(PDO $pdo, int $policyId): array
{
    $stmt = $pdo->prepare('SELECT r.*, a.display_name AS author FROM policy_revisions r LEFT JOIN admins a ON a.id = r.created_by WHERE r.policy_id = :id ORDER BY r.id DESC');
    $stmt->execute([':id' => $policyId]);

    return $stmt->fetchAll();
}

function restore_revision(PDO $pdo, int $policyId, int $revisionId, int $adminId): bool
{
    return in_transaction($pdo, static function () use ($pdo, $policyId, $revisionId, $adminId): bool {
        $stmt = $pdo->prepare('SELECT content FROM policy_revisions WHERE id = :id AND policy_id = :policy_id');
        $stmt->execute([':id' => $revisionId, ':policy_id' => $policyId]);
        $content = $stmt->fetchColumn();
        $policy = fetch_policy($pdo, $policyId);
        if ($content === false || $policy === null) {
            return false;
        }

        keep_revision($pdo, $policy, 'Before restoring an earlier version', $adminId);
        $update = $pdo->prepare('UPDATE policies SET content = :content, updated_at = :updated_at WHERE id = :id');
        $update->execute([':content' => $content, ':updated_at' => now_sql(), ':id' => $policyId]);

        return true;
    });
}

/*
 * Set store and game labels for many policies at once. updated_at is shown to
 * the public as the policy's date, so a label change leaves it alone.
 */
function classify_policies(PDO $pdo, array $choices): array
{
    $rows = [];
    foreach ($choices as $id => $choice) {
        $a = clean_answers(is_array($choice) ? $choice : []);
        if (!$a['stores']) {
            return ['Choose at least one store for policy #' . (int) $id . '. Nothing was saved.'];
        }
        $rows[] = [platform_value($a['stores']), implode(',', $a['stores']), $a['is_game'] === '1' ? 1 : 0, (int) $id];
    }

    in_transaction($pdo, static function () use ($pdo, $rows): void {
        $stmt = $pdo->prepare('UPDATE policies SET platform = ?, stores = ?, is_game = ? WHERE id = ?');
        foreach ($rows as $row) {
            $stmt->execute($row);
        }
    });

    return [];
}
