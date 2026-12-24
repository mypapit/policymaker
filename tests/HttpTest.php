<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/store_rules.php';

/* Drives the real pages through PHP's built-in web server. */

function start_test_server(string $dataDir): string
{
    stop_test_server();
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);

    $env = array_merge(getenv(), ['POLICYMAKER_DATA_DIR' => $dataDir, 'PHP_CLI_SERVER_WORKERS' => '1']);
    $log = ['file', $GLOBALS['test_root'] . '/server.log', 'a'];
    $GLOBALS['test_server'] = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', dirname(__DIR__)], [['pipe', 'r'], $log, $log], $pipes, null, $env);
    for ($i = 0; $i < 100; $i++) {
        $probe = @fsockopen('127.0.0.1', $port, $code, $text, 0.1);
        if ($probe) {
            fclose($probe);
            break;
        }
        usleep(50000);
    }

    return 'http://127.0.0.1:' . $port;
}

function stop_test_server(): void
{
    if (isset($GLOBALS['test_server']) && is_resource($GLOBALS['test_server'])) {
        proc_terminate($GLOBALS['test_server']);
        proc_close($GLOBALS['test_server']);
    }
    unset($GLOBALS['test_server']);
}

final class Browser
{
    private CurlHandle $curl;
    public int $status = 0;
    public string $body = '';
    public string $url = '';

    public function __construct(private string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 20]);
    }

    public function get(string $path): string
    {
        curl_setopt_array($this->curl, [CURLOPT_HTTPGET => true, CURLOPT_URL => $this->base . '/' . $path]);

        return $this->run();
    }

    public function post(string $path, array $fields, bool $token = true): string
    {
        if ($token) {
            preg_match('/name="csrf_token" value="([^"]+)"/', $this->body, $match);
            $fields['csrf_token'] = $match[1] ?? '';
        }
        curl_setopt_array($this->curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_URL => $this->base . '/' . $path]);

        return $this->run();
    }

    private function run(): string
    {
        $this->body = html_entity_decode((string) curl_exec($this->curl), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->status = (int) curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $this->url = (string) curl_getinfo($this->curl, CURLINFO_EFFECTIVE_URL);
        lacks('Fatal error', $this->body);
        lacks('Warning:', $this->body);

        return $this->body;
    }

    public function hidden(string $name): string
    {
        return preg_match('/name="' . $name . '" value="([^"]*)"/', $this->body, $match) === 1 ? $match[1] : '';
    }
}

/* A legacy site, opened by an administrator for the first time after copying 2.0.0 over it. */
function site(bool $login = true, ?callable $prepare = null): array
{
    $dir = scratch_dir();
    $pdo = legacy_database($dir);
    if ($prepare) {
        $prepare($pdo);
    }
    $browser = new Browser(start_test_server($dir));
    if ($login) {
        $browser->get('login.php');
        $browser->post('login.php', ['username' => 'admin', 'password' => 'correct horse battery']);
        contains('Dashboard', $browser->body, 'login');
    }

    return [$browser, $pdo, $dir];
}

test('first public visit upgrades the database and still serves the policy', function (): void {
    [$b, $pdo, $dir] = site(false);
    $body = $b->get('view.php?policy_id=1');
    same(200, $b->status);
    contains('Test Dev operates Old Notes for Android.', $body);
    contains('2026-02-02 11:00:00', $body);
    contains('"operatingSystem":"Android"', $body);
    same(2, schema_version($pdo));
    same(1, count(glob($dir . '/backups/*.sqlite')));
});

test('policies stay public when the upgrade fails, and the admin is told', function (): void {
    [$b] = site(true, static fn (PDO $pdo) => $pdo->exec('CREATE VIEW policy_revisions AS SELECT 1 AS id'));
    contains('database upgrade failed', $b->body);
    $b->get('wizard.php');
    contains('index.php', $b->url);
    contains('Old Notes', $b->get('view.php?policy_id=1'));
    same(200, $b->status);
});

test('several processes opening an old database at once upgrade it once', function (): void {
    $dir = scratch_dir();
    legacy_database($dir);
    $code = 'require ' . var_export(dirname(__DIR__) . '/includes/app.php', true) . '; db(); echo migration_status()["status"], ":", schema_version(db());';
    $running = [];
    for ($i = 0; $i < 6; $i++) {
        $process = proc_open([PHP_BINARY, '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, array_merge(getenv(), ['POLICYMAKER_DATA_DIR' => $dir]));
        $running[] = [$process, $pipes];
    }
    $results = [];
    foreach ($running as [$process, $pipes]) {
        $results[] = stream_get_contents($pipes[1]);
        proc_close($process);
    }
    sort($results);
    same(['current:2', 'current:2', 'current:2', 'current:2', 'current:2', 'upgraded:2'], $results);
    same(1, count(glob($dir . '/backups/*.sqlite')));
});

test('login locks after five failures on an upgraded site', function (): void {
    [$b] = site(false);
    $b->get('login.php');
    for ($i = 0; $i < 5; $i++) {
        $b->post('login.php', ['username' => 'admin', 'password' => 'wrong']);
        same(200, $b->status);
    }
    $b->post('login.php', ['username' => 'admin', 'password' => 'correct horse battery']);
    same(429, $b->status);
});

test('admin pages need a login', function (): void {
    [$b] = site(false);
    foreach (['wizard.php', 'policies.php', 'classify.php', 'revisions.php?id=1', 'policy_edit.php?id=1'] as $page) {
        $b->get($page);
        contains('login.php', $b->url, $page);
    }
});

test('version is shown to administrators and hidden from the public', function (): void {
    [$b] = site();
    contains(app_version_label(), $b->body);
    contains('Database version', $b->body);
    contains(app_version_label(), $b->get('policies.php'));
    lacks(APP_VERSION, (new Browser(preg_replace('~/index\.php.*~', '', $b->url) ?: ''))->get('view.php?policy_id=1'));
    lacks('build ' . APP_BUILD, $b->get('view.php?policy_id=1'));
});

test('wizard asks for stores and has a games step', function (): void {
    [$b] = site();
    $body = $b->get('wizard.php');
    foreach (['name="stores[]" value="microsoft_store"', 'name="is_game"', 'data-show-if="is_game=1"', 'name="game_multiplayer"', 'name="windows_identity"', 'name="ai"', 'name="account_deletion_url"'] as $needle) {
        contains($needle, $body);
    }
});

test('every stored answer has a field in the wizard', function (): void {
    [$b] = site();
    $body = $b->get('wizard.php');
    foreach (array_merge(ANSWER_TEXTS, ANSWER_SWITCHES, array_keys(ANSWER_CHOICES)) as $key) {
        contains('name="' . $key . '"', $body);
    }
    foreach (array_keys(ANSWER_LISTS) as $key) {
        contains('name="' . $key . '[]"', $body);
    }
});

test('a rejected form comes back filled in and saves nothing', function (): void {
    [$b, $pdo] = site();
    $b->get('wizard.php');
    $body = $b->post('wizard.php', answers(['action' => 'preview', 'offline' => '1', 'ads' => '1', 'ad_networks' => 'Example "Ads"', 'ads_opt_out' => 'x', 'data_types' => ['email'], 'data_purpose' => ['email' => 'say hello']]));
    contains('fully offline', $body);
    contains('Example "Ads"', $body);
    contains('say hello', $body);
    contains('value="Example Racer"', $body);
    same(2, (int) $pdo->query('SELECT COUNT(*) FROM policies')->fetchColumn());
});

test('preview then publish creates a public Windows policy', function (): void {
    [$b, $pdo] = site();
    $b->get('wizard.php');
    $body = $b->post('wizard.php', answers(['action' => 'preview', 'stores' => ['microsoft_store'], 'is_game' => '1', 'style' => 'formal']));
    contains('operates Example Racer for Windows', $body);
    contains('Partner Center', $body);
    same(2, (int) $pdo->query('SELECT COUNT(*) FROM policies')->fetchColumn(), 'nothing saved by preview');
    $token = $b->hidden('token');
    $b->post('wizard.php', ['action' => 'publish', 'token' => $token]);
    contains('policy_edit.php?id=10', $b->url);
    $view = $b->get('view.php?policy_id=10');
    contains('policy-style-formal', $view);
    contains('GameApplication', $view);
    contains('"operatingSystem":"Windows"', $view);
    lacks('Android', $view);
});

test('publishing the same preview twice creates one policy', function (): void {
    [$b, $pdo] = site();
    $b->get('wizard.php');
    $b->post('wizard.php', answers(['action' => 'preview']));
    $fields = ['action' => 'draft', 'token' => $b->hidden('token')];
    $b->post('wizard.php', $fields);
    $b->post('wizard.php', $fields);
    same(3, (int) $pdo->query('SELECT COUNT(*) FROM policies')->fetchColumn());
});

test('going back from the preview keeps the answers', function (): void {
    [$b] = site();
    $b->get('wizard.php');
    $b->post('wizard.php', answers(['action' => 'preview', 'location' => '1', 'location_purpose' => 'Find tracks']));
    contains('Find tracks', $b->get('wizard.php?resume=' . $b->hidden('token')));
});

test('reopening an old policy shows both texts and replaces only on request', function (): void {
    [$b, $pdo] = site();
    $old = $pdo->query('SELECT content FROM policies WHERE id = 1')->fetchColumn();
    $body = $b->get('wizard.php?id=1');
    contains('value="Old Notes"', $body);
    $b->post('wizard.php', answers(['action' => 'preview', 'id' => '1', 'app_name' => 'Old Notes']));
    contains('Current text', $b->body);
    contains('Test Dev operates Old Notes for Android.', $b->body);
    contains('edited by hand', $b->body);
    same($old, $pdo->query('SELECT content FROM policies WHERE id = 1')->fetchColumn());
    $b->post('wizard.php', ['action' => 'replace', 'token' => $b->hidden('token')]);
    contains('available through Google Play', (string) $pdo->query('SELECT content FROM policies WHERE id = 1')->fetchColumn());
    contains('Replaced from the wizard', $b->get('revisions.php?id=1'));
    $b->post('revisions.php?id=1', ['revision_id' => $b->hidden('revision_id')]);
    same($old, $pdo->query('SELECT content FROM policies WHERE id = 1')->fetchColumn());
});

test('a replace is refused after an edit in another tab', function (): void {
    [$b, $pdo] = site();
    $b->get('wizard.php?id=1');
    $b->post('wizard.php', answers(['action' => 'preview', 'id' => '1']));
    $token = $b->hidden('token');
    $pdo->exec("UPDATE policies SET content = 'newer edit' WHERE id = 1");
    contains('changed after you opened the preview', $b->post('wizard.php', ['action' => 'replace', 'token' => $token]));
    same('newer edit', $pdo->query('SELECT content FROM policies WHERE id = 1')->fetchColumn());
});

test('policy list shows stores and topics not found', function (): void {
    [$b] = site();
    $body = $b->get('policies.php');
    contains('Google Play', $body);
    check(preg_match('/\d+ topics? not found/', $body) === 1, 'count shown');
    lacks('non-compliant', strtolower($body));
});

test('classify screen saves labels without touching the public date', function (): void {
    [$b, $pdo] = site();
    contains('Old Notes', $b->get('classify.php'));
    $b->post('classify.php', ['policies' => [1 => ['stores' => ['microsoft_store'], 'is_game' => '1'], 2 => ['stores' => ['google_play']]]]);
    same(['stores' => 'microsoft_store', 'is_game' => 1, 'updated_at' => '2026-02-02 11:00:00'], $pdo->query('SELECT stores, is_game, updated_at FROM policies WHERE id = 1')->fetch());
    contains('wrong platform', $b->get('policies.php'));
});

test('editor offers wording for missing topics', function (): void {
    [$b] = site();
    $body = $b->get('policy_edit.php?id=1');
    contains('data-insert-text="## Security', $body);
    contains('support.google.com', $body);
    contains('name="stores[]"', $body);
});

test('editor returns the typed text when saving is refused', function (): void {
    [$b, $pdo] = site();
    $b->get('policy_edit.php?id=1');
    $body = $b->post('policy_edit.php?id=1', ['id' => 1, 'app_name' => 'Old Notes', 'content' => 'My long rewrite', 'status' => 'active', 'style' => 'clean']);
    contains('Choose at least one store', $body);
    contains('My long rewrite', $body);
    lacks('My long rewrite', (string) $pdo->query('SELECT content FROM policies WHERE id = 1')->fetchColumn());
});

test('changes without a form token are refused', function (): void {
    [$b, $pdo] = site();
    foreach (['classify.php' => ['policies' => [1 => ['stores' => ['microsoft_store']]]], 'revisions.php?id=1' => ['revision_id' => 1], 'wizard.php' => ['action' => 'preview']] as $page => $fields) {
        $b->post($page, $fields, false);
        check($b->status >= 400, $page . ' returned ' . $b->status);
    }
    same('google_play', $pdo->query('SELECT stores FROM policies WHERE id = 1')->fetchColumn());
});

test('a fresh install works from start to finish', function (): void {
    $dir = scratch_dir();
    $b = new Browser(start_test_server($dir));
    $b->get('install.php');
    $body = $b->post('install.php', ['display_name' => 'New Admin', 'email' => 'new@example.test']);
    check(preg_match('/fw-bold" value="([A-Za-z0-9_-]{22})"/', $body, $match) === 1, 'password shown');
    $b->get('login.php');
    $b->post('login.php', ['username' => 'admin', 'password' => $match[1]]);
    contains(app_version_label(), $b->body);
    contains('No generated privacy policies yet', $b->get('policies.php'));
});

test('page links keep a non-standard port', function (): void {
    [$b] = site(false);
    $b->get('login.php');
    $origin = (string) preg_replace('~/login\.php$~', '', $b->url);
    contains('<base href="' . $origin . '/">', $b->body);
});

test('style and script addresses change with their content', function (): void {
    [$b] = site(false);
    $body = $b->get('view.php?policy_id=1');
    foreach (['style.css', 'app.js'] as $file) {
        contains('assets/' . $file . '?v=' . substr((string) md5_file(dirname(__DIR__) . '/assets/' . $file), 0, 10), $body);
    }
});

test('public page shows a readable date', function (): void {
    [$b] = site(false);
    contains('Last updated <time datetime="2026-02-02 11:00:00">2 February 2026</time>', $b->get('view.php?policy_id=1'));
});

test('admin pages say where you are and offer one way to start a policy', function (): void {
    [$b] = site();
    foreach (['index.php' => 1, 'policies.php' => 1, 'wizard.php' => 0, 'admins.php' => 0, 'policy_edit.php?id=1' => 0] as $page => $buttons) {
        $body = $b->get($page);
        same(1, substr_count($body, 'aria-current="page"'), $page);
        same($buttons, substr_count($body, 'New Policy'), $page);
        contains('href="/' . $page . '#main"', $body, 'skip link');
        contains('id="main"', $body);
    }
});

test('each row of the policy list has the actions its status allows', function (): void {
    [$b, $pdo] = site();
    $body = $b->get('policies.php');
    same(2, substr_count($body, 'value="deactivate"'));
    same(0, substr_count($body, 'value="activate"'));
    same(2, substr_count($body, 'data-confirm='));
    contains('data-copy="' . preg_replace('~/policies\.php$~', '', $b->url) . '/view.php?policy_id=1"', $body);
    $b->post('policies.php', ['policy_id' => 1, 'action' => 'deactivate']);
    contains('value="activate"', $b->body);
    $b->get('view.php?policy_id=1');
    same(404, $b->status);
    $b->get('policies.php');
    $b->post('policies.php', ['policy_id' => 1, 'action' => 'activate']);
    $b->get('view.php?policy_id=1');
    same(200, $b->status);
    $b->get('policies.php');
    $b->post('policies.php', ['policy_id' => 2, 'action' => 'delete']);
    same(1, (int) $pdo->query('SELECT COUNT(*) FROM policies')->fetchColumn());
});

test('a preset fills in the wizard, keeps typed text and saves nothing', function (): void {
    [$b, $pdo] = site();
    $body = $b->get('wizard.php');
    foreach (WIZARD_PRESETS as $key => $preset) {
        contains('<option value="' . $key . '">' . $preset['label'], $body);
    }
    $body = $b->post('wizard.php', ['action' => 'preset', 'preset' => 'ads_game', 'app_name' => 'Typed Name', 'stores' => ['microsoft_store'], 'contact_email' => 'me@example.test', 'style' => 'formal']);
    same(200, $b->status);
    contains('value="Typed Name"', $body);
    contains('value="me@example.test"', $body);
    contains('value="microsoft_store" checked', $body);
    contains('name="is_game" value="1" checked', $body);
    contains('name="ads" value="1" checked', $body);
    contains('value="ad_id" checked', $body);
    contains('<option value="formal" selected', $body);
    contains('Name each ad network', $body);
    contains(WIZARD_PRESETS['ads_game']['check'], $body);
    lacks('Nothing was saved', $body);
    same(2, (int) $pdo->query('SELECT COUNT(*) FROM policies')->fetchColumn());
});

test('presets are for new policies only', function (): void {
    [$b] = site();
    lacks('name="preset"', $b->get('wizard.php?id=1'));
    $body = $b->post('wizard.php', ['action' => 'preset', 'preset' => 'ads_app', 'id' => '1', 'app_name' => 'Old Notes']);
    same(400, $b->status);
    lacks('value="ad_id" checked', $body);
});
