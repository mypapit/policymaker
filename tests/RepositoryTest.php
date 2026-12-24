<?php
declare(strict_types=1);

@include_once dirname(__DIR__) . '/includes/policy_repository.php';

function upgraded_database(): PDO
{
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    run_migrations($pdo, $dir);

    return $pdo;
}

function policy_row(PDO $pdo, int $id): array
{
    return $pdo->query('SELECT * FROM policies WHERE id = ' . $id)->fetch();
}

function revision_rows(PDO $pdo, int $id): array
{
    return $pdo->query('SELECT * FROM policy_revisions WHERE policy_id = ' . $id . ' ORDER BY id')->fetchAll();
}

test('creating a policy stores its stores, game label and answers', function (): void {
    $pdo = upgraded_database();
    $a = clean_answers(answers(['stores' => ['google_play', 'microsoft_store'], 'is_game' => '1', 'windows_identity' => 'Test.Racer']));
    $id = create_policy($pdo, $a, 'formal', 'active', 1);
    $row = policy_row($pdo, $id);
    same('google_play,microsoft_store', $row['stores']);
    same('Android, Windows', $row['platform']);
    same(1, $row['is_game']);
    same('Test.Racer', $row['windows_identity']);
    same(2, $row['answers_version']);
    same('active', $row['status']);
    check($row['activated_at'] !== null, 'activated_at');
    same(generate_policy_content($a), $row['content']);
    same($a, policy_answers($row));
});

test('replacing text keeps the old text and the publication state', function (): void {
    $pdo = upgraded_database();
    $before = policy_row($pdo, 1);
    $a = clean_answers(answers(['app_name' => 'Old Notes']));
    same(true, replace_policy_from_answers($pdo, 1, $a, sha1($before['content']), 1));
    $after = policy_row($pdo, 1);
    same(generate_policy_content($a), $after['content']);
    same([$before['status'], $before['style'], $before['created_at'], $before['activated_at']], [$after['status'], $after['style'], $after['created_at'], $after['activated_at']]);
    same($before['content'], revision_rows($pdo, 1)[0]['content']);
});

test('replacing is refused when the text changed after the preview', function (): void {
    $pdo = upgraded_database();
    $seen = sha1(policy_row($pdo, 1)['content']);
    $pdo->exec("UPDATE policies SET content = 'edited in another tab' WHERE id = 1");
    same(false, replace_policy_from_answers($pdo, 1, clean_answers(answers()), $seen, 1));
    same('edited in another tab', policy_row($pdo, 1)['content']);
    same([], revision_rows($pdo, 1));
});

function editor_input(array $row, array $override = []): array
{
    return array_merge([
        'app_name' => $row['app_name'], 'app_website' => '', 'package_name' => $row['package_name'], 'windows_identity' => '',
        'developer_name' => $row['developer_name'], 'organization' => '', 'contact_email' => $row['contact_email'], 'organization_website' => '',
        'style' => $row['style'], 'status' => $row['status'], 'stores' => ['google_play'], 'content' => $row['content'],
    ], $override);
}

test('editor keeps the replaced text as a revision', function (): void {
    $pdo = upgraded_database();
    $row = policy_row($pdo, 1);
    update_policy_from_editor($pdo, 1, editor_input($row, ['content' => "New\r\ntext", 'is_game' => '1']), 1);
    same("New\ntext", policy_row($pdo, 1)['content']);
    same(1, policy_row($pdo, 1)['is_game']);
    same($row['content'], revision_rows($pdo, 1)[0]['content']);
});

test('saving the same text with browser line endings changes nothing in it', function (): void {
    $pdo = upgraded_database();
    foreach ([1, 2] as $id) {
        $row = policy_row($pdo, $id);
        $sent = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $row['content']));
        update_policy_from_editor($pdo, $id, editor_input($row, ['content' => $sent]), 1);
        same($row['content'], policy_row($pdo, $id)['content']);
        same([], revision_rows($pdo, $id));
    }
});

test('editor rejects a policy with no store, no name or no text', function (): void {
    $pdo = upgraded_database();
    $row = policy_row($pdo, 1);
    foreach ([['stores' => []], ['app_name' => ' '], ['content' => " \n"]] as $bad) {
        check(update_policy_from_editor($pdo, 1, editor_input($row, $bad), 1) !== [], json_encode($bad));
    }
    same($row, policy_row($pdo, 1));
});

test('restoring a revision keeps the current text too', function (): void {
    $pdo = upgraded_database();
    $row = policy_row($pdo, 1);
    update_policy_from_editor($pdo, 1, editor_input($row, ['content' => 'Second']), 1);
    same(true, restore_revision($pdo, 1, (int) revision_rows($pdo, 1)[0]['id'], 1));
    same($row['content'], policy_row($pdo, 1)['content']);
    same('Second', revision_rows($pdo, 1)[1]['content']);
});

test('a revision cannot be restored into another policy', function (): void {
    $pdo = upgraded_database();
    update_policy_from_editor($pdo, 1, editor_input(policy_row($pdo, 1), ['content' => 'Second']), 1);
    $other = policy_row($pdo, 2);
    same(false, restore_revision($pdo, 2, (int) revision_rows($pdo, 1)[0]['id'], 1));
    same($other, policy_row($pdo, 2));
});

test('classifying changes labels only, not text or dates', function (): void {
    $pdo = upgraded_database();
    $before = policy_row($pdo, 1);
    same([], classify_policies($pdo, [1 => ['stores' => ['microsoft_store'], 'is_game' => '1'], 2 => ['stores' => ['google_play']]]));
    $after = policy_row($pdo, 1);
    same(['microsoft_store', 1, 'Windows'], [$after['stores'], $after['is_game'], $after['platform']]);
    foreach (['content', 'updated_at', 'status', 'answers_json', 'app_name'] as $key) {
        same($before[$key], $after[$key], $key);
    }
});

test('classifying saves nothing when one policy has no store', function (): void {
    $pdo = upgraded_database();
    check(classify_policies($pdo, [1 => ['stores' => ['microsoft_store']], 2 => []]) !== [], 'error expected');
    same('google_play', policy_row($pdo, 1)['stores']);
});

test('deleting a policy removes its revisions', function (): void {
    $pdo = upgraded_database();
    update_policy_from_editor($pdo, 1, editor_input(policy_row($pdo, 1), ['content' => 'Second']), 1);
    $pdo->exec('DELETE FROM policies WHERE id = 1');
    same([], revision_rows($pdo, 1));
});
