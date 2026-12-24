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

$admin = require_admin();
require_current_schema();

$policyId = (int) ($_GET['id'] ?? 0);
$policy = fetch_policy(db(), $policyId);
if ($policy === null) {
    http_response_code(404);
    exit('Policy not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (restore_revision(db(), $policyId, (int) ($_POST['revision_id'] ?? 0), (int) $admin['id'])) {
        flash('success', 'The earlier text was restored. The text it replaced is kept here too.');
        redirect('policy_edit.php?id=' . $policyId);
    }
    flash('danger', 'That version was not found.');
    redirect('revisions.php?id=' . $policyId);
}

$revisions = policy_revisions(db(), $policyId);

render_header('History of Policy #' . $policyId, 'policies');
?>
<p><a href="policy_edit.php?id=<?= h($policyId) ?>"><i class="fa-solid fa-arrow-left"></i> Back to <?= h($policy['app_name']) ?></a></p>
<?php if (!$revisions): ?>
    <div class="card"><div class="card-body text-secondary">No earlier versions yet. One is kept each time the text changes.</div></div>
<?php endif; ?>
<?php foreach ($revisions as $revision): ?>
    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <div><strong><?= h($revision['reason']) ?></strong> <span class="text-secondary small"><?= time_tag((string) $revision['created_at']) ?><?= $revision['author'] ? ' by ' . h($revision['author']) : '' ?></span></div>
            <form method="post" data-confirm="Restore this text? It becomes the policy text straight away.">
                <?= csrf_field() ?>
                <input type="hidden" name="revision_id" value="<?= h($revision['id']) ?>">
                <button class="btn btn-sm btn-outline-primary" type="submit"><i class="fa-solid fa-rotate-left"></i> Restore this text</button>
            </form>
        </div>
        <div class="card-body"><details><summary>Text that was replaced</summary><pre class="policy-compare mt-3"><?= h($revision['content']) ?></pre></details></div>
    </div>
<?php endforeach; ?>
<?php render_footer(); ?>
