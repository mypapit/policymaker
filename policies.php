<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/wizard_form.php';

require_admin();
require_current_schema();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $policyId = (int) ($_POST['policy_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    if ($policyId > 0) {
        if ($action === 'activate') {
            $stmt = db()->prepare("UPDATE policies SET status = 'active', activated_at = :activated_at, updated_at = :updated_at WHERE id = :id");
            $stmt->execute([':activated_at' => now_sql(), ':updated_at' => now_sql(), ':id' => $policyId]);
            flash('success', 'Policy #' . $policyId . ' is now active.');
        } elseif ($action === 'deactivate') {
            $stmt = db()->prepare("UPDATE policies SET status = 'inactive', updated_at = :updated_at WHERE id = :id");
            $stmt->execute([':updated_at' => now_sql(), ':id' => $policyId]);
            flash('warning', 'Policy #' . $policyId . ' was deactivated.');
        } elseif ($action === 'delete') {
            $stmt = db()->prepare('DELETE FROM policies WHERE id = :id');
            $stmt->execute([':id' => $policyId]);
            flash('success', 'Policy #' . $policyId . ' was deleted.');
        }
    }

    redirect('policies.php');
}

$policies = db()->query('SELECT p.*, a.display_name AS creator_name FROM policies p LEFT JOIN admins a ON a.id = p.created_by ORDER BY p.updated_at DESC, p.id DESC')->fetchAll();

render_header('Privacy Policies', 'policies', newPolicy: true);
?>
<div class="card">
    <?php if (!$policies): ?>
        <div class="empty-state">
            <i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i>
            <p>No generated privacy policies yet.</p>
            <a href="wizard.php" class="btn btn-primary"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Start Wizard</a>
        </div>
    <?php else: ?>
        <div class="card-header list-tools">
            <div class="list-filter" data-filter hidden>
                <input class="form-control" type="search" placeholder="Search name, package or ID" aria-label="Search policies" data-filter-text>
                <select class="form-select" aria-label="Show status" data-filter-status>
                    <option value="">All statuses</option>
                    <option value="active">Active</option>
                    <option value="draft">Draft</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
            <a class="btn btn-outline-secondary" href="classify.php"><i class="fa-solid fa-tags" aria-hidden="true"></i> Classify Apps</a>
        </div>
        <table class="table stack-table">
            <thead>
                <tr>
                    <th>Application</th>
                    <th>Stores</th>
                    <th>Checklist</th>
                    <th>Status</th>
                    <th>Updated</th>
                    <th><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($policies as $policy): ?>
                    <?php
                    $id = (int) $policy['id'];
                    $isActive = $policy['status'] === 'active';
                    $package = (string) ($policy['package_name'] ?: $policy['windows_identity']);
                    $summary = audit_summary(audit_policy($policy));
                    ?>
                    <tr data-filter-row="<?= h($policy['app_name'] . ' ' . $policy['package_name'] . ' ' . $policy['windows_identity'] . ' #' . $id) ?>" data-status="<?= h($policy['status']) ?>">
                        <td>
                            <a class="row-title" href="policy_edit.php?id=<?= h($id) ?>"><?= h($policy['app_name']) ?></a>
                            <div class="row-note">#<?= h($id) ?><?= $package !== '' ? ' · ' . h($package) : '' ?> · <?= h(POLICY_STYLES[$policy['style']] ?? $policy['style']) ?> style</div>
                        </td>
                        <td data-label="Stores"><div class="store-list"><?= store_badges(store_keys((string) $policy['stores']), (int) $policy['is_game'] === 1) ?></div></td>
                        <td data-label="Checklist"><?= $summary === '' ? '<span class="text-success">All topics found</span>' : '<a class="needs-work" href="policy_edit.php?id=' . h($id) . '#checklist">' . h($summary) . '</a>' ?></td>
                        <td data-label="Status"><?= status_badge($policy['status']) ?></td>
                        <td data-label="Updated" class="text-nowrap"><?= time_tag((string) $policy['updated_at'], 'j M Y') ?></td>
                        <td class="row-actions">
                            <div>
                                <?php if ($isActive): ?>
                                    <a class="btn btn-sm btn-outline-secondary" href="view.php?policy_id=<?= h($id) ?>" target="_blank" rel="noopener noreferrer">View</a>
                                <?php endif; ?>
                                <a class="btn btn-sm btn-outline-primary" href="policy_edit.php?id=<?= h($id) ?>">Edit</a>
                                <details class="row-menu">
                                    <summary class="btn btn-sm btn-outline-secondary" aria-label="More actions for <?= h($policy['app_name']) ?>"><i class="fa-solid fa-ellipsis" aria-hidden="true"></i></summary>
                                    <div>
                                        <?php if ($isActive): ?>
                                            <button type="button" data-copy="<?= h(policy_public_url($id)) ?>"><i class="fa-solid fa-link" aria-hidden="true"></i> <span>Copy public address</span></button>
                                        <?php endif; ?>
                                        <form method="post" action="policies.php">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="policy_id" value="<?= h($id) ?>">
                                            <?php if ($isActive): ?>
                                                <button name="action" value="deactivate" type="submit"><i class="fa-solid fa-ban" aria-hidden="true"></i> Deactivate</button>
                                            <?php else: ?>
                                                <button name="action" value="activate" type="submit"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Activate</button>
                                            <?php endif; ?>
                                        </form>
                                        <form method="post" action="policies.php" data-confirm="Delete the privacy policy for <?= h($policy['app_name']) ?> permanently? This cannot be undone.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="policy_id" value="<?= h($id) ?>">
                                            <button class="is-danger" name="action" value="delete" type="submit"><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete</button>
                                        </form>
                                    </div>
                                </details>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="empty-state" data-filter-none hidden>No policies match.</p>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
