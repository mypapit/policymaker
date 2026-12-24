<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/policy_repository.php';
require_once __DIR__ . '/includes/wizard_form.php';

require_admin();
require_current_schema();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $choices = is_array($_POST['policies'] ?? null) ? $_POST['policies'] : [];
    $errors = classify_policies(db(), $choices);
    if ($errors) {
        flash('danger', implode(' ', $errors));
        redirect('classify.php');
    }
    flash('success', 'Store and game labels were saved. No policy text was changed.');
    redirect('policies.php');
}

$policies = db()->query('SELECT id, app_name, package_name, windows_identity, stores, is_game FROM policies ORDER BY id')->fetchAll();

render_header('Classify Apps', 'policies');
?>
<form method="post" class="card">
    <div class="card-body">
        <p class="text-secondary">Set where each app is published and whether it is a game. This changes the checklist and the data search engines read. It does not change policy text or dates.</p>
        <?= csrf_field() ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead><tr><th>Policy</th><th>Stores</th><th>Game</th></tr></thead>
                <tbody>
                    <?php foreach ($policies as $policy): ?>
                        <?php $prefix = 'policies[' . (int) $policy['id'] . ']'; ?>
                        <tr>
                            <td><div class="fw-semibold">#<?= h($policy['id']) ?> <?= h($policy['app_name']) ?></div><div class="small text-secondary"><?= h($policy['package_name'] ?: $policy['windows_identity']) ?></div></td>
                            <td><?= field_list(store_keys((string) $policy['stores']), 'stores', 'Stores for ' . $policy['app_name'], store_names(), $prefix) ?></td>
                            <td><div class="form-check"><input class="form-check-input" type="checkbox" id="game_<?= h($policy['id']) ?>" name="<?= h($prefix) ?>[is_game]" value="1"<?= (int) $policy['is_game'] === 1 ? ' checked' : '' ?>><label class="form-check-label" for="game_<?= h($policy['id']) ?>">Game</label></div></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save Labels</button>
    </div>
</form>
<?php render_footer(); ?>
