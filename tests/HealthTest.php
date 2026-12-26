<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/store_rules.php';

/* A health app that passes every check. Tests change one thing at a time. */
function health_answers(array $override = []): array
{
    return clean_answers(array_merge(answers([
        'app_name' => 'Example Pulse',
        'data_mode' => 'collects',
        'data_types' => ['health'],
        'data_purpose' => ['health' => 'show your trends'],
        'data_handling' => ['health' => 'developer'],
        'security_components' => ['encrypted_transit'],
        'is_health' => '1',
        'health_kinds' => 'heart rate and sleep',
        'health_sources' => ['entered'],
        'sensitive_consent' => '1',
    ]), $override));
}

function health_errors(array $override): string
{
    return implode("\n", validate_answers(health_answers($override)));
}

function health_text(array $override = []): string
{
    return generate_policy_content(health_answers($override));
}

const BIOMETRIC_ONLY = ['is_health' => '', 'health_kinds' => '', 'health_sources' => [], 'data_types' => ['biometric'], 'data_handling' => ['biometric' => 'developer'], 'biometric_kinds' => 'a face template'];

test('health section says what is used, where it comes from, and how consent works', function (): void {
    same('', health_errors([]));
    $text = health_text(['health_sources' => ['entered', 'sensors', 'wearable'], 'sensitive_withdraw' => 'Settings > Privacy > Delete health data']);
    contains('## Health and Fitness Information', $text);
    contains('heart rate and sleep', $text);
    contains('information you enter, sensors on your device, and wearables or other devices you connect', $text);
    contains('explicit consent before', $text);
    contains('Settings > Privacy > Delete health data.', $text);
});

test('apps that are not about health get no health wording', function (): void {
    $text = generate_policy_content(answers(['health_medical' => 'medical_device', 'health_kinds' => 'heart rate', 'biometric_kinds' => 'x']));
    foreach (['Health', 'medical', 'Biometric', 'PDPA', 'heart rate'] as $word) {
        lacks($word, $text);
    }
});

test('a health app that uses no health data gets the medical wording only', function (): void {
    $a = answers(['is_health' => '1']);
    same([], validate_answers(clean_answers($a)));
    $text = generate_policy_content($a);
    contains('is not a medical device', $text);
    contains('healthcare professional', $text);
    lacks('explicit consent', $text);
});

test('a regulated medical device never carries the not a medical device disclaimer', function (): void {
    $text = health_text(['health_medical' => 'medical_device', 'health_approval' => 'Registered with Example Authority, no. 123']);
    contains('is a regulated medical device', $text);
    contains('Registered with Example Authority, no. 123.', $text);
    lacks('is not a medical device', $text);
    contains('healthcare professional', $text);
});

test('Health Connect wording follows its limited use rules and is for Android only', function (): void {
    $text = health_text(['health_sources' => ['health_connect']]);
    contains('Health Connect', $text);
    contains('not sold', $text);
    contains('advertising', $text);
    contains('credit', $text);
    lacks('Health Connect', health_text(['health_sources' => ['health_connect'], 'stores' => ['microsoft_store']]));
});

test('health research explains consent and ethics approval', function (): void {
    $text = health_text(['health_research' => '1', 'health_ethics' => 'Example Ethics Board']);
    contains('informed consent', $text);
    contains('Example Ethics Board', $text);
    lacks('research', health_text());
});

test('biometric data has its own section', function (): void {
    same('', health_errors(BIOMETRIC_ONLY));
    $text = health_text(BIOMETRIC_ONLY);
    contains('## Biometric Data', $text);
    contains('a face template', $text);
    contains('explicit consent before', $text);
    lacks('## Health', $text);
});

test('data that stays on the device is deleted on the device, not by asking us', function (): void {
    $text = health_text(['data_handling' => ['health' => 'device']]);
    contains('delete this information at any time by clearing the app data or uninstalling', $text);
    lacks('or ask us to delete this information', $text);
    contains('or ask us to delete this information', health_text());
});

test('unlocking with the device fingerprint or face is not collecting biometric data', function (): void {
    $a = answers(['biometric_unlock' => '1', 'offline' => '1']);
    same([], validate_answers(clean_answers($a)));
    $text = generate_policy_content($a);
    contains('never receives or stores your fingerprint or face data', $text);
    lacks('## Biometric Data', $text);
});

test('unlock wording does not deny biometric data that the app does collect', function (): void {
    lacks('never receives', health_text(BIOMETRIC_ONLY + ['biometric_unlock' => '1']));
});

test('health and biometric data need consent and a description', function (): void {
    contains('explicit consent', health_errors(['sensitive_consent' => '']));
    contains('explicit consent', health_errors(['sensitive_consent' => ''] + BIOMETRIC_ONLY));
    contains('which health information', health_errors(['health_kinds' => '']));
    contains('which biometric data', health_errors(['biometric_kinds' => ''] + BIOMETRIC_ONLY));
});

test('health data needs the health questions, and health sources need health data', function (): void {
    contains('Turn on', health_errors(['is_health' => '']));
    contains('tick "Health or fitness information"', health_errors(['data_types' => ['email'], 'data_handling' => ['email' => 'developer'], 'health_sources' => ['sensors']]));
});

test('health and biometric data that leaves the device must be encrypted', function (): void {
    contains('encrypted in transit', health_errors(['security_components' => []]));
    contains('encrypted in transit', health_errors(['security_components' => []] + BIOMETRIC_ONLY));
    same('', health_errors(['security_components' => [], 'data_handling' => ['health' => 'device']]));
});

test('health data cannot go to an ad network alone', function (): void {
    $ads = ['ads' => '1', 'ad_networks' => 'Example Ads', 'ads_opt_out' => 'x', 'service_provider_mode' => 'uses_providers', 'data_handling' => ['health' => 'shared']];
    contains('ad network', health_errors($ads));
    same('', health_errors($ads + ['third_party_services_details' => 'Example Host']));
    same('', health_errors(['data_handling' => ['health' => 'developer']] + $ads));
});

test('the Microsoft Store needs a way to withdraw consent once data is shared', function (): void {
    $shared = ['stores' => ['microsoft_store'], 'data_handling' => ['health' => 'shared'], 'service_provider_mode' => 'uses_providers', 'third_party_services_details' => 'Example Clinic'];
    contains('withdraw consent', health_errors($shared));
    same('', health_errors($shared + ['sensitive_withdraw' => 'Settings > Privacy']));
    same('', health_errors(['stores' => ['google_play']] + $shared));
});

test('Health Connect is refused for apps made only for children', function (): void {
    contains('Health Connect', health_errors(['audience' => 'children', 'health_sources' => ['health_connect']]));
    lacks('Health Connect', health_errors(['audience' => 'general', 'health_sources' => ['health_connect']]));
});

test('PDPA section covers the notice, sensitive data and rights', function (): void {
    $text = health_text(['pdpa' => '1', 'pdpa_required' => 'Heart rate is needed for trends', 'pdpa_transfer' => 'Singapore', 'pdpa_dpo' => 'dpo@example.test']);
    foreach (['Personal Data Protection Act 2010', 'sensitive personal data', 'access', 'correct', 'withdraw', 'another data controller', 'Heart rate is needed for trends.', 'outside Malaysia: Singapore.', 'dpo@example.test'] as $words) {
        contains($words, $text);
    }
    lacks('PDPA', health_text());
});

test('PDPA section names only the sensitive data in use', function (): void {
    $section = static fn (array $a): string => explode("\n## ", explode('## Malaysia', generate_policy_content($a))[1])[0];
    lacks('iometric', $section(health_answers(['pdpa' => '1'])));
    contains('Biometric data is sensitive personal data', $section(health_answers(BIOMETRIC_ONLY + ['pdpa' => '1'])));
    lacks('sensitive personal data', $section(clean_answers(answers(['pdpa' => '1']))));
});

test('checklist looks for health, biometric and PDPA topics only when they apply', function (): void {
    $row = static fn (array $a, string $content): array => ['app_name' => 'Example Pulse', 'stores' => implode(',', $a['stores']), 'is_game' => 0, 'answers_json' => json_encode($a), 'answers_version' => 2, 'content' => $content];
    $status = static fn (array $a, string $content): array => array_column(audit_policy($row($a, $content)), 'status', 'key');
    $all = health_answers(['data_types' => ['health', 'biometric'], 'biometric_kinds' => 'a face template', 'data_handling' => ['health' => 'developer', 'biometric' => 'developer'], 'pdpa' => '1']);
    same([], validate_answers($all));
    foreach (['health', 'biometric', 'pdpa'] as $key) {
        same('missing', $status($all, 'x')[$key], $key);
        same('found', $status($all, generate_policy_content($all))[$key], $key);
        same(false, isset($status(clean_answers(answers()), 'x')[$key]), $key);
        check(suggested_section($row($all, 'x'), $key) !== '', $key);
    }
});

test('a policy saved before 2.3.0 with health data is flagged', function (): void {
    $row = ['app_name' => 'Example Pulse', 'stores' => 'google_play', 'is_game' => 0, 'answers_version' => 2, 'answers_json' => '{"data_mode":"collects","data_types":["health"]}', 'content' => 'x'];
    same('missing', array_column(audit_policy($row), 'status', 'key')['health']);
    contains('## Health and Fitness Information', suggested_section($row, 'health'));
});

test('reminders list the health steps outside the policy', function (): void {
    $list = static fn (array $a): string => implode("\n", store_reminders($a));
    contains('Health apps declaration', $list(clean_answers(answers())));
    $text = $list(health_answers(['health_sources' => ['health_connect'], 'pdpa' => '1', 'stores' => ['google_play', 'microsoft_store']]));
    foreach (['not a medical device', 'Health Connect', 'Bahasa Malaysia', '72 hours', 'data protection officer', 'Microsoft Store: collect health'] as $words) {
        contains($words, $text);
    }
    contains('as a medical device', $list(health_answers(['health_medical' => 'medical_device'])));
    lacks('Bahasa Malaysia', $list(health_answers()));
});

test('health presets keep on-device data on the device', function (): void {
    $text = generate_policy_content(apply_preset(clean_answers(answers()), 'health_device_app'));
    contains('Stays on your device.', $text);
    lacks('Sent to us', $text);
    contains('explicit consent', implode(' ', validate_answers(apply_preset(clean_answers(answers()), 'health_account_app'))));
});

/* Blood pressure journal: the three ways such an app usually keeps readings. */
const JOURNAL_ON_DEVICE = ['data_mode' => 'none', 'offline' => '1', 'data_handling' => ['health' => 'device'], 'pdpa' => '1'];
const JOURNAL_BACKUP = ['data_handling' => ['health' => 'provider'], 'service_provider_mode' => 'uses_providers', 'third_party_services_details' => 'Google Drive', 'pdpa' => '1'];

test('data held only by another company is not offered for deletion by us', function (): void {
    same('', health_errors(JOURNAL_BACKUP));
    $text = health_text(JOURNAL_BACKUP);
    lacks('or ask us to delete this information', $text);
    contains('We do not hold this information', $text);
});

test('users exporting their own records is described and fits an offline app', function (): void {
    same('', health_errors(JOURNAL_ON_DEVICE + ['health_export' => '1']));
    $text = health_text(JOURNAL_ON_DEVICE + ['health_export' => '1']);
    contains('You can export or share your records', $text);
    contains('only to the people or apps you choose', $text);
    lacks('export', health_text(JOURNAL_ON_DEVICE));
});

test('PDPA rights for on-device data point to the app, not to records we do not have', function (): void {
    $text = health_text(JOURNAL_ON_DEVICE);
    contains('We have no copy that we could show you, correct, or send elsewhere', $text);
    lacks('We process sensitive personal data only', $text);
    lacks('send it to another data controller', $text);
    contains('send it to another data controller', health_text(['pdpa' => '1']));
});

test('on-device health apps are warned about Android automatic backup', function (): void {
    $list = static fn (array $a): string => implode("\n", store_reminders(health_answers($a)));
    contains('Auto Backup', $list(JOURNAL_ON_DEVICE));
    lacks('Auto Backup', $list(['stores' => ['microsoft_store']] + JOURNAL_ON_DEVICE));
    lacks('Auto Backup', $list([]));
});
