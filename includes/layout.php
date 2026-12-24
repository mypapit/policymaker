<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/app.php';

function nav_link(string $href, string $label, string $icon, string $active, string $key): string
{
    $current = $active === $key ? ' active" aria-current="page' : '';
    return '<a class="nav-link' . $current . '" href="' . h($href) . '"><i class="fa-solid ' . h($icon) . '" aria-hidden="true"></i><span>' . h($label) . '</span></a>';
}

/* Pages that need the 2.0.0 tables stay closed while the upgrade is failing. */
function require_current_schema(): void
{
    if (migration_status()['status'] === 'failed') {
        redirect('index.php');
    }
}

function render_header(string $title, string $active = '', bool $public = false, bool $newPolicy = false): void
{
    $admin = current_admin();
    $bodyClass = $public ? 'public-page' : 'admin-page';
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="generator" content="<?= h(APP_TITLE) ?>">
    <title><?= h($title) ?> - <?= h(APP_TITLE) ?></title>
    <base href="<?= h(app_base_url()) ?>/">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet" integrity="sha384-PPIZEGYM1v8zp5Py7UjFb79S58UeqCL9pYVnVPURKEqvioPROaVAJKKLzvH2rDnI" crossorigin="anonymous">
    <link href="<?= h(asset_url('assets/style.css')) ?>" rel="stylesheet">
    <link href="assets/icon.svg" rel="icon" type="image/svg+xml">
</head>
<body class="<?= h($bodyClass) ?>">
<?php if ($admin && !$public): ?>
    <?php /* <base> would send a bare "#main" to the home page. */ ?>
    <a class="skip-link" href="<?= h('/' . ltrim((string) ($_SERVER['REQUEST_URI'] ?? ''), '/')) ?>#main">Skip to content</a>
    <div class="app-shell">
        <aside class="sidebar">
            <a href="index.php" class="brand">
                <span class="brand-mark"><i class="fa-solid fa-shield-halved"></i></span>
                <span><?= h(APP_TITLE) ?></span>
            </a>
            <nav class="sidebar-nav" aria-label="Main">
                <?= nav_link('index.php', 'Dashboard', 'fa-gauge-high', $active, 'dashboard') ?>
                <?= nav_link('wizard.php', 'Wizard', 'fa-wand-magic-sparkles', $active, 'wizard') ?>
                <?= nav_link('policies.php', 'Policies', 'fa-file-shield', $active, 'policies') ?>
                <?= nav_link('admins.php', 'Admins', 'fa-user-gear', $active, 'admins') ?>
            </nav>
            <div class="sidebar-footer">
                <div class="sidebar-user">
                    <span>Signed in as</span>
                    <strong><?= h($admin['display_name']) ?></strong>
                </div>
                <a href="logout.php" class="btn btn-sm btn-outline-light"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i> Log out</a>
                <div class="sidebar-version"><?= h(APP_TITLE) ?> <?= h(app_version_label()) ?></div>
            </div>
        </aside>
        <main class="main-panel" id="main" tabindex="-1">
            <div class="topbar">
                <h1><?= h($title) ?></h1>
                <?php if ($newPolicy): ?>
                    <a class="btn btn-primary" href="wizard.php"><i class="fa-solid fa-plus" aria-hidden="true"></i> New Policy</a>
                <?php endif; ?>
            </div>
            <?php if (migration_status()['status'] === 'failed'): ?>
                <div class="alert alert-danger" role="alert">
                    <strong>The database upgrade failed.</strong> Nothing was changed, and public policies are still available. Creating and editing policies is paused until it succeeds.
                    <div class="small mt-1"><?= h(migration_status()['error']) ?></div>
                </div>
            <?php endif; ?>
            <?php foreach (pull_flash_messages() as $message): ?>
                <div class="alert alert-<?= h($message['type']) ?> alert-dismissible fade show" role="alert">
                    <?= h($message['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endforeach; ?>
<?php else: ?>
    <main class="<?= $public ? 'public-main' : 'auth-main' ?>">
<?php endif; ?>
    <?php
}

function render_footer(bool $public = false): void
{
    $admin = current_admin();
    ?>
        <footer class="<?= ($admin && !$public) ? 'app-footer' : 'public-footer' ?>">
            <span>Attributed to <?= h(APP_ATTRIBUTION) ?></span>
        </footer>
<?php if ($admin && !$public): ?>
        </main>
    </div>
<?php else: ?>
    </main>
<?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
    <script src="<?= h(asset_url('assets/app.js')) ?>"></script>
</body>
</html>
    <?php
}
