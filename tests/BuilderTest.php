<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/policy_builder.php';

test('Android policy names Google Play and not Windows', function (): void {
    $text = generate_policy_content(answers());
    contains("# Privacy Policy for Example Racer\n", $text);
    contains('Effective date: 2026-05-01', $text);
    contains('operates Example Racer for Android', $text);
    contains('Google Play', $text);
    lacks('Windows', $text);
});

test('Microsoft Store policy never says Android', function (): void {
    $text = generate_policy_content(answers(['stores' => ['microsoft_store'], 'windows_identity' => 'Test.Racer']));
    contains('operates Example Racer for Windows', $text);
    contains('Microsoft Store', $text);
    lacks('Android', $text);
    lacks('Google', $text);
});

test('dual store policy names both platforms', function (): void {
    contains('for Android and Windows', generate_policy_content(answers(['stores' => ['google_play', 'microsoft_store']])));
});

test('an app that collects nothing still gets every required section', function (): void {
    $text = generate_policy_content(answers());
    foreach (['Information We Collect', 'Sharing and Service Providers', 'Data Retention and Deletion', 'Security', 'Your Choices and Controls', "Children's Privacy", 'Contact Us'] as $title) {
        contains('## ' . $title . "\n", $text);
    }
    contains('does not collect or share personal information', $text);
});

test('each data type states purpose and where it goes', function (): void {
    $text = generate_policy_content(answers([
        'data_mode' => 'collects',
        'data_types' => ['email', 'photos', 'usage'],
        'data_purpose' => ['email' => 'sign in and recover your account', 'photos' => 'set your avatar'],
        'data_handling' => ['email' => 'developer', 'photos' => 'device', 'usage' => 'shared'],
    ]));
    contains('- Email address: used to sign in and recover your account. Sent to us.', $text);
    contains('- Photos or videos: used to set your avatar. Stays on your device.', $text);
    contains('- App activity and usage: used to provide app features. Sent to us and shared with the third parties named in this policy.', $text);
});

test('custom data type uses the entered name', function (): void {
    $text = generate_policy_content(answers(['data_mode' => 'collects', 'data_types' => ['other'], 'data_other_details' => 'Car registration number', 'data_handling' => ['other' => 'developer']]));
    contains('- Car registration number: ', $text);
});

test('accounts explain both ways to delete', function (): void {
    $text = generate_policy_content(answers(['account_registration' => '1', 'account_methods' => 'email and password', 'account_deletion_path' => 'Settings > Account > Delete', 'account_deletion_url' => 'https://example.test/delete']));
    contains('## Account Registration and Deletion', $text);
    contains('Settings > Account > Delete', $text);
    contains('https://example.test/delete', $text);
    contains('also deletes the data linked to it', $text);
});

test('location section says how to turn it off', function (): void {
    $text = generate_policy_content(answers(['location' => '1', 'location_purpose' => 'To show nearby tracks', 'location_off' => 'Use Settings > Map > Location.']));
    contains('To show nearby tracks.', $text);
    contains('Use Settings > Map > Location.', $text);
});

test('ads section covers data sent and opting out', function (): void {
    $text = generate_policy_content(answers(['ads' => '1', 'ad_networks' => 'Example Ads', 'ads_personalized' => '1', 'ads_opt_out' => 'Reset the advertising ID in device settings.']));
    contains('sent to Example Ads', $text);
    contains('personalised', $text);
    contains('Reset the advertising ID in device settings.', $text);
    lacks('personalised', generate_policy_content(answers(['ads' => '1', 'ad_networks' => 'Example Ads', 'ads_opt_out' => 'x'])), 'non-personalised ads');
});

test('AI section separates cloud from on-device', function (): void {
    $cloud = generate_policy_content(answers(['ai' => '1', 'ai_processing' => 'cloud', 'ai_provider' => 'Example AI', 'ai_data' => 'the text you type', 'ai_training' => 'no', 'ai_report' => 'Tap Report under a reply.']));
    contains('sends the text you type to Example AI', $cloud);
    contains('not used to train', $cloud);
    contains('Tap Report under a reply.', $cloud);
    $device = generate_policy_content(answers(['ai' => '1', 'ai_processing' => 'on_device']));
    contains('runs on your device', $device);
    lacks('sends', explode('##', explode('## AI Features', $device)[1])[0]);
});

test('providers named in features are listed as recipients', function (): void {
    $text = generate_policy_content(answers(['service_provider_mode' => 'uses_providers', 'analytics' => '1', 'analytics_provider' => 'Example Stats', 'ads' => '1', 'ad_networks' => 'Example Ads']));
    contains('- Example Stats', $text);
    contains('- Example Ads', $text);
    lacks('does not use third-party', $text);
});

test('game answers add nothing unless the app is a game', function (): void {
    $text = generate_policy_content(answers(['game_multiplayer' => 'online', 'game_chat' => 'voice']));
    lacks('Gameplay', $text);
    lacks('voice', $text);
});

test('game section covers only the features used', function (): void {
    $text = generate_policy_content(answers([
        'is_game' => '1', 'game_multiplayer' => 'online', 'game_display_name' => '1', 'game_chat' => 'text',
        'game_report' => 'Use the Report button on a profile.', 'game_saves' => 'cloud', 'game_loot_boxes' => '1',
        'game_loot_odds' => 'https://example.test/odds', 'game_services' => ['play_games'],
    ]));
    contains('## Gameplay and Online Features', $text);
    contains('display name', $text);
    contains('Use the Report button on a profile.', $text);
    contains('https://example.test/odds', $text);
    contains('Google Play Games', $text);
    lacks('Xbox', $text);
    lacks('anti-cheat', $text);
    lacks('rewarded', $text);
});

test('local multiplayer is described for an offline game', function (): void {
    $text = generate_policy_content(answers(['is_game' => '1', 'offline' => '1', 'game_multiplayer' => 'local']));
    contains('Bluetooth or local Wi-Fi', $text);
    contains('works offline', $text);
});

test('Xbox network adds its data rules', function (): void {
    $text = generate_policy_content(answers(['stores' => ['microsoft_store'], 'is_game' => '1', 'game_services' => ['xbox']]));
    contains('unlink', $text);
    contains('not shared with advertising', $text);
});

test('children wording follows the audience', function (): void {
    contains('not directed to children under 13', generate_policy_content(answers()));
    contains('parent or guardian', generate_policy_content(answers(['audience' => 'children'])));
    contains('age', generate_policy_content(answers(['audience' => 'general', 'age_screen' => '1'])));
});

test('line breaks in a field cannot create a new heading', function (): void {
    $text = generate_policy_content(answers(['location' => '1', 'location_purpose' => "Maps\n\n## Fake heading", 'app_name' => "Exa\nmple"]));
    lacks("\n## Fake heading", $text);
    contains('# Privacy Policy for Exa mple', $text);
});

test('old answers are mapped for the new wizard', function (): void {
    $new = normalize_answers(['camera_microphone' => '1', 'camera_microphone_purpose' => 'To take photos', 'children_privacy_mode' => 'directed_with_consent', 'service_provider_mode' => 'offline_no_data', 'data_retention_mode' => 'no_section', 'collects_personal_info' => '1', 'personal_info_details' => 'Call sign'], 1);
    same('1', $new['camera']);
    same('1', $new['microphone']);
    same('To take photos', $new['camera_purpose']);
    same('children', $new['audience']);
    same('1', $new['offline']);
    same('no_providers', $new['service_provider_mode']);
    same(['other'], $new['data_types']);
    same('Call sign', $new['data_other_details']);
    same('collects', $new['data_mode']);
});

test('new answers pass through mapping unchanged', function (): void {
    $answers = clean_answers(answers(['audience' => 'children']));
    same($answers, normalize_answers($answers, 2));
});

test('cleaning drops unknown keys and unknown choices', function (): void {
    $clean = clean_answers(answers(['csrf_token' => 'x', 'stores' => ['google_play', 'steam'], 'data_types' => ['email', 'bogus'], 'audience' => 'bogus', 'data_purpose' => ['email' => " a\nb ", 'bogus' => 'x']]));
    same(false, isset($clean['csrf_token']));
    same(['google_play'], $clean['stores']);
    same(['email'], $clean['data_types']);
    same('not_directed', $clean['audience']);
    same(['email' => 'a b'], $clean['data_purpose']);
});

test('sharing wording allows for a payment processor', function (): void {
    $text = generate_policy_content(answers(['in_app_purchases' => '1', 'payment_processor' => 'Example Pay']));
    contains('Apart from the purchase processing described above', $text);
    lacks('Apart from the purchase', generate_policy_content(answers()));
});

test('web and email addresses in a policy are links', function (): void {
    same('<ul><li>Email: <a href="mailto:dev@example.test" rel="nofollow noopener">dev@example.test</a></li></ul>', render_policy_content('- Email: dev@example.test'));
    same('<p>See <a href="https://example.test/a?b=1&amp;c=2" rel="nofollow noopener">https://example.test/a?b=1&amp;c=2</a>.</p>', render_policy_content('See https://example.test/a?b=1&c=2.'));
    same('<p>(<a href="https://example.test/x" rel="nofollow noopener">https://example.test/x</a>)</p>', render_policy_content('(https://example.test/x)'));
    same('<p><a href="https://example.test/w_(a)" rel="nofollow noopener">https://example.test/w_(a)</a></p>', render_policy_content('https://example.test/w_(a)'));
    same(1, substr_count(render_policy_content('https://example.test/me@example.test'), '<a '), 'one link for an address holding an @');
});

test('only web and email addresses become links, and the text is still escaped', function (): void {
    foreach (['javascript:alert(1)', 'data:text/html,x', 'ftp://example.test', 'an @ sign', 'https://'] as $text) {
        lacks('<a ', render_policy_content($text), $text);
    }
    $html = render_policy_content('<b>x</b> https://example.test/"onclick="x <script>');
    lacks('<b>', $html);
    lacks('<script', $html);
    lacks('"onclick', $html);
    contains('&lt;b&gt;', $html);
    same('<p>' . h("caf\xE9 https://example.test") . '</p>', render_policy_content("caf\xE9 https://example.test"), 'broken encoding is handled as before');
});

test('links do not change the words a visitor reads', function (): void {
    $text = generate_policy_content(clean_answers(answers(['organization_website' => 'https://example.test/', 'account_registration' => '1', 'account_deletion_url' => 'https://example.test/delete?a=1&b=2'])));
    $lines = array_filter(array_map(static fn (string $line): string => (string) preg_replace('/^(#{1,2}|-) /', '', trim($line)), explode("\n", $text)), 'strlen');
    $seen = html_entity_decode(strip_tags((string) preg_replace('~</(p|li|h1|h2)>~', "\n", render_policy_content($text))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    same(implode("\n", $lines), trim($seen));
});

test('dates are easy to read and keep the exact time for machines', function (): void {
    same('<time datetime="2026-02-02 11:00:00">2 February 2026</time>', time_tag('2026-02-02 11:00:00', 'j F Y'));
    same('<time datetime="2026-02-02 11:00:00">2 Feb 2026, 11:00</time>', time_tag('2026-02-02 11:00:00'));
    same('&lt;odd&gt;', time_tag('<odd>'));
    same('', time_tag(''));
});
