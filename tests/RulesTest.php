<?php
declare(strict_types=1);

@include_once dirname(__DIR__) . '/includes/store_rules.php';

function errors_for(array $override): string
{
    return implode("\n", validate_answers(clean_answers(answers($override))));
}

function audit_status(string $content, array $row = []): array
{
    $audit = audit_policy(array_merge(['app_name' => 'Example Racer', 'developer_name' => 'Test Dev', 'organization' => '', 'stores' => 'google_play', 'is_game' => 0, 'answers_json' => '{}', 'answers_version' => 2, 'content' => $content], $row));

    return array_column($audit, 'status', 'key');
}

test('a simple complete policy has no errors', function (): void {
    same('', errors_for([]));
});

test('name, store and contact email are required', function (): void {
    contains('Application name', errors_for(['app_name' => ' ']));
    contains('at least one store', errors_for(['stores' => []]));
    contains('contact email', errors_for(['contact_email' => '']));
    contains('contact email', errors_for(['contact_email' => 'nope']));
});

test('only web addresses are accepted as links', function (): void {
    contains('web address', errors_for(['app_website' => 'javascript:alert(1)']));
    same('', errors_for(['app_website' => 'https://example.test/a']));
});

test('Google Play accounts need a deletion page, Microsoft accounts do not', function (): void {
    $account = ['account_registration' => '1', 'data_mode' => 'collects', 'data_types' => ['email']];
    contains('deletion', errors_for($account));
    same('', errors_for($account + ['stores' => ['microsoft_store']]));
});

test('Microsoft location needs an off switch, Google Play does not', function (): void {
    contains('turn location off', errors_for(['stores' => ['microsoft_store'], 'location' => '1']));
    same('', errors_for(['location' => '1']));
});

test('ads need networks and an opt-out', function (): void {
    $ads = ['ads' => '1', 'data_mode' => 'collects', 'data_types' => ['ad_id'], 'data_handling' => ['ad_id' => 'shared'], 'service_provider_mode' => 'uses_providers'];
    contains('opt out', errors_for($ads + ['ad_networks' => 'Example Ads']));
    contains('ad network', errors_for($ads + ['ads_opt_out' => 'x']));
});

test('fully offline contradicts each online feature', function (): void {
    $cases = [
        ['ads' => '1'], ['analytics' => '1'], ['crash_reporting' => '1'], ['account_registration' => '1'],
        ['ai' => '1', 'ai_processing' => 'cloud'],
        ['is_game' => '1', 'game_multiplayer' => 'online'], ['is_game' => '1', 'game_saves' => 'cloud'],
        ['is_game' => '1', 'game_services' => ['xbox']],
    ];
    foreach ($cases as $case) {
        contains('fully offline', errors_for($case + ['offline' => '1']), json_encode($case));
    }
});

test('offline allows on-device AI and local multiplayer', function (): void {
    same('', errors_for(['offline' => '1', 'ai' => '1', 'ai_processing' => 'on_device', 'is_game' => '1', 'game_multiplayer' => 'local', 'game_saves' => 'device']));
});

test('hidden game answers do not trigger contradictions', function (): void {
    same('', errors_for(['offline' => '1', 'game_multiplayer' => 'online']));
});

test('no providers contradicts ads, analytics and cloud AI', function (): void {
    foreach ([['ads' => '1'], ['analytics' => '1'], ['ai' => '1', 'ai_processing' => 'cloud']] as $case) {
        contains('no service providers', errors_for($case + ['service_provider_mode' => 'no_providers']));
    }
});

test('collects nothing contradicts data that leaves the device', function (): void {
    contains('collects no data', errors_for(['data_mode' => 'none', 'data_types' => ['email'], 'data_handling' => ['email' => 'developer']]));
    contains('collects no data', errors_for(['data_mode' => 'none', 'analytics' => '1']));
    same('', errors_for(['data_mode' => 'none', 'data_types' => ['photos'], 'data_handling' => ['photos' => 'device']]));
});

test('collects data needs at least one type', function (): void {
    contains('at least one type of data', errors_for(['data_mode' => 'collects']));
});

test('children cannot be shown personalised ads', function (): void {
    contains('personalised ads', errors_for(['audience' => 'children', 'ads' => '1', 'ads_personalized' => '1']));
    contains('personalised ads', errors_for(['audience' => 'general', 'ads' => '1', 'ads_personalized' => '1']));
    lacks('personalised ads', errors_for(['audience' => 'general', 'age_screen' => '1', 'ads' => '1', 'ads_personalized' => '1']));
});

test('children-only Google Play apps cannot use location or an advertising ID', function (): void {
    contains('location', errors_for(['audience' => 'children', 'location' => '1']));
    contains('advertising ID', errors_for(['audience' => 'children', 'data_mode' => 'collects', 'data_types' => ['ad_id'], 'data_handling' => ['ad_id' => 'shared']]));
    lacks('advertising ID', errors_for(['stores' => ['microsoft_store'], 'audience' => 'children', 'data_mode' => 'collects', 'data_types' => ['ad_id']]));
});

test('generated text passes its own audit for every store', function (): void {
    foreach ([['google_play'], ['microsoft_store'], ['google_play', 'microsoft_store']] as $stores) {
        $full = clean_answers(answers([
            'stores' => $stores, 'account_registration' => '1', 'account_deletion_url' => 'https://example.test/d',
            'location' => '1', 'location_off' => 'Turn it off in Settings.', 'ads' => '1', 'ad_networks' => 'Example Ads',
            'ads_opt_out' => 'Opt out in device settings.', 'data_mode' => 'collects', 'data_types' => ['email'],
            'data_handling' => ['email' => 'developer'], 'service_provider_mode' => 'uses_providers',
        ]));
        same([], validate_answers($full));
        $status = audit_status(generate_policy_content($full), ['stores' => implode(',', $stores), 'answers_json' => json_encode($full)]);
        same(['found'], array_values(array_unique($status)), implode(',', $stores) . json_encode($status));
    }
});

test('audit of an old-style policy names the missing topics', function (): void {
    $status = audit_status("# Privacy Policy for Example Racer\n\n## Introduction\n\nTest Dev operates Example Racer for Android.\n\n## Information We Collect\n\nNothing.\n\n## Contact Us\n\n- Email: a@example.test\n");
    same('found', $status['identity']);
    same('found', $status['data']);
    same('found', $status['contact']);
    same('missing', $status['security']);
    same('missing', $status['retention']);
    same('missing', $status['controls']);
});

test('audit flags Android wording in a Windows-only policy', function (): void {
    same('mismatch', audit_status('Example Racer for Android', ['stores' => 'microsoft_store'])['platform']);
    same('found', audit_status('Example Racer for Windows', ['stores' => 'microsoft_store'])['platform']);
    same('mismatch', audit_status('Example Racer for Windows', ['stores' => 'google_play'])['platform']);
});

test('audit checks feature topics only when the feature is used', function (): void {
    same(false, isset(audit_status('x')['account_deletion']));
    same('missing', audit_status('x', ['answers_json' => '{"account_registration":"1"}'])['account_deletion']);
    same('missing', audit_status('x', ['stores' => 'microsoft_store', 'answers_json' => '{"location":"1"}'])['location_off']);
});

test('audit survives unreadable saved answers', function (): void {
    same('missing', audit_status('x', ['answers_json' => 'not json'])['security']);
});

test('suggested section uses the policy own details', function (): void {
    $row = ['app_name' => 'Example Racer', 'stores' => 'microsoft_store', 'is_game' => 0, 'answers_json' => '{}', 'answers_version' => 1, 'content' => 'x', 'developer_name' => 'Test Dev', 'organization' => '', 'contact_email' => 'dev@example.test'];
    $text = suggested_section($row, 'security');
    check(str_starts_with($text, "## Security\n\n"), 'starts with heading');
    contains('dev@example.test', suggested_section($row, 'contact'));
    same('', suggested_section($row, 'platform'));
});

test('every rule cites a source and a check date', function (): void {
    foreach (STORE_RULES as $key => $rule) {
        foreach ($rule['sources'] as $store => $url) {
            check((isset(STORES[$store]) || $store === 'pdpa') && str_starts_with($url, 'https://'), $key);
        }
        check(preg_match('/^\d{4}-\d\d-\d\d$/', $rule['checked']) === 1, $key);
    }
});

test('reminders cover console steps a policy cannot satisfy', function (): void {
    $text = implode("\n", store_reminders(clean_answers(answers(['stores' => ['google_play', 'microsoft_store'], 'account_registration' => '1', 'ai' => '1', 'is_game' => '1', 'game_loot_boxes' => '1']))));
    foreach (['Play Console', 'Partner Center', 'Data safety', 'odds', 'generative AI'] as $needle) {
        contains($needle, $text);
    }
    lacks('Partner Center', implode("\n", store_reminders(clean_answers(answers()))));
});

test('rewarded ads in a game count as ads', function (): void {
    contains('Rewarded ads', errors_for(['is_game' => '1', 'game_rewarded_ads' => '1']));
    lacks('Rewarded ads', errors_for(['is_game' => '1', 'game_rewarded_ads' => '1', 'ads' => '1']));
    same('', errors_for(['game_rewarded_ads' => '1']));
});

test('shared data needs a named recipient', function (): void {
    $shared = ['data_mode' => 'collects', 'data_types' => ['email'], 'data_handling' => ['email' => 'shared']];
    contains('Name the companies', errors_for($shared));
    contains('Name the companies', errors_for($shared + ['service_provider_mode' => 'uses_providers']));
    same('', errors_for($shared + ['service_provider_mode' => 'uses_providers', 'third_party_services_details' => 'Example Host']));
});

test('an offline app cannot send data', function (): void {
    $data = ['offline' => '1', 'data_mode' => 'collects', 'data_types' => ['email']];
    contains('fully offline', errors_for($data + ['data_handling' => ['email' => 'developer']]));
    same('', errors_for($data + ['data_handling' => ['email' => 'device']]));
});

test('chat, player content and leaderboards count as online unless play is local', function (): void {
    foreach (['game_chat' => 'text', 'game_ugc' => '1', 'game_leaderboards' => '1'] as $key => $value) {
        contains('fully offline', errors_for(['is_game' => '1', 'offline' => '1', $key => $value]));
        contains('collects no data', errors_for(['is_game' => '1', $key => $value]));
        lacks('service providers', errors_for(['is_game' => '1', $key => $value]));
        same('', errors_for(['is_game' => '1', 'offline' => '1', 'game_multiplayer' => 'local', $key => $value]));
    }
});

test('no draft is offered when the policy already has that heading', function (): void {
    $row = ['app_name' => 'Example Maps', 'stores' => 'microsoft_store', 'answers_version' => 2, 'answers_json' => json_encode(answers(['location' => '1'])), 'content' => 'Text'];
    contains('## Location Information', suggested_section($row, 'location_off'));
    $row['content'] = "## Location Information\r\n\r\nWe use location.\r\n";
    same('', suggested_section($row, 'location_off'));
});

test('data that goes only to a provider needs a named recipient and is not offline', function (): void {
    $a = ['data_mode' => 'collects', 'data_types' => ['usage'], 'data_handling' => ['usage' => 'provider']];
    contains('Name the companies', implode(' ', validate_answers(clean_answers(answers($a)))));
    same([], validate_answers(clean_answers(answers($a + ['service_provider_mode' => 'uses_providers', 'third_party_services_details' => 'Example Host']))));
    contains('fully offline', implode(' ', validate_answers(clean_answers(answers($a + ['offline' => '1'])))));
});
