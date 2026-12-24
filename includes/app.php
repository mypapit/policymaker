<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/version.php';
require_once __DIR__ . '/migrations.php';

const APP_TITLE = 'PolicyMaker';
const APP_ATTRIBUTION = 'Mohammad Hafiz bin Ismail (mypapit@gmail.com)';

const POLICY_STYLES = [
    'clean' => 'Clean',
    'formal' => 'Formal',
    'compact' => 'Compact',
    'friendly' => 'Friendly',
    'developer' => 'Developer',
];

const PASSWORD_MIN_LENGTH = 12;
const LOGIN_MAX_ATTEMPTS_PER_USER = 5;
const LOGIN_MAX_ATTEMPTS_PER_IP = 20;
const LOGIN_LOCKOUT_MINUTES = 15;

/*
 * Storage location.
 *
 * SECURITY: the database and the session files must not be reachable over
 * HTTP. Set POLICYMAKER_DATA_DIR to an absolute path outside the document
 * root in production, for example:
 *
 *     POLICYMAKER_DATA_DIR=/var/lib/policymaker
 *
 * The default keeps the historical <app>/data layout so existing installs
 * keep working and a plain copy-into-htdocs deployment still runs. That
 * default is only safe because .htaccess and the shipped Nginx rules deny
 * HTTP access to it. If neither of those applies, move the directory.
 */
$pmDataDir = getenv('POLICYMAKER_DATA_DIR');
$pmDataDir = is_string($pmDataDir) && trim($pmDataDir) !== ''
    ? rtrim(str_replace('\\', '/', trim($pmDataDir)), '/')
    : dirname(__DIR__) . '/data';

define('DATA_DIR', $pmDataDir);
define('DB_PATH', DATA_DIR . '/policymaker.sqlite');
define('INSTALL_LOCK_PATH', DATA_DIR . '/installed.lock');

unset($pmDataDir);

date_default_timezone_set('Asia/Kuala_Lumpur');

ini_set('display_errors', '0');
ini_set('log_errors', '1');

function security_is_https(): bool
{
    if (getenv('POLICYMAKER_FORCE_HTTPS') === '1') {
        return true;
    }

    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    return (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

/*
 * Session hardening. Every ini_set and the cookie parameters must be in
 * place before session_start().
 */
function start_session(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $sessionDir = DATA_DIR . '/sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0700, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }

    // Reject a client-supplied session ID this server never issued.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', '7200');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => security_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

start_session();

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }

    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
    header('Cross-Origin-Opener-Policy: same-origin');

    // base-uri 'self' independently neutralises Host-header injection into <base>.
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; "
        . "img-src 'self' data:; "
        . "font-src 'self' data: https://cdnjs.cloudflare.com; "
        . "connect-src 'self'; "
        . "object-src 'none'; "
        . "base-uri 'self'; "
        . "form-action 'self'; "
        . "frame-ancestors 'none'"
    );
}

send_security_headers();

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/*
 * Encode data for embedding inside a <script> element.
 * JSON_HEX_TAG escapes < and > as \u003C / \u003E so a "</script>" sequence
 * inside the data can never terminate the element early.
 */
function json_for_script(array $data): string
{
    $json = json_encode(
        $data,
        JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
    );

    return $json === false ? '{}' : $json;
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0700, true);
    }

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    migration_status(run_migrations($pdo, DATA_DIR));

    return $pdo;
}

/* The outcome of this request's upgrade check. db() records it. */
function migration_status(?array $result = null): array
{
    static $status = ['status' => 'current', 'error' => '', 'backup' => null];

    if ($result !== null) {
        $status = $result;
    }

    return $status;
}

function app_meta(string $key): string
{
    try {
        $stmt = db()->prepare('SELECT value FROM app_meta WHERE key = :key');
        $stmt->execute([':key' => $key]);

        return (string) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return '';
    }
}

function table_exists(string $table): bool
{
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :name");
        $stmt->execute([':name' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function is_installed(): bool
{
    // The lock file is authoritative: it survives an emptied admins table,
    // which is what made the installer replayable.
    if (is_file(INSTALL_LOCK_PATH)) {
        return true;
    }

    if (!file_exists(DB_PATH)) {
        return false;
    }

    try {
        if (!table_exists('admins')) {
            return false;
        }

        return (int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function ensure_install_lock(): void
{
    if (is_file(INSTALL_LOCK_PATH)) {
        return;
    }

    @file_put_contents(INSTALL_LOCK_PATH, 'installed ' . now_sql() . PHP_EOL);
    @chmod(INSTALL_LOCK_PATH, 0600);
}

function ensure_installed(): void
{
    if (!is_installed()) {
        redirect('install.php');
    }
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $posted = $_POST['csrf_token'] ?? '';
    if (!is_string($posted) || !hash_equals(csrf_token(), $posted)) {
        http_response_code(419);
        exit('Invalid session token. Please refresh the page and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

function pull_flash_messages(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($messages) ? $messages : [];
}

function current_admin(): ?array
{
    if (empty($_SESSION['admin_id'])) {
        return null;
    }

    try {
        if (!table_exists('admins')) {
            return null;
        }

        $stmt = db()->prepare('SELECT * FROM admins WHERE id = :id AND is_active = 1');
        $stmt->execute([':id' => (int) $_SESSION['admin_id']]);
        $admin = $stmt->fetch();

        return $admin ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function require_admin(): array
{
    ensure_installed();
    $admin = current_admin();

    if (!$admin) {
        redirect('login.php');
    }

    return $admin;
}

function now_sql(): string
{
    return date('Y-m-d H:i:s');
}

function valid_host(string $host): string
{
    if ($host !== '' && preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host) === 1) {
        return $host;
    }

    return 'localhost';
}

function app_base_url(): string
{
    $configured = getenv('POLICYMAKER_BASE_URL');
    if (is_string($configured) && trim($configured) !== '') {
        return rtrim(trim($configured), '/');
    }

    $scheme = security_is_https() ? 'https' : 'http';

    // SERVER_NAME comes from the server configuration and cannot be set by a
    // client. HTTP_HOST can be, so it is only a fallback.
    $host = (string) ($_SERVER['SERVER_NAME'] ?? '');
    if ($host === '') {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    $host = valid_host($host);

    // SERVER_NAME has no port. Take it from the request, but only when the
    // request names this same host. SERVER_PORT would be wrong behind a proxy.
    $requested = valid_host((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (!str_contains($host, ':') && preg_match('/^' . preg_quote($host, '/') . ':\d+$/i', $requested) === 1) {
        $host = $requested;
    }

    $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $dir = str_replace('\\', '/', dirname($scriptName));
    $dir = ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');

    return $scheme . '://' . $host . $dir;
}

function policy_public_url(int $policyId): string
{
    return app_base_url() . '/view.php?policy_id=' . $policyId;
}

function random_password(int $bytes = 16): string
{
    return substr(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), 0, 22);
}

function password_policy_error(string $password, string $username = ''): ?string
{
    if (mb_strlen($password, 'UTF-8') < PASSWORD_MIN_LENGTH) {
        return 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    }

    if ($username !== '' && strcasecmp($password, $username) === 0) {
        return 'Password must not be the same as the username.';
    }

    if (preg_match('/^(.)\1+$/s', $password) === 1) {
        return 'Password must not be a single repeated character.';
    }

    return null;
}

function hash_password(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

function status_badge(string $status): string
{
    $classes = [
        'active' => 'is-active',
        'draft' => 'is-draft',
        'inactive' => 'is-inactive',
    ];

    $class = $classes[$status] ?? 'is-draft';
    return '<span class="status ' . $class . '">' . h(ucfirst($status)) . '</span>';
}

/*
 * Report whether the data directory sits inside the document root. The
 * dashboard surfaces this so the operator learns about it without having to
 * read the README.
 */
function data_dir_exposed(): bool
{
    $docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($docRoot === '') {
        return false;
    }

    $root = realpath($docRoot);
    $data = realpath(DATA_DIR);

    if ($root === false || $data === false) {
        return false;
    }

    $root = rtrim(str_replace('\\', '/', $root), '/');
    $data = rtrim(str_replace('\\', '/', $data), '/');

    return $data === $root || str_starts_with($data . '/', $root . '/');
}

/* Escape one line of policy text and make its web and email addresses clickable. */
function link_addresses(string $text): string
{
    $parts = preg_split('~(https?://[^\s<>"“”]+|[a-z0-9._%+-]+@[a-z0-9-]+(?:\.[a-z0-9-]+)+)~iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) {
        return h($text);
    }

    $html = '';
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) {
            $html .= h($part);
            continue;
        }

        // A full stop or closing bracket after an address belongs to the sentence.
        $address = rtrim($part, '.,;:!?\'');
        while (str_ends_with($address, ')') && substr_count($address, ')') > substr_count($address, '(')) {
            $address = rtrim(substr($address, 0, -1), '.,;:!?\'');
        }
        $isWeb = preg_match('~^https?://~i', $part) === 1;
        if ($isWeb && preg_match('~^https?://.~i', $address) !== 1) {
            $html .= h($part);
            continue;
        }
        $html .= '<a href="' . h(($isWeb ? '' : 'mailto:') . $address) . '" rel="nofollow noopener">' . h($address) . '</a>' . h(substr($part, strlen($address)));
    }

    return $html;
}

/* A stored time, written for people. The exact value stays in the datetime attribute. */
function time_tag(?string $stored, string $format = 'j M Y, H:i'): string
{
    $time = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $stored);

    return $time === false ? h($stored) : '<time datetime="' . h($stored) . '">' . h($time->format($format)) . '</time>';
}

/* The address changes with the file, so browsers never pair new pages with old styles. */
function asset_url(string $path): string
{
    return $path . '?v=' . substr((string) md5_file(dirname(__DIR__) . '/' . $path), 0, 10);
}

function render_policy_content(string $content): string
{
    $lines = preg_split('/\r\n|\r|\n/', $content);
    $html = '';
    $inList = false;

    foreach ($lines as $line) {
        $trimmed = trim($line);

        if ($trimmed === '') {
            if ($inList) {
                $html .= '</ul>';
                $inList = false;
            }
            continue;
        }

        if (strpos($trimmed, '# ') === 0) {
            if ($inList) {
                $html .= '</ul>';
                $inList = false;
            }
            $html .= '<h1>' . h(substr($trimmed, 2)) . '</h1>';
            continue;
        }

        if (strpos($trimmed, '## ') === 0) {
            if ($inList) {
                $html .= '</ul>';
                $inList = false;
            }
            $html .= '<h2>' . h(substr($trimmed, 3)) . '</h2>';
            continue;
        }

        if (strpos($trimmed, '- ') === 0) {
            if (!$inList) {
                $html .= '<ul>';
                $inList = true;
            }
            $html .= '<li>' . link_addresses(substr($trimmed, 2)) . '</li>';
            continue;
        }

        if ($inList) {
            $html .= '</ul>';
            $inList = false;
        }

        $html .= '<p>' . link_addresses($trimmed) . '</p>';
    }

    if ($inList) {
        $html .= '</ul>';
    }

    return $html;
}

function plain_policy_text(string $content): string
{
    $content = preg_replace('/^#{1,6}\s+/m', '', $content);
    $content = preg_replace('/^\-\s+/m', '', $content);
    $content = preg_replace('/\s+/', ' ', (string) $content);

    return trim((string) $content);
}
