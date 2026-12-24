<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$admin = require_admin();

$totalPolicies = (int) db()->query('SELECT COUNT(*) FROM policies')->fetchColumn();
$activePolicies = (int) db()->query("SELECT COUNT(*) FROM policies WHERE status = 'active'")->fetchColumn();
$draftPolicies = (int) db()->query("SELECT COUNT(*) FROM policies WHERE status = 'draft'")->fetchColumn();
$adminCount = (int) db()->query('SELECT COUNT(*) FROM admins WHERE is_active = 1')->fetchColumn();

$recent = db()->query('SELECT id, app_name, status, updated_at, style FROM policies ORDER BY updated_at DESC, id DESC LIMIT 8')->fetchAll();

$dataExposed = data_dir_exposed();

render_header('Dashboard', 'dashboard', newPolicy: true);
?>
<?php if ($dataExposed): ?>
    <div class="alert alert-danger">
        <h2 class="h6"><i class="fa-solid fa-triangle-exclamation"></i> The data directory is inside the web root.</h2>
        <p class="mb-2">PolicyMaker keeps the SQLite database and session files in <code><?= h(DATA_DIR) ?></code>, which is reachable from the web. Anyone who can guess the file name can download the database and with it every administrator password hash and every policy.</p>
        <p class="mb-0">Either confirm that <code>.htaccess</code> or the Nginx <code>deny</code> rules from <code>nginx-policy-rewrite.sample</code> are active, or move the directory outside the document root by setting <code>POLICYMAKER_DATA_DIR</code> in your server or PHP-FPM environment.</p>
    </div>
<?php endif; ?>
<dl class="stats">
    <?php foreach (['Policies' => $totalPolicies, 'Active' => $activePolicies, 'Drafts' => $draftPolicies, 'Administrators' => $adminCount] as $label => $count): ?>
        <div><dt><?= h($label) ?></dt><dd><?= h($count) ?></dd></div>
    <?php endforeach; ?>
</dl>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0">Recently updated</h2>
                <a href="policies.php">See all policies</a>
            </div>
            <?php if (!$recent): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i>
                    <p>No policies yet. Choose the stores, answer the questions, and preview the policy before you publish it.</p>
                    <a class="btn btn-primary" href="wizard.php"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Start Wizard</a>
                </div>
            <?php else: ?>
                <table class="table stack-table">
                    <thead><tr><th>Application</th><th>Status</th><th>Updated</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                        <?php foreach ($recent as $policy): ?>
                            <tr>
                                <td><a class="row-title" href="policy_edit.php?id=<?= h($policy['id']) ?>"><?= h($policy['app_name']) ?></a><div class="row-note">#<?= h($policy['id']) ?></div></td>
                                <td data-label="Status"><?= status_badge($policy['status']) ?></td>
                                <td data-label="Updated" class="text-nowrap"><?= time_tag((string) $policy['updated_at']) ?></td>
                                <td class="row-actions">
                                    <div>
                                        <?php if ($policy['status'] === 'active'): ?>
                                            <a class="btn btn-sm btn-outline-secondary" href="view.php?policy_id=<?= h($policy['id']) ?>" target="_blank" rel="noopener noreferrer">View</a>
                                        <?php endif; ?>
                                        <a class="btn btn-sm btn-outline-primary" href="policy_edit.php?id=<?= h($policy['id']) ?>">Edit</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h5">About This Installation</h2>
                <dl class="facts">
                    <dt>Release</dt><dd><?= h(app_version_label()) ?></dd>
                    <dt>Database version</dt><dd><?= h(schema_version(db())) ?></dd>
                    <dt>PHP version</dt><dd><?= h(PHP_VERSION) ?></dd>
                    <?php if (app_meta('upgraded_at') !== ''): ?>
                        <dt>Database upgraded</dt><dd><?= time_tag(app_meta('upgraded_at')) ?></dd>
                        <dt>Backup made before the upgrade</dt><dd>backups/<?= h(app_meta('upgrade_backup')) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
        <div class="card">
            <div class="card-body">
                <h2 class="h5">Credits and License</h2>
                <p class="mb-2">PolicyMaker. Copyright &copy; 2026 Mohammad Hafiz bin Ismail.</p>
                <p class="mb-2">Licensed under the Simple 2-Clause BSD license.</p>
                <p class="mb-0">mypapit@gmail.com<br><a href="https://github.com/mypapit/policymaker" target="_blank" rel="noopener">GitHub repository</a></p>
            </div>
        </div>
    </div>
</div>
<?php render_footer(); ?>
