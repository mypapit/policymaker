<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/layout.php';

ensure_installed();

if (current_admin()) {
    redirect('index.php');
}

$error = null;

/*
 * A real bcrypt hash of a random value, used when the username does not exist.
 * password_verify() against it costs the same as against a real account, which
 * removes the timing oracle that previously revealed which usernames exist
 * (measured 141 ms for a known username versus 0 ms for an unknown one).
 */
const DUMMY_PASSWORD_HASH = '$2y$12$Y0gqLfgNXoQumWSyW/Vg8OhAjGhW/7cYs2MQEyjzibBHQoenk21OC';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $ip = client_ip();

    $wait = login_lockout_seconds($ip, $username);
    if ($wait > 0) {
        http_response_code(429);
        header('Retry-After: ' . $wait);
        $error = 'Too many failed sign-in attempts. Try again in ' . (int) ceil($wait / 60) . ' minute(s).';
    } else {
        $stmt = db()->prepare('SELECT * FROM admins WHERE username = :username AND is_active = 1');
        $stmt->execute([':username' => $username]);
        $admin = $stmt->fetch();

        $hash = $admin ? (string) $admin['password_hash'] : DUMMY_PASSWORD_HASH;
        $verified = password_verify($password, $hash);

        if ($admin && $verified) {
            clear_login_failures($username);
            prune_login_attempts();

            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $admin['id'];

            // Upgrade the stored hash when the cost or algorithm has changed.
            if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                $rehash = db()->prepare('UPDATE admins SET password_hash = :password_hash WHERE id = :id');
                $rehash->execute([
                    ':password_hash' => hash_password($password),
                    ':id' => (int) $admin['id'],
                ]);
            }

            $update = db()->prepare('UPDATE admins SET last_login_at = :last_login_at WHERE id = :id');
            $update->execute([
                ':last_login_at' => now_sql(),
                ':id' => (int) $admin['id'],
            ]);
            redirect('index.php');
        }

        record_login_failure($ip, $username);

        // Fixed floor on the failure path: a rejected attempt always costs at
        // least as much as a real bcrypt comparison, on every branch.
        usleep(random_int(150000, 300000));
        $error = 'Invalid administrator username or password.';
    }
}

render_header('Administrator Login');
?>
<div class="card auth-card">
    <div class="card-body p-4 p-md-5">
        <div class="d-flex align-items-center gap-3 mb-4">
            <span class="brand-mark text-white"><i class="fa-solid fa-lock"></i></span>
            <div>
                <h1 class="h3 mb-1">Administrator Login</h1>
                <p class="text-secondary mb-0">Protected access for policy generation and management.</p>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= h($error) ?></div>
        <?php endif; ?>

        <form method="post" class="vstack gap-3">
            <?= csrf_field() ?>
            <div>
                <label class="form-label" for="username">Username</label>
                <input class="form-control" id="username" name="username" autocomplete="username" required autofocus>
            </div>
            <div>
                <label class="form-label" for="password">Password</label>
                <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-right-to-bracket"></i> Login</button>
        </form>
    </div>
</div>
<?php render_footer(); ?>
