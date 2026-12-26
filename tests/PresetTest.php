<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/policy_builder.php';
require_once dirname(__DIR__) . '/includes/store_rules.php';

/* What an administrator still has to type after choosing a preset. */
function preset_filled(string $key, array $stores): array
{
    return array_merge(apply_preset(clean_answers(answers(['stores' => $stores])), $key), [
        'ad_networks' => 'Example Ads',
        'ads_opt_out' => 'Turn it off in Settings',
        'account_deletion_url' => 'https://example.test/delete',
        'health_kinds' => 'weight and sleep',
        'sensitive_consent' => '1',
        'security_components' => ['encrypted_transit'],
    ]);
}

test('every preset gives a policy that passes both stores once the details are typed', function (): void {
    foreach (array_keys(WIZARD_PRESETS) as $key) {
        foreach ([['google_play'], ['microsoft_store'], ['google_play', 'microsoft_store']] as $stores) {
            $a = preset_filled($key, $stores);
            same([], validate_answers($a), $key);
            $audit = audit_policy(['app_name' => $a['app_name'], 'stores' => implode(',', $stores), 'is_game' => (int) $a['is_game'], 'answers_json' => json_encode($a), 'answers_version' => ANSWERS_VERSION, 'content' => generate_policy_content($a)]);
            same(0, audit_problem_count($audit), $key);
        }
    }
});

test('a preset only sets answers the wizard knows', function (): void {
    foreach (WIZARD_PRESETS as $key => $preset) {
        $clean = clean_answers($preset['answers']);
        foreach ($preset['answers'] as $name => $value) {
            same($value, $clean[$name] ?? null, $key . ' ' . $name);
        }
    }
});

test('a preset keeps typed text, stores, audience and security answers', function (): void {
    $before = clean_answers(answers(['app_name' => 'Typed Name', 'stores' => ['microsoft_store'], 'audience' => 'children', 'security_components' => ['encrypted_transit'], 'user_controls' => 'Use Settings']));
    $after = apply_preset($before, 'online_game');
    foreach (['app_name', 'stores', 'audience', 'security_components', 'user_controls', 'effective_date', 'contact_email'] as $name) {
        same($before[$name], $after[$name], $name);
    }
    same('1', $after['is_game']);
    same('online', $after['game_multiplayer']);
});

test('a second preset replaces the first one completely', function (): void {
    $start = clean_answers(answers());
    foreach (array_keys(WIZARD_PRESETS) as $first) {
        $after = apply_preset(apply_preset($start, $first), 'offline_app');
        same(generate_policy_content(apply_preset($start, 'offline_app')), generate_policy_content($after), $first);
    }
});

test('offline presets send nothing and ad presets do not understate what ads collect', function (): void {
    foreach (['offline_app', 'offline_game', 'nearby_game'] as $key) {
        $a = apply_preset(clean_answers(answers()), $key);
        same([], online_features($a), $key);
        contains('does not collect or share personal information', generate_policy_content($a), $key);
    }
    foreach (['ads_app', 'ads_game'] as $key) {
        $text = generate_policy_content(preset_filled($key, ['google_play']));
        foreach (['- Advertising ID', '- Device identifiers', '- Approximate location', '- App activity and usage', '- Crash logs and diagnostics', 'may be personalised', '- Example Ads'] as $words) {
            contains($words, $text, $key);
        }
    }
});

test('details a preset cannot know are left for the administrator', function (): void {
    $start = clean_answers(answers());
    contains('Name each ad network', implode(' ', validate_answers(apply_preset($start, 'ads_app'))));
    contains('account deletion', implode(' ', validate_answers(apply_preset($start, 'account_app'))));
});

test('an unknown preset changes nothing', function (): void {
    $a = clean_answers(answers(['camera' => '1']));
    same($a, apply_preset($a, 'nonsense'));
});

test('ad and AI presets say the data goes to the provider and not to us', function (): void {
    foreach (['ads_app', 'ads_game', 'ai_app'] as $key) {
        $text = generate_policy_content(preset_filled($key, ['google_play']));
        contains('Sent directly to a third party named in this policy, not to us.', $text, $key);
        lacks('Sent to us', $text, $key);
    }
});
