<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/policy_options.php';

/* Finish a sentence the administrator typed. */
function sentence(string $text, string $default = ''): string
{
    $text = $text !== '' ? $text : $default;
    if ($text === '') {
        return '';
    }
    if (preg_match('~^https?://~i', $text) !== 1) {
        $text = mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    // A full stop straight after a web address would become part of the link.
    if (preg_match('/[.!?]$/u', $text) === 1 || preg_match('~https?://\S+$~', $text) === 1) {
        return $text;
    }

    return $text . '.';
}

function split_names(string $text): array
{
    return array_values(array_filter(array_map('trim', preg_split('/[,;]/', $text) ?: []), static fn (string $name): bool => $name !== ''));
}

/* Everyone outside the developer that the answers say receives data. */
function data_recipients(array $a): array
{
    $names = [];
    $sources = [
        [$a['service_provider_mode'] === 'uses_providers', $a['third_party_services_details'], ''],
        [$a['analytics'] === '1', $a['analytics_provider'], 'Our analytics provider'],
        [$a['crash_reporting'] === '1', $a['crash_provider'], 'Our crash reporting provider'],
        [$a['ads'] === '1', $a['ad_networks'], 'Our advertising partners'],
        [$a['ai'] === '1' && $a['ai_processing'] === 'cloud', $a['ai_provider'], 'Our AI service provider'],
    ];
    foreach ($sources as [$used, $text, $fallback]) {
        if ($used) {
            array_push($names, ...(split_names($text) ?: ($fallback !== '' ? [$fallback] : [])));
        }
    }
    if ($a['is_game'] === '1') {
        foreach (GAME_SERVICES as $key => $label) {
            if (in_array($key, $a['game_services'], true)) {
                $names[] = ucfirst($label);
            }
        }
        if (in_array('other', $a['game_services'], true)) {
            array_push($names, ...(split_names($a['game_services_other']) ?: ['Our game services provider']));
        }
    }

    return array_values(array_unique($names));
}

function data_section(array $a, string $app): array
{
    if ($a['data_mode'] === 'none' && $a['data_types'] === []) {
        return [
            $app . ' does not collect or share personal information.',
            $a['offline'] === '1' ? $app . ' works offline and does not send information from your device to us.' : '',
        ];
    }

    $where = [
        'developer' => 'Sent to us.',
        'device' => 'Stays on your device.',
        'shared' => 'Sent to us and shared with the third parties named in this policy.',
        'provider' => 'Sent directly to a third party named in this policy, not to us.',
    ];
    $lines = [$a['data_mode'] === 'none'
        ? $app . ' does not collect or share personal information. It uses the following information on your device only:'
        : $app . ' accesses, collects, or uses the following information:'];

    foreach ($a['data_types'] as $type) {
        $label = $type === 'other' && $a['data_other_details'] !== '' ? $a['data_other_details'] : DATA_TYPES[$type];
        $purpose = rtrim($a['data_purpose'][$type] ?? 'provide app features', '. ');
        // "To sign in" and "sign in" should both read as "used to sign in".
        $purpose = (string) preg_replace('/^to\s+/i', '', $purpose);
        $lines[] = '- ' . $label . ': used to ' . $purpose . '. ' . $where[$a['data_handling'][$type]];
    }

    return $lines;
}

function game_section(array $a, string $app): array
{
    $lines = [];

    $multiplayer = [
        'same_device' => $app . ' supports multiplayer on the same device. No information is sent to other devices.',
        'local' => $app . ' supports multiplayer over Bluetooth or local Wi-Fi. During a match, nearby players\' devices exchange game information directly, such as the player or device name and game state.',
        'online' => $app . ' supports online multiplayer. Information needed to run a match, such as a player identifier, IP address, and game state, is processed while you play.',
    ];
    $lines[] = $multiplayer[$a['game_multiplayer']] ?? '';

    $visible = array_keys(array_filter([
        'your display name' => $a['game_display_name'] === '1',
        'your avatar' => $a['game_avatar'] === '1',
        'content you create' => $a['game_ugc'] === '1',
        'your scores and achievements' => $a['game_leaderboards'] === '1',
    ]));
    if ($visible) {
        $lines[] = 'Other players may be able to see ' . implode(', ', $visible) . '.';
    }

    $chat = ['text' => 'text chat', 'voice' => 'voice chat', 'both' => 'text and voice chat'][$a['game_chat']] ?? '';
    if ($chat !== '') {
        $lines[] = 'The game includes ' . $chat . '. Other players in the conversation receive what you send. Do not share personal information in chat.';
    }
    if ($chat !== '' || $a['game_ugc'] === '1') {
        $lines[] = sentence($a['game_report'], 'To report a player, message, or other content, contact us using the details in this Privacy Policy');
    }

    foreach (GAME_SERVICES as $key => $label) {
        if (in_array($key, $a['game_services'], true)) {
            $lines[] = 'The game connects to ' . $label . ', which processes your player profile and game activity under its own privacy policy.';
        }
    }
    if (in_array('xbox', $a['game_services'], true)) {
        $lines[] = 'If you unlink your Xbox network account from the game, we delete the Xbox account identifiers we hold. Xbox network data is not shared with advertising or data broker services.';
    }
    if (in_array('other', $a['game_services'], true)) {
        $lines[] = 'The game connects to ' . ($a['game_services_other'] ?: 'an online game service') . ', which processes your player profile and game activity under its own privacy policy.';
    }

    $lines[] = [
        'device' => 'Game progress is saved on your device.',
        'cloud' => 'Game progress is saved online so that you can continue on another device.',
    ][$a['game_saves']] ?? '';

    if ($a['game_virtual_currency'] === '1') {
        $lines[] = 'The game includes virtual currency or items. We keep a record of your balance and purchases so that they work correctly. They have no real-world cash value.';
    }
    if ($a['game_loot_boxes'] === '1') {
        $lines[] = 'The game includes randomised rewards.' . ($a['game_loot_odds'] !== '' ? ' The odds of receiving each item: ' . sentence($a['game_loot_odds']) : ' The odds of receiving each item are shown before purchase.');
    }
    if ($a['game_rewarded_ads'] === '1') {
        $lines[] = 'You can choose to watch rewarded advertisements. The advertising provider tells the game when an advertisement was completed so that the reward can be given.';
    }
    if ($a['game_anticheat'] === '1') {
        $lines[] = 'The game uses anti-cheat checks, which process game activity and device information to detect cheating.';
    }
    if ($a['game_stats'] === '1') {
        $lines[] = 'Gameplay statistics are used to balance and improve the game.';
    }

    return $lines;
}

/* Returns a list of ['key' => string, 'title' => string, 'paragraphs' => string[]]. */
function build_policy_sections(array $data): array
{
    $a = clean_answers($data);
    $game = $a['is_game'] === '1';
    $app = $a['app_name'] !== '' ? $a['app_name'] : 'The application';
    $noun = $game ? 'game' : 'application';
    $owner = $a['organization'] ?: ($a['developer_name'] ?: 'The application developer');
    $storeNames = array_map(static fn (string $key): string => $key === 'microsoft_store' ? 'the Microsoft Store' : STORES[$key]['name'], $a['stores']);
    $sections = [];

    $add = static function (string $key, string $title, array $paragraphs) use (&$sections): void {
        $paragraphs = array_values(array_filter($paragraphs, static fn (string $line): bool => $line !== ''));
        if ($paragraphs) {
            $sections[] = ['key' => $key, 'title' => $title, 'paragraphs' => $paragraphs];
        }
    };

    $add('identity', 'Introduction', [
        $owner . ' operates ' . $app . ($a['stores'] ? ' for ' . platform_label($a['stores']) . ', available through ' . implode(' and ', $storeNames) : '') . '. This Privacy Policy explains how information is handled when you install, access, or use the ' . $noun . '.',
        'By using the ' . $noun . ', you agree to the practices described in this Privacy Policy.',
    ]);

    $add('data', 'Information We Collect', data_section($a, $app));

    $add('use', 'How We Use Information', [
        $a['data_mode'] === 'none'
            ? 'If you contact us, we use the information in your message only to reply and to comply with applicable legal obligations.'
            : 'Information is used to operate, maintain, protect, and improve the ' . $noun . ', respond to support requests, and comply with applicable legal obligations.',
    ]);

    if ($a['account_registration'] === '1') {
        $delete = $a['account_deletion_path'] !== '' ? 'You can delete your account in the ' . $noun . ': ' . sentence($a['account_deletion_path']) : '';
        $add('account_deletion', 'Account Registration and Deletion', [
            'You can create an account' . ($a['account_methods'] !== '' ? ' using ' . rtrim($a['account_methods'], '.') : '') . '. Account details are used to sign you in and provide account features.',
            $delete,
            $a['account_deletion_url'] !== '' ? 'You can also request account deletion without the ' . $noun . ' at ' . $a['account_deletion_url'] : ($delete === '' ? 'To delete your account, contact us using the details in this Privacy Policy.' : ''),
            'Deleting your account also deletes the data linked to it, except records we must keep for security, fraud prevention, or legal reasons.',
        ]);
    }

    if ($a['location'] === '1') {
        $add('location_off', 'Location Information', [
            $app . ' may request access to your device location when you use a location-based feature.',
            sentence($a['location_purpose'], 'Location is used to provide location-based features'),
            sentence($a['location_off'], 'You can turn location access off at any time in your device settings'),
        ]);
    }

    $features = [
        'camera' => ['Camera Access', 'may request camera access.', 'The camera is used only for the feature you choose to use'],
        'microphone' => ['Microphone Access', 'may request microphone access.', 'The microphone is used only for the feature you choose to use'],
        'contacts' => ['Contacts Access', 'may request access to your contacts.', 'Contacts are used only for the feature you choose to use'],
        'nearby' => ['Bluetooth and Nearby Devices', 'may request permission to find and connect to nearby devices over Bluetooth or local Wi-Fi.', 'The connection is used only for the feature you choose to use'],
        'notifications' => ['Notifications', 'may ask to send you notifications. You can turn them off in your device settings.', ''],
        'files' => ['Files and Storage', 'may request access to files on your device.', 'Files are used only for the feature you choose to use'],
    ];
    foreach ($features as $key => [$title, $line, $default]) {
        if ($a[$key] === '1') {
            $add($key, $title, [$app . ' ' . $line, sentence($a[$key . '_purpose'], $default)]);
        }
    }

    if (in_array('google_play', $a['stores'], true) && $a['android_permissions'] !== '') {
        $add('android_permissions', 'Android Permissions', ['The ' . $noun . ' may request these Android permissions: ' . rtrim($a['android_permissions'], '.') . '. They are requested only when a feature needs them.']);
    }
    if (in_array('microsoft_store', $a['stores'], true) && $a['windows_capabilities'] !== '') {
        $add('windows_capabilities', 'Windows Capabilities', ['The ' . $noun . ' may use these Windows capabilities: ' . rtrim($a['windows_capabilities'], '.') . '. They are used only when a feature needs them.']);
    }

    if ($a['analytics'] === '1') {
        $add('analytics', 'Analytics', ['Usage information is processed through ' . ($a['analytics_provider'] ?: 'an analytics service') . ' to understand how the ' . $noun . ' is used and to improve it.']);
    }
    if ($a['crash_reporting'] === '1') {
        $add('crash_reporting', 'Crash Reporting', ['Crash logs and diagnostic information are processed through ' . ($a['crash_provider'] ?: 'a crash reporting service') . ' to find and fix errors.']);
    }
    if ($a['ads'] === '1') {
        $networks = $a['ad_networks'] ?: 'advertising partners';
        $add('ads', 'Advertising', [
            'The ' . $noun . ' displays advertisements. Information such as an advertising identifier, IP address, and ad interactions may be sent to ' . $networks . ' to show and measure advertisements.',
            $a['ads_personalized'] === '1' ? 'Advertisements may be personalised based on your interests and activity.' : 'Advertisements are not based on your interests or activity in other apps.',
            $a['ads_opt_out'] !== '' ? 'How to opt out of interest-based advertising: ' . sentence($a['ads_opt_out']) : '',
        ]);
    }
    if ($a['in_app_purchases'] === '1') {
        $add('payments', 'Payments and In-App Purchases', ['Purchases are processed by ' . ($a['payment_processor'] ?: 'the app store or payment processor') . '. We do not receive or store your full payment card details.']);
    }

    if ($a['ai'] === '1') {
        $cloud = $a['ai_processing'] === 'cloud';
        $provider = $a['ai_provider'] ?: 'an online AI service';
        $training = [
            'no' => 'This information is not used to train AI models.',
            'yes' => 'This information may be used to train or improve AI models.',
        ];
        $add('ai', 'AI Features', [
            $cloud
                ? 'When you use an AI feature, ' . $app . ' sends ' . ($a['ai_data'] ?: 'the content you enter') . ' to ' . $provider . ' to create a response.'
                : 'The AI feature in ' . $app . ' runs on your device. The content you enter is not sent to an online AI service.',
            $cloud ? ($training[$a['ai_training']] ?? '') : '',
            'AI output can be inaccurate or inappropriate. ' . sentence($a['ai_report'], 'To report a problem with AI output, contact us using the details in this Privacy Policy'),
        ]);
    }

    if ($game) {
        $add('game', 'Gameplay and Online Features', game_section($a, $app));
    }

    $recipients = data_recipients($a);
    if ($recipients) {
        $sharing = array_merge(
            ['Information is shared with these third parties so that they can provide their part of the ' . $noun . ':'],
            array_map(static fn (string $name): string => '- ' . $name, $recipients),
            ['They handle information under their own privacy policies.']
        );
    } elseif ($a['service_provider_mode'] === 'uses_providers') {
        $sharing = ['We use service providers to operate the ' . $noun . '. They process information only to provide their services to us.'];
    } else {
        $sharing = [($a['in_app_purchases'] === '1' ? 'Apart from the purchase processing described above, ' : '') . $app . ' does not use third-party companies to collect, process, or store your information, and we do not share personal information with third parties.'];
    }
    $add('sharing', 'Sharing and Service Providers', $sharing);

    $retention = [
        'only_as_needed' => 'Personal information is retained only for as long as necessary to provide the ' . $noun . ', support requested features, resolve disputes, and comply with legal obligations.',
        'account_or_user_deleted' => 'Information you provide is retained until it is no longer needed or until you ask us to delete it, subject to legal or operational requirements.',
        'offline_no_data' => 'We do not hold personal information about you, so there is nothing for us to retain or delete.',
    ];
    $add('retention', 'Data Retention and Deletion', array_merge(
        [$a['data_mode'] === 'none' ? $retention['offline_no_data'] : $retention[$a['data_retention_mode']]],
        array_map(static fn (string $key): string => RETENTION_COMPONENTS[$key], $a['data_retention_components']),
        [
            sentence($a['data_retention']),
            in_array('delete_on_uninstall', $a['data_retention_components'], true) ? '' : 'To remove information stored on your device, clear the app data or uninstall the ' . $noun . '.',
            $a['data_mode'] === 'none' ? '' : 'To ask us to delete information we hold about you, contact us using the details in this Privacy Policy.',
        ]
    ));

    $add('security', 'Security', array_merge(
        [$a['data_mode'] === 'none'
            ? 'Because we do not collect personal information, we do not store any on our systems. Information kept on your device is protected by the security settings of your device.'
            : 'Reasonable administrative, technical, and organizational measures are used to protect information handled by the ' . $noun . '.'],
        array_map(static fn (string $key): string => SECURITY_COMPONENTS[$key], $a['security_components']),
        [sentence($a['security_details']), 'No method of transmission or storage is completely secure, and absolute security cannot be guaranteed.']
    ));

    $add('controls', 'Your Choices and Controls', [
        'You can review and change the permissions given to the ' . $noun . ' at any time in your device settings.',
        sentence($a['user_controls']),
        $a['data_mode'] === 'none' ? '' : 'Depending on your location, you may have rights to access, correct, delete, restrict, or object to certain processing of personal information.',
        'To ask what information we hold about you, or to exercise your rights, contact us using the details in this Privacy Policy.',
    ]);

    $noChildData = $a['data_mode'] === 'none' ? $app . ' does not collect personal information from children.' : '';
    $children = [
        'not_directed' => [$app . ' is not directed to children under 13, and we do not knowingly collect personal information from children under 13.'],
        'general' => [
            $app . ' is suitable for a general audience, which may include children.',
            $a['age_screen'] === '1' ? 'The ' . $noun . ' asks for the user\'s age and limits data collection and advertising for children.' : '',
            $noChildData,
        ],
        'children' => [
            $app . ' is designed for children.',
            $noChildData !== '' ? $noChildData : 'We collect information from children only where permitted by law and with the consent of a parent or guardian where required.',
            'A parent or guardian can contact us to review or delete a child\'s information.',
        ],
    ];
    $add('children', 'Children\'s Privacy', array_merge($children[$a['audience']], [
        'If you believe a child has given us personal information without proper consent, contact us so that we can delete it.',
    ]));

    $add('changes', 'Changes to This Privacy Policy', ['This Privacy Policy may be updated from time to time. Updates will be posted on this page with a revised effective date.']);

    $website = $a['organization_website'] ?: $a['app_website'];
    $contact = array_filter(['Name' => $a['developer_name'], 'Organization' => $a['organization'], 'Email' => $a['contact_email'], 'Website' => $website], static fn (string $value): bool => $value !== '');
    $lines = [];
    foreach ($contact as $label => $value) {
        $lines[] = '- ' . $label . ': ' . $value;
    }
    $add('contact', 'Contact Us', array_merge(['For privacy questions or requests, contact:'], $lines));

    return $sections;
}

function render_section_text(array $section): string
{
    $text = '## ' . $section['title'] . "\n\n";
    foreach ($section['paragraphs'] as $index => $line) {
        $isItem = str_starts_with($line, '- ');
        $nextIsItem = str_starts_with($section['paragraphs'][$index + 1] ?? '', '- ');
        $text .= $line . ($isItem && $nextIsItem ? "\n" : "\n\n");
    }

    return $text;
}

function generate_policy_content(array $data): string
{
    $a = clean_answers($data);
    $text = '# Privacy Policy for ' . ($a['app_name'] ?: 'Application') . "\n\n";
    $text .= 'Effective date: ' . ($a['effective_date'] ?: date('Y-m-d')) . "\n\n";
    foreach (build_policy_sections($a) as $section) {
        $text .= render_section_text($section);
    }

    return trim($text) . "\n";
}
