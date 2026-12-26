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

const WIZARD_PREVIEWS_KEPT = 5;

$errors = [];
$pending = null;
$preset = null;
$token = '';
$policyId = 0;
$style = 'clean';
$answers = clean_answers([
    'stores' => ['google_play'],
    'effective_date' => date('Y-m-d'),
    'developer_name' => $admin['display_name'],
    'organization' => $admin['organization'],
    'contact_email' => $admin['email'],
    'organization_website' => $admin['website'],
]);

/* Previews wait in the session until they are saved or replaced by newer ones. */
$load = static function (mixed $token): array {
    $saved = is_string($token) ? ($_SESSION['wizard'][$token] ?? null) : null;
    if (!is_array($saved)) {
        flash('warning', 'That preview is no longer available. It may already have been saved.');
        redirect('policies.php');
    }

    return $saved;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = one_line($_POST['action'] ?? 'preview');

    if ($action === 'preset') {
        $preset = WIZARD_PRESETS[one_line($_POST['preset'] ?? '')] ?? null;
        if ((int) ($_POST['id'] ?? 0) > 0) {
            http_response_code(400);
            exit('Presets are for new policies.');
        }
        $answers = apply_preset(clean_answers($_POST), one_line($_POST['preset'] ?? ''));
        $chosen = one_line($_POST['style'] ?? '');
        $style = array_key_exists($chosen, POLICY_STYLES) ? $chosen : 'clean';
    } elseif ($action === 'preview') {
        $answers = clean_answers($_POST);
        $policyId = (int) ($_POST['id'] ?? 0);
        $policy = $policyId > 0 ? fetch_policy(db(), $policyId) : null;
        if ($policyId > 0 && $policy === null) {
            http_response_code(404);
            exit('Policy not found.');
        }
        $chosen = one_line($_POST['style'] ?? '');
        $style = $policy['style'] ?? (array_key_exists($chosen, POLICY_STYLES) ? $chosen : 'clean');
        $errors = validate_answers($answers);

        if (!$errors) {
            $token = bin2hex(random_bytes(16));
            $pending = ['answers' => $answers, 'style' => $style, 'policy_id' => $policyId, 'hash' => sha1((string) ($policy['content'] ?? ''))];
            $_SESSION['wizard'] = array_slice(($_SESSION['wizard'] ?? []) + [$token => $pending], -WIZARD_PREVIEWS_KEPT, null, true);
        }
    } else {
        $token = $_POST['token'] ?? '';
        $saved = $load($token);
        $savedId = $saved['policy_id'];

        if ($action === 'replace' && $savedId > 0) {
            if (!replace_policy_from_answers(db(), $savedId, $saved['answers'], $saved['hash'], (int) $admin['id'])) {
                flash('danger', 'Nothing was replaced. Policy #' . $savedId . ' changed after you opened the preview. Open it in the wizard again to compare with the newer text.');
                redirect('policies.php');
            }
            flash('success', 'Policy #' . $savedId . ' was replaced. The earlier text is kept under History.');
        } elseif (in_array($action, ['draft', 'publish'], true) && $savedId === 0) {
            $savedId = create_policy(db(), $saved['answers'], $saved['style'], $action === 'publish' ? 'active' : 'draft', (int) $admin['id']);
            flash('success', 'Privacy Policy #' . $savedId . ($action === 'publish' ? ' was published.' : ' was saved as a draft.'));
        } else {
            http_response_code(400);
            exit('Unknown action.');
        }
        unset($_SESSION['wizard'][$token]);
        redirect('policy_edit.php?id=' . $savedId);
    }
} elseif (isset($_GET['resume'])) {
    $saved = $load($_GET['resume']);
    ['answers' => $answers, 'style' => $style, 'policy_id' => $policyId] = $saved;
} elseif (isset($_GET['id'])) {
    $policyId = (int) $_GET['id'];
    $policy = fetch_policy(db(), $policyId);
    if ($policy === null) {
        http_response_code(404);
        exit('Policy not found.');
    }
    $answers = policy_answers($policy);
    $style = $policy['style'];
}

if ($pending !== null) {
    $newText = generate_policy_content($answers);
    $audit = audit_policy([
        'app_name' => $answers['app_name'], 'developer_name' => $answers['developer_name'], 'organization' => $answers['organization'],
        'stores' => implode(',', $answers['stores']), 'is_game' => (int) $answers['is_game'],
        'answers_json' => answers_to_json($answers), 'answers_version' => ANSWERS_VERSION, 'content' => $newText,
    ]);

    render_header($policyId > 0 ? 'Compare Policy #' . $policyId : 'Preview Policy', 'wizard');
    ?>
<?php if ($policyId > 0): ?>
    <div class="alert alert-warning">The current text may have been edited by hand. Replacing it publishes the new text straight away if the policy is active. The current text is kept under History.</div>
<?php endif; ?>
<div class="row g-4">
    <?php if ($policyId > 0): ?>
        <div class="col-xl-6">
            <div class="card h-100"><div class="card-header"><h2 class="h5 mb-0">Current text</h2></div>
            <div class="card-body"><?= text_with_changes((string) $policy['content'], $newText) ?></div></div>
        </div>
    <?php endif; ?>
    <div class="<?= $policyId > 0 ? 'col-xl-6' : 'col-xl-8' ?>">
        <div class="card h-100"><div class="card-header"><h2 class="h5 mb-0"><?= $policyId > 0 ? 'New text' : 'Policy text' ?></h2></div>
        <div class="card-body"><?= $policyId > 0 ? text_with_changes($newText, (string) $policy['content']) : '<article class="policy-document policy-style-' . h($style) . '">' . render_policy_content($newText) . '</article>' ?></div></div>
    </div>
    <div class="<?= $policyId > 0 ? 'col-12' : 'col-xl-4' ?> vstack gap-4">
        <div class="card"><div class="card-body">
            <p class="text-secondary">This checks that topics are present. It cannot check that your answers are true, and it is not legal advice.</p>
            <form method="post" action="wizard.php" class="d-flex flex-wrap gap-2">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= h($token) ?>">
                <?php if ($policyId > 0): ?>
                    <button class="btn btn-primary" name="action" value="replace" type="submit"><i class="fa-solid fa-check"></i> Replace</button>
                    <a class="btn btn-outline-secondary" href="policy_edit.php?id=<?= h($policyId) ?>">Cancel</a>
                <?php else: ?>
                    <button class="btn btn-primary" name="action" value="publish" type="submit"><i class="fa-solid fa-circle-check"></i> Publish</button>
                    <button class="btn btn-outline-primary" name="action" value="draft" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save as draft</button>
                <?php endif; ?>
                <a class="btn btn-outline-secondary" href="wizard.php?resume=<?= h($token) ?>"><i class="fa-solid fa-arrow-left"></i> Change answers</a>
            </form>
        </div></div>
        <div class="card"><div class="card-body">
            <h2 class="h5">Store checklist</h2>
            <?= audit_list($audit) ?>
        </div></div>
        <div class="card"><div class="card-body">
            <h2 class="h5">Still to do in the stores</h2>
            <ul class="mb-0"><?php foreach (store_reminders($answers) as $reminder): ?><li><?= h($reminder) ?></li><?php endforeach; ?></ul>
        </div></div>
    </div>
</div>
    <?php
    render_footer();
    exit;
}

$profiles = db()->query('SELECT id, display_name, organization, email, website FROM admins WHERE is_active = 1 ORDER BY display_name')->fetchAll();
$profilePayload = [];
foreach ($profiles as $profile) {
    $profilePayload[(string) $profile['id']] = [
        'developer_name' => $profile['display_name'] ?? '',
        'organization' => $profile['organization'] ?? '',
        'contact_email' => $profile['email'] ?? '',
        'organization_website' => $profile['website'] ?? '',
    ];
}

$a = $answers;
$steps = [
    'app' => ['App and stores', 'fa-store'],
    'publisher' => ['Publisher', 'fa-user-tie'],
    'data' => ['Data', 'fa-database'],
    'features' => ['Features', 'fa-sliders'],
    'sharing' => ['Sharing', 'fa-share-nodes'],
    'health' => ['Health', 'fa-heart-pulse'],
    'game' => ['Game', 'fa-gamepad'],
    'rights' => ['Retention and rights', 'fa-scale-balanced'],
    'finish' => ['Style and preview', 'fa-palette'],
];
/* Steps that only some apps need. */
$stepShown = ['health' => ' data-show-if="is_health=1"', 'game' => ' data-show-if="is_game=1"'];
$open = static function (string $key) use ($steps, $stepShown): string {
    return '<section class="card wizard-step" id="step-' . h($key) . '" data-wizard-step' . ($stepShown[$key] ?? '') . '>'
        . '<div class="card-header"><h2 class="h5 mb-0" tabindex="-1"><i class="fa-solid ' . h($steps[$key][1]) . '" aria-hidden="true"></i> ' . h($steps[$key][0]) . '</h2></div><div class="card-body">';
};
$close = '</div></section>';

render_header($policyId > 0 ? 'Policy #' . $policyId . ' in the Wizard' : 'Policy Wizard', 'wizard');
?>
<script id="profile-data" type="application/json"><?= json_for_script($profilePayload) ?></script>

<?php if ($errors): ?>
    <div class="alert alert-danger" role="alert">
        <h2 class="h6">Nothing was saved. Please fix:</h2>
        <ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
<?php if ($preset !== null): ?>
    <div class="alert alert-info" role="status">
        <h2 class="h6">Filled in for: <?= h($preset['label']) ?></h2>
        <p class="mb-2"><?= h($preset['about']) ?> If that is not true for your app, change the answers. Check every step.</p>
        <ul class="mb-0">
            <li><?= h($preset['check']) ?></li>
            <?php foreach (validate_answers($answers) as $todo): ?><li><?= h($todo) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<?php if ($policyId > 0 && !$errors): ?>
    <div class="alert alert-info">You will see the current and new text side by side before anything changes. Check every step: older policies did not ask all of these questions.</div>
<?php endif; ?>

<form method="post" action="wizard.php" class="wizard" data-wizard novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="preview">
    <input type="hidden" name="id" value="<?= h($policyId) ?>">
    <?php /* Without script, Enter uses the first submit button. It must not be the preset one. */ ?>
    <button class="visually-hidden" type="submit" tabindex="-1" aria-hidden="true">Preview</button>

    <p class="wizard-progress" data-wizard-progress hidden></p>
    <nav class="wizard-nav" aria-label="Wizard steps">
        <?php foreach ($steps as $key => [$label, $icon]): ?>
            <a href="#step-<?= h($key) ?>" data-wizard-link="step-<?= h($key) ?>"<?= $stepShown[$key] ?? '' ?>><?= h($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <?= $open('app') ?>
        <?php if ($policyId === 0): ?>
            <div class="question-row">
                <label class="form-label" for="preset">Start from a preset (optional)</label>
                <div class="d-flex flex-wrap gap-2">
                    <select class="form-select preset-select" id="preset" name="preset">
                        <option value="">Choose the closest kind of app</option>
                        <?php foreach (['Apps', 'Games'] as $group): ?>
                            <optgroup label="<?= h($group) ?>">
                                <?php foreach (WIZARD_PRESETS as $key => $item): if ($item['group'] === $group): ?>
                                    <option value="<?= h($key) ?>"<?= $item === $preset ? ' selected' : '' ?>><?= h($item['label']) ?></option>
                                <?php endif; endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-outline-primary" name="action" value="preset" type="submit">Fill in answers</button>
                </div>
                <div class="form-text">Replaces the choices and data types in every step. Names, contact details, stores, audience and security answers are kept.</div>
            </div>
        <?php endif; ?>
        <?= field_text($a, 'app_name', 'Application name') ?>
        <?= field_list($a['stores'], 'stores', 'Publish to', store_names()) ?>
        <?= show_if('stores=google_play', field_text($a, 'package_name', 'Android package name', 'com.example.app')) ?>
        <?= show_if('stores=microsoft_store', field_text($a, 'windows_identity', 'Windows package identity', 'Publisher.AppName', 'Found in Partner Center under Product identity.')) ?>
        <?= question(field_switch($a, 'is_game', 'This is a game'), '<div class="form-text">Adds a step for multiplayer, chat, saves, virtual items and players\' ages.</div>') ?>
        <?= question(field_switch($a, 'is_health', 'This is a health, fitness or medical app, or it uses health data'), '<div class="form-text">Adds a step for the health rules of both stores.</div>') ?>
        <?= field_text($a, 'app_website', 'Application website', 'https://example.com/app', '', 'url') ?>
        <?= field_text($a, 'effective_date', 'Effective date', '', '', 'date') ?>
    <?= $close ?>

    <?= $open('publisher') ?>
        <div class="mb-3">
            <label class="form-label" for="profile_selector">Fill in from a profile</label>
            <select class="form-select" id="profile_selector" data-profile-selector>
                <option value="">Enter manually</option>
                <?php foreach ($profiles as $profile): ?>
                    <option value="<?= h($profile['id']) ?>"><?= h($profile['display_name']) ?><?= $profile['organization'] ? ' - ' . h($profile['organization']) : '' ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?= field_text($a, 'developer_name', 'Author name') ?>
        <?= field_text($a, 'organization', 'Organization name') ?>
        <?= field_text($a, 'contact_email', 'Contact email', '', 'Required. Both stores expect a privacy contact.', 'email') ?>
        <?= field_text($a, 'organization_website', 'Organization website', '', '', 'url') ?>
    <?= $close ?>

    <?= $open('data') ?>
        <?= question(field_switch($a, 'offline', 'The app works fully offline')) ?>
        <?= question(field_choice($a, 'data_mode', 'Does the app, or any SDK in it, collect personal data?')) ?>
        <div class="question-row">
            <?= field_list($a['data_types'], 'data_types', 'Which types does it use? Include data that stays on the device.', DATA_TYPES) ?>
            <?= show_if('data_types=other', field_text($a, 'data_other_details', 'What is the other data?')) ?>
            <?php foreach (DATA_TYPES as $type => $label): ?>
                <div class="follow-up" data-show-if="data_types=<?= h($type) ?>">
                    <div class="row g-2 mb-2">
                        <div class="col-md-7">
                            <label class="form-label" for="purpose_<?= h($type) ?>"><?= h($label) ?>: used to</label>
                            <input class="form-control" id="purpose_<?= h($type) ?>" name="data_purpose[<?= h($type) ?>]" value="<?= h($a['data_purpose'][$type] ?? '') ?>" placeholder="provide app features">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="handling_<?= h($type) ?>">Where it goes</label>
                            <select class="form-select" id="handling_<?= h($type) ?>" name="data_handling[<?= h($type) ?>]">
                                <?php foreach (DATA_HANDLING as $value => $text): ?>
                                    <option value="<?= h($value) ?>"<?= ($a['data_handling'][$type] ?? 'developer') === $value ? ' selected' : '' ?>><?= h($text) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?= show_if('data_types=health|biometric',
            '<div class="form-label">Health and biometric data</div>',
            show_if('data_types=biometric', field_text($a, 'biometric_kinds', 'Which biometric data?', 'a face template made from your photo', 'Do not count fingerprint or face unlock done by the device. That is in the Features step.')),
            field_switch($a, 'sensitive_consent', 'The app asks for explicit consent before using this data'),
            '<div class="form-text">Turn this on only when it is true. The policy will say so.</div>',
            field_text($a, 'sensitive_withdraw', 'Where can users withdraw consent or delete this data?', 'Settings > Privacy > Delete health data', 'The Microsoft Store requires a setting in the app if this data is shared.')) ?>
    <?= $close ?>

    <?= $open('features') ?>
        <?= question(field_switch($a, 'account_registration', 'Users can create an account'), show_if('account_registration=1',
            field_text($a, 'account_methods', 'Sign-in methods', 'email and password, Google sign-in'),
            field_text($a, 'account_deletion_path', 'Where to delete the account in the app', 'Settings > Account > Delete account'),
            field_text($a, 'account_deletion_url', 'Account deletion web page', 'https://example.com/delete-account', 'Google Play requires this page.', 'url'))) ?>
        <?= question(field_switch($a, 'location', 'Uses location'), show_if('location=1',
            field_text($a, 'location_purpose', 'Why is location needed?', 'To show nearby places'),
            field_text($a, 'location_off', 'How can users turn it off?', 'Turn off Location in the app settings', 'The Microsoft Store requires this setting.'))) ?>
        <?= question(field_switch($a, 'biometric_unlock', 'Uses the device\'s fingerprint or face unlock'), '<div class="form-text">For example Android biometric prompt or Windows Hello. The app never sees the fingerprint or face.</div>') ?>
        <?php foreach ([
            'camera' => ['Uses the camera', 'Why is the camera needed?', 'To take a photo for your profile'],
            'microphone' => ['Uses the microphone', 'Why is the microphone needed?', 'To record a voice note'],
            'contacts' => ['Uses contacts', 'Why are contacts needed?', 'To share with someone you choose'],
            'nearby' => ['Uses Bluetooth, local Wi-Fi or nearby devices', 'Why is this needed?', 'To play with someone in the same room'],
            'notifications' => ['Sends notifications', 'What are they for?', 'To remind you of saved tasks'],
            'files' => ['Reads or writes user files', 'Why is file access needed?', 'To open and save your documents'],
        ] as $key => [$label, $why, $example]): ?>
            <?= question(field_switch($a, $key, $label), show_if($key . '=1', field_text($a, $key . '_purpose', $why, $example))) ?>
        <?php endforeach; ?>
        <div class="question-row">
            <?= show_if('stores=google_play', field_text($a, 'android_permissions', 'Android permissions to mention', 'Internet, camera, notifications')) ?>
            <?= show_if('stores=microsoft_store', field_text($a, 'windows_capabilities', 'Windows capabilities to mention', 'Internet (client), webcam, Bluetooth')) ?>
        </div>
    <?= $close ?>

    <?= $open('sharing') ?>
        <?= question(field_choice($a, 'service_provider_mode', 'Do other companies handle user data for you?'), show_if('service_provider_mode=uses_providers',
            field_text($a, 'third_party_services_details', 'Other service providers', 'Hosting provider, email service', 'Separate names with commas. Providers named below are added automatically.'))) ?>
        <?= question(field_switch($a, 'analytics', 'Uses analytics'), show_if('analytics=1', field_text($a, 'analytics_provider', 'Analytics provider', 'Firebase Analytics'))) ?>
        <?= question(field_switch($a, 'crash_reporting', 'Uses crash reporting'), show_if('crash_reporting=1', field_text($a, 'crash_provider', 'Crash reporting provider', 'Sentry'))) ?>
        <?= question(field_switch($a, 'ads', 'Shows ads'), show_if('ads=1',
            field_text($a, 'ad_networks', 'Ad networks', 'Google AdMob'),
            field_switch($a, 'ads_personalized', 'Ads are personalised'),
            field_text($a, 'ads_opt_out', 'How can users opt out of interest-based ads?', 'Reset or delete the advertising ID in device settings'))) ?>
        <?= question(field_switch($a, 'in_app_purchases', 'Has in-app purchases or paid features'), show_if('in_app_purchases=1', field_text($a, 'payment_processor', 'Payment processor', 'Google Play Billing, Microsoft Store'))) ?>
        <?= question(field_switch($a, 'ai', 'Has AI features'), show_if('ai=1',
            field_choice($a, 'ai_processing', 'Where does the AI run?'),
            show_if('ai_processing=cloud',
                field_text($a, 'ai_provider', 'AI provider', 'Name of the AI service'),
                field_text($a, 'ai_data', 'What is sent to it?', 'the text you type'),
                field_choice($a, 'ai_training', 'Is it used to train AI models?')),
            field_text($a, 'ai_report', 'How can users report bad AI output?', 'Tap Report under the response'))) ?>
    <?= $close ?>

    <?= $open('health') ?>
        <?= show_if('data_types=health',
            field_text($a, 'health_kinds', 'Which health information?', 'heart rate, sleep, medication', 'List every kind, including data that stays on the device.'),
            field_list($a['health_sources'], 'health_sources', 'Where does it come from?', [
                'entered' => 'Users enter it', 'sensors' => 'Sensors on the phone or PC', 'wearable' => 'A wearable or other connected device',
                'health_connect' => 'Health Connect (Android)', 'providers' => 'Clinics, hospitals or other health services']),
            field_switch($a, 'health_export', 'Users can export or share their records, for example as a PDF for a doctor')) ?>
        <?= question(field_choice($a, 'health_medical', 'Is the app a medical device?'), show_if('health_medical=medical_device',
            field_text($a, 'health_approval', 'Approval or registration', 'Registered with the Medical Device Authority, no. ...'))) ?>
        <?= question(field_switch($a, 'health_research', 'It is used for health research on people'), show_if('health_research=1',
            field_text($a, 'health_ethics', 'Ethics board that approved the research', 'Name of the ethics board'))) ?>
    <?= $close ?>

    <?= $open('game') ?>
        <?= question(field_choice($a, 'game_multiplayer', 'Multiplayer')) ?>
        <?= question('<div class="form-label">What can other players see?</div>',
            field_switch($a, 'game_display_name', 'Display name'),
            field_switch($a, 'game_avatar', 'Avatar'),
            field_switch($a, 'game_leaderboards', 'Leaderboard scores or achievements'),
            field_switch($a, 'game_ugc', 'Content that players create')) ?>
        <?= question(field_choice($a, 'game_chat', 'Chat'), field_text($a, 'game_report', 'How can players report or block others?', 'Use Report on the player profile')) ?>
        <?= question(field_list($a['game_services'], 'game_services', 'Online game services', ['play_games' => 'Google Play Games', 'xbox' => 'Xbox network', 'other' => 'Other']),
            show_if('game_services=other', field_text($a, 'game_services_other', 'Other game service', 'Name of the service'))) ?>
        <?= question(field_choice($a, 'game_saves', 'Saved games')) ?>
        <?= question(
            field_switch($a, 'game_virtual_currency', 'Virtual currency or items'),
            field_switch($a, 'game_rewarded_ads', 'Rewarded ads'),
            field_switch($a, 'game_loot_boxes', 'Random rewards or loot boxes'),
            show_if('game_loot_boxes=1', field_text($a, 'game_loot_odds', 'Odds, or a link to them', 'https://example.com/odds'))) ?>
        <?= question(
            field_switch($a, 'game_anticheat', 'Anti-cheat checks'),
            field_switch($a, 'game_stats', 'Gameplay statistics used to improve the game')) ?>
    <?= $close ?>

    <?= $open('rights') ?>
        <?= question(field_choice($a, 'audience', 'Who is it for?'), show_if('audience=general', field_switch($a, 'age_screen', 'It asks for the user\'s age and limits data for children'))) ?>
        <?= question(field_choice($a, 'data_retention_mode', 'How long is data kept?'),
            field_list($a['data_retention_components'], 'data_retention_components', 'Also mention', [
                'local_only' => 'Local device storage', 'no_server_storage' => 'No server-side storage', 'delete_on_uninstall' => 'Uninstalling or clearing app data',
                'legal_compliance' => 'Legal or security retention', 'support_records' => 'Support email records']),
            field_text($a, 'data_retention', 'Your own retention statement', 'Deleted accounts are removed within 30 days')) ?>
        <?= question(field_list($a['security_components'], 'security_components', 'Security measures. Tick only what is true.', SECURITY_COMPONENTS),
            field_text($a, 'security_details', 'Your own security statement')) ?>
        <?= question(field_text($a, 'user_controls', 'Privacy controls inside the app', 'You can turn analytics off in Settings > Privacy')) ?>
        <?= question(field_switch($a, 'pdpa', 'Add a section on the Malaysian Personal Data Protection Act (PDPA)'), show_if('pdpa=1',
            field_text($a, 'pdpa_required', 'Which data must users provide, and what happens if they do not?', 'An email address is required to create an account', 'Leave empty to say that providing data is a choice, but some features may not work without it.'),
            field_text($a, 'pdpa_transfer', 'Countries outside Malaysia where data is sent or stored', 'Singapore, United States'),
            field_text($a, 'pdpa_dpo', 'Data protection officer', 'Name or email address'))) ?>
    <?= $close ?>

    <?= $open('finish') ?>
        <?php if ($policyId === 0): ?>
            <label class="form-label" for="style">Display style</label>
            <select class="form-select mb-3" id="style" name="style">
                <?php foreach (POLICY_STYLES as $key => $label): ?>
                    <option value="<?= h($key) ?>"<?= $style === $key ? ' selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <p class="text-secondary">The preview shows the finished text and the store checklist. Nothing is saved yet.</p>
        <button class="btn btn-primary" type="submit"><i class="fa-solid fa-eye"></i> Preview</button>
    <?= $close ?>

    <div class="wizard-buttons" hidden data-wizard-buttons>
        <button class="btn btn-outline-secondary" type="button" data-wizard-back><i class="fa-solid fa-arrow-left"></i> Back</button>
        <button class="btn btn-primary" type="button" data-wizard-next>Next <i class="fa-solid fa-arrow-right"></i></button>
    </div>
</form>
<?php render_footer(); ?>
