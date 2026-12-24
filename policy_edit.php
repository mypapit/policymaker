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

$admin = require_admin();
require_current_schema();

$policyId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$policy = fetch_policy(db(), $policyId);
if ($policy === null) {
    http_response_code(404);
    exit('Policy not found.');
}

$audit = audit_policy($policy);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $errors = update_policy_from_editor(db(), $policyId, $_POST, (int) $admin['id']);
    if (!$errors) {
        flash('success', 'Policy #' . $policyId . ' was updated.');
        redirect('policy_edit.php?id=' . $policyId);
    }

    // Show what was typed, so a refused save never loses work.
    foreach (['app_name', 'app_website', 'package_name', 'windows_identity', 'developer_name', 'organization', 'contact_email', 'organization_website', 'style', 'status', 'content'] as $key) {
        if (is_string($_POST[$key] ?? null)) {
            $policy[$key] = $_POST[$key];
        }
    }
    $typed = clean_answers($_POST);
    $policy['stores'] = implode(',', $typed['stores']);
    $policy['is_game'] = $typed['is_game'] === '1' ? 1 : 0;
}

render_header($policy['app_name'] . ' (#' . $policyId . ')', 'policies');
?>
<?php if ($errors): ?>
    <div class="alert alert-danger" role="alert">Nothing was saved. <?= h(implode(' ', $errors)) ?></div>
<?php endif; ?>
<form method="post" class="row g-4" data-unsaved>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= h($policyId) ?>">

    <div class="col-xl-8">
        <div class="card">
            <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <h2 class="h5 mb-0">Policy Content</h2>
                <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-sm btn-outline-secondary" href="wizard.php?id=<?= h($policyId) ?>"><i class="fa-solid fa-wand-magic-sparkles"></i> Open in Wizard</a>
                <a class="btn btn-sm btn-outline-secondary" href="revisions.php?id=<?= h($policyId) ?>"><i class="fa-solid fa-clock-rotate-left"></i> History</a>
                <?php if ($policy['status'] === 'active'): ?>
                    <a class="btn btn-sm btn-outline-secondary" href="view.php?policy_id=<?= h($policy['id']) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-eye"></i> Public View</a>
                <?php endif; ?>
                </div>
            </div>
            <div class="card-body">
                <label class="form-label" for="content">Policy text</label>
                <div class="form-text mt-0 mb-2" id="content-help">Start a line with <code>#</code> for the title, <code>##</code> for a section or <code>-</code> for a list item. Web and email addresses become links.</div>
                <textarea class="form-control font-monospace policy-text" id="content" name="content" rows="26" aria-describedby="content-help" required><?= h($policy['content']) ?></textarea>
            </div>
        </div>
        <div class="card mt-4">
            <div class="card-header">
                <h2 class="h5 mb-0">App Details</h2>
            </div>
            <div class="card-body row g-3">
                <div class="col-12">
                    <label class="form-label" for="app_name">Application name</label>
                    <input class="form-control" id="app_name" name="app_name" value="<?= h($policy['app_name']) ?>" required>
                </div>
                <div class="col-12">
                    <?= field_list(store_keys((string) $policy['stores']), 'stores', 'Published on', store_names()) ?>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="is_game" name="is_game" value="1"<?= (int) $policy['is_game'] === 1 ? ' checked' : '' ?>><label class="form-check-label" for="is_game">This is a game</label></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="windows_identity">Windows package identity</label>
                    <input class="form-control" id="windows_identity" name="windows_identity" value="<?= h($policy['windows_identity']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="package_name">Android package name</label>
                    <input class="form-control" id="package_name" name="package_name" value="<?= h($policy['package_name']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="app_website">Application website</label>
                    <input class="form-control" id="app_website" name="app_website" type="url" value="<?= h($policy['app_website']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="developer_name">Author name</label>
                    <input class="form-control" id="developer_name" name="developer_name" value="<?= h($policy['developer_name']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="organization">Organization</label>
                    <input class="form-control" id="organization" name="organization" value="<?= h($policy['organization']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="contact_email">Contact email</label>
                    <input class="form-control" id="contact_email" name="contact_email" type="email" value="<?= h($policy['contact_email']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="organization_website">Organization website</label>
                    <input class="form-control" id="organization_website" name="organization_website" type="url" value="<?= h($policy['organization_website']) ?>">
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header">
                <h2 class="h5 mb-0">Publication</h2>
            </div>
            <div class="card-body vstack gap-3">
                <div>
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <?php foreach (['draft' => 'Draft', 'active' => 'Active', 'inactive' => 'Inactive'] as $key => $label): ?>
                            <option value="<?= h($key) ?>" <?= $policy['status'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="style">Display style</label>
                    <select class="form-select" id="style" name="style">
                        <?php foreach (POLICY_STYLES as $key => $label): ?>
                            <option value="<?= h($key) ?>" <?= $policy['style'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <div class="form-label">Public address</div>
                    <?php if ($policy['status'] === 'active'): ?>
                        <a class="text-break" href="view.php?policy_id=<?= h($policy['id']) ?>" target="_blank" rel="noopener noreferrer"><?= h(policy_public_url((int) $policy['id'])) ?></a>
                        <button class="btn btn-sm btn-outline-secondary mt-2" type="button" data-copy="<?= h(policy_public_url((int) $policy['id'])) ?>"><i class="fa-solid fa-link" aria-hidden="true"></i> <span>Copy address</span></button>
                    <?php else: ?>
                        <span class="text-secondary">Activate this policy to publish it.</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card mb-4" id="checklist">
            <div class="card-header">
                <h2 class="h5 mb-0">Store Checklist</h2>
            </div>
            <div class="card-body">
                <p class="small text-secondary">A keyword search of the saved text. It can miss topics worded differently. Inserted sections are drafts: check that they are true, then save.</p>
                <?= audit_list($audit, $policy) ?>
            </div>
        </div>
    </div>
    <div class="col-12 save-bar">
        <div>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Policy</button>
            <span class="text-secondary" role="status" data-unsaved-note></span>
        </div>
    </div>
</form>
<?php render_footer(); ?>
