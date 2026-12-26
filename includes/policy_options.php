<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

/* What the wizard can ask, and the shape its answers are stored in. */

const ANSWERS_VERSION = 2;

const STORES = [
    'google_play' => ['name' => 'Google Play', 'platform' => 'Android', 'icon' => 'fa-brands fa-google-play'],
    'microsoft_store' => ['name' => 'Microsoft Store', 'platform' => 'Windows', 'icon' => 'fa-brands fa-microsoft'],
];

const DATA_TYPES = [
    'name' => 'Name',
    'email' => 'Email address',
    'user_id' => 'User ID or username',
    'device_id' => 'Device identifiers',
    'ad_id' => 'Advertising ID',
    'precise_location' => 'Precise location',
    'approximate_location' => 'Approximate location',
    'photos' => 'Photos or videos',
    'audio' => 'Voice or sound recordings',
    'contacts' => 'Contacts',
    'files' => 'Files and documents',
    'health' => 'Health or fitness information',
    'biometric' => 'Biometric data, such as face or fingerprint templates',
    'financial' => 'Financial information',
    'messages' => 'Messages',
    'usage' => 'App activity and usage',
    'crash' => 'Crash logs and diagnostics',
    'other' => 'Other',
];

const DATA_HANDLING = [
    'developer' => 'Sent to us',
    'device' => 'Stays on the device',
    'shared' => 'Sent to us and shared with others',
    'provider' => 'Goes only to another company, not to us',
];

/* Fields with a fixed set of answers. The first answer is the default. */
const ANSWER_CHOICES = [
    'data_mode' => ['none' => 'Collects no personal data', 'collects' => 'Collects personal data'],
    'service_provider_mode' => ['no_providers' => 'No service providers handle user data', 'uses_providers' => 'Uses service providers'],
    'ai_processing' => ['on_device' => 'On the device', 'cloud' => 'Sent to an online AI service'],
    'ai_training' => ['unknown' => 'Do not mention', 'no' => 'Not used for training', 'yes' => 'May be used for training'],
    'audience' => ['not_directed' => '13 and over', 'general' => 'Mixed ages, including children', 'children' => 'Children only'],
    'data_retention_mode' => [
        'only_as_needed' => 'Only as long as needed for the app and legal obligations',
        'account_or_user_deleted' => 'Until no longer needed or deletion is requested',
        'offline_no_data' => 'Nothing is retained: offline app with no personal data',
    ],
    'health_medical' => ['not_device' => 'Not a medical device', 'medical_device' => 'A regulated medical device'],
    'game_multiplayer' => ['none' => 'None', 'same_device' => 'Same device', 'local' => 'Bluetooth or local Wi-Fi', 'online' => 'Online'],
    'game_chat' => ['none' => 'None', 'text' => 'Text chat', 'voice' => 'Voice chat', 'both' => 'Text and voice chat'],
    'game_saves' => ['none' => 'Do not mention', 'device' => 'On the device', 'cloud' => 'In the cloud'],
];

/* Fields where several answers can be picked. */
const ANSWER_LISTS = [
    'stores' => ['google_play', 'microsoft_store'],
    'data_types' => ['name', 'email', 'user_id', 'device_id', 'ad_id', 'precise_location', 'approximate_location', 'photos', 'audio', 'contacts', 'files', 'health', 'biometric', 'financial', 'messages', 'usage', 'crash', 'other'],
    'data_retention_components' => ['local_only', 'no_server_storage', 'delete_on_uninstall', 'legal_compliance', 'support_records'],
    'security_components' => ['encrypted_transit', 'encrypted_rest', 'access_control'],
    'health_sources' => ['entered', 'sensors', 'wearable', 'health_connect', 'providers'],
    'game_services' => ['play_games', 'xbox', 'other'],
];

const ANSWER_SWITCHES = [
    'is_game', 'is_health', 'offline', 'account_registration', 'location', 'camera', 'microphone', 'contacts', 'nearby',
    'notifications', 'files', 'analytics', 'crash_reporting', 'ads', 'ads_personalized', 'in_app_purchases', 'ai',
    'biometric_unlock', 'sensitive_consent', 'health_export', 'health_research', 'pdpa',
    'age_screen', 'game_display_name', 'game_avatar', 'game_ugc', 'game_leaderboards', 'game_virtual_currency',
    'game_loot_boxes', 'game_rewarded_ads', 'game_anticheat', 'game_stats',
];

const ANSWER_TEXTS = [
    'app_name', 'package_name', 'windows_identity', 'app_website', 'effective_date',
    'developer_name', 'organization', 'contact_email', 'organization_website',
    'data_other_details', 'account_methods', 'account_deletion_path', 'account_deletion_url',
    'location_purpose', 'location_off', 'camera_purpose', 'microphone_purpose', 'contacts_purpose', 'nearby_purpose',
    'notifications_purpose', 'files_purpose', 'android_permissions', 'windows_capabilities',
    'analytics_provider', 'crash_provider', 'ad_networks', 'ads_opt_out', 'payment_processor',
    'third_party_services_details', 'ai_provider', 'ai_data', 'ai_report',
    'data_retention', 'user_controls', 'security_details',
    'health_kinds', 'health_approval', 'health_ethics', 'biometric_kinds', 'sensitive_withdraw',
    'pdpa_required', 'pdpa_transfer', 'pdpa_dpo',
    'game_report', 'game_services_other', 'game_loot_odds',
];

const RETENTION_COMPONENTS = [
    'local_only' => 'Information stored locally on the device may remain there until you clear the application data or uninstall the application.',
    'no_server_storage' => 'The application does not store personal information on external servers unless a feature described in this policy requires it.',
    'delete_on_uninstall' => 'Uninstalling the application or clearing app data may remove locally stored information from the device.',
    'legal_compliance' => 'Some records may be retained when required for security, fraud prevention, dispute resolution, or compliance with law.',
    'support_records' => 'Support requests or email correspondence may be retained as long as needed to respond and maintain a support history.',
];

const SECURITY_COMPONENTS = [
    'encrypted_transit' => 'Information sent from the application is encrypted in transit.',
    'encrypted_rest' => 'Information we store is encrypted at rest.',
    'access_control' => 'Access to stored information is limited to people who need it to operate the application.',
];

/* Where health information comes from. Health Connect exists on Android only. */
const HEALTH_SOURCES = [
    'entered' => 'information you enter',
    'sensors' => 'sensors on your device',
    'wearable' => 'wearables or other devices you connect',
    'health_connect' => 'Health Connect on Android',
    'providers' => 'healthcare providers or services you connect',
];

const GAME_SERVICES = ['play_games' => 'Google Play Games', 'xbox' => 'the Xbox network'];

/* Collapsing white space keeps a field from adding its own headings. */
function one_line(mixed $value): string
{
    return is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
}

/*
 * Turn any input into a complete, predictable set of answers. Unknown keys and
 * unknown choices are dropped.
 */
function clean_answers(array $data): array
{
    $clean = [];

    foreach (ANSWER_TEXTS as $key) {
        $clean[$key] = one_line($data[$key] ?? '');
    }
    foreach (ANSWER_SWITCHES as $key) {
        $clean[$key] = one_line($data[$key] ?? '') === '1' ? '1' : '';
    }
    foreach (ANSWER_CHOICES as $key => $choices) {
        $value = one_line($data[$key] ?? '');
        $clean[$key] = isset($choices[$value]) ? $value : (string) array_key_first($choices);
    }
    foreach (ANSWER_LISTS as $key => $allowed) {
        $picked = is_array($data[$key] ?? null) ? $data[$key] : [];
        $clean[$key] = array_values(array_filter($allowed, static fn (string $item): bool => in_array($item, $picked, true)));
    }

    $clean['data_purpose'] = [];
    $clean['data_handling'] = [];
    foreach ($clean['data_types'] as $type) {
        $purpose = one_line($data['data_purpose'][$type] ?? '');
        if ($purpose !== '') {
            $clean['data_purpose'][$type] = $purpose;
        }
        $handling = one_line($data['data_handling'][$type] ?? '');
        $clean['data_handling'][$type] = isset(DATA_HANDLING[$handling]) ? $handling : 'developer';
    }

    return $clean;
}

/*
 * Starting answers for common kinds of app. A preset must never claim less than
 * such an app usually does, and must leave out what only the developer knows:
 * validate_answers() then asks for it. 'check' names what to look at first.
 */
const ADS_ANSWERS = [
    'data_mode' => 'collects',
    // What Google's ads SDK collects by default, read 2026-12-24:
    // https://developers.google.com/admob/android/privacy/play-data-disclosure
    'data_types' => ['device_id', 'ad_id', 'approximate_location', 'usage', 'crash'],
    'data_purpose' => [
        'device_id' => 'show and measure ads and prevent fraud',
        'ad_id' => 'show and measure ads',
        'approximate_location' => 'show ads for your general area, estimated from your IP address',
        'usage' => 'measure ads and understand how they are used',
        'crash' => 'find and fix errors in showing ads',
    ],
    'data_handling' => ['device_id' => 'provider', 'ad_id' => 'provider', 'approximate_location' => 'provider', 'usage' => 'provider', 'crash' => 'provider'],
    'service_provider_mode' => 'uses_providers',
    'ads' => '1',
    'ads_personalized' => '1',
];
const ADS_CHECK = 'Compare the data types with what your ad network says it collects. Turn off personalised ads if you do not use them.';
const ACCOUNT_ANSWERS = [
    'data_mode' => 'collects',
    'service_provider_mode' => 'uses_providers',
    'account_registration' => '1',
    'data_retention_mode' => 'account_or_user_deleted',
];
const OFFLINE_ANSWERS = ['offline' => '1', 'data_mode' => 'none', 'data_retention_mode' => 'offline_no_data'];

const HEALTH_ANSWERS = ['is_health' => '1', 'health_sources' => ['entered'], 'pdpa' => '1'];

const WIZARD_PRESETS = [
    'offline_app' => [
        'label' => 'Offline app',
        'group' => 'Apps',
        'about' => 'Collects nothing and never goes online.',
        'check' => 'Make sure no SDK in the app goes online, including ads, analytics and crash reporting.',
        'answers' => OFFLINE_ANSWERS,
    ],
    'ads_app' => [
        'label' => 'App with ads',
        'group' => 'Apps',
        'about' => 'Shows personalised ads. The ad network receives device, usage and location data.',
        'check' => ADS_CHECK,
        'answers' => ADS_ANSWERS,
    ],
    'account_app' => [
        'label' => 'App with accounts',
        'group' => 'Apps',
        'about' => 'Users sign in, and a hosting company stores their data for you.',
        'check' => 'Add every other type of data that users save in their account.',
        'answers' => [
            'data_types' => ['email', 'user_id'],
            'data_purpose' => ['email' => 'sign you in and recover your account', 'user_id' => 'keep your data with your account'],
            'data_handling' => ['email' => 'developer', 'user_id' => 'developer'],
        ] + ACCOUNT_ANSWERS,
    ],
    'ai_app' => [
        'label' => 'App with online AI',
        'group' => 'Apps',
        'about' => 'Sends what the user enters to an online AI service.',
        'check' => 'Name the AI provider under Sharing, and say whether it trains its models on the content. If requests pass through your own server, choose "Sent to us and shared with others" in the Data step.',
        'answers' => [
            'data_mode' => 'collects',
            'data_types' => ['other'],
            'data_other_details' => 'Content you enter in AI features',
            'data_purpose' => ['other' => 'create the AI response'],
            'data_handling' => ['other' => 'provider'],
            'service_provider_mode' => 'uses_providers',
            'ai' => '1',
            'ai_processing' => 'cloud',
        ],
    ],
    'health_device_app' => [
        'label' => 'Health or fitness app, data on the device',
        'group' => 'Apps',
        'about' => 'Users enter health information, and it stays on their device.',
        'check' => 'Turn off Android Auto Backup for health records, and make sure analytics and other SDKs do not send health information anywhere. Say where it comes from in the Health step. The Malaysian PDPA section is on.',
        'answers' => [
            'offline' => '1',
            'data_mode' => 'none',
            'data_types' => ['health'],
            'data_purpose' => ['health' => 'show your records and trends'],
            'data_handling' => ['health' => 'device'],
            'data_retention_mode' => 'offline_no_data',
        ] + HEALTH_ANSWERS,
    ],
    'health_account_app' => [
        'label' => 'Health or fitness app with accounts',
        'group' => 'Apps',
        'about' => 'Users sign in, and a hosting company stores their health information for you.',
        'check' => 'Say where health information comes from in the Health step, and name anyone else who receives it under Sharing. The Malaysian PDPA section is on.',
        'answers' => [
            'data_types' => ['email', 'user_id', 'health'],
            'data_purpose' => ['email' => 'sign you in and recover your account', 'user_id' => 'keep your data with your account', 'health' => 'show your records and trends on your devices'],
            'data_handling' => ['email' => 'developer', 'user_id' => 'developer', 'health' => 'developer'],
        ] + HEALTH_ANSWERS + ACCOUNT_ANSWERS,
    ],
    'offline_game' => [
        'label' => 'Offline game',
        'group' => 'Games',
        'about' => 'Collects nothing, never goes online, and saves progress on the device.',
        'check' => 'Make sure no SDK in the game goes online, including ads, analytics and online leaderboards.',
        'answers' => OFFLINE_ANSWERS + ['is_game' => '1', 'game_saves' => 'device'],
    ],
    'nearby_game' => [
        'label' => 'Bluetooth or local Wi-Fi multiplayer game',
        'group' => 'Games',
        'about' => 'Nearby players connect directly. Nothing is sent to you.',
        'check' => 'Say what other players can see, such as a display name, in the Game step.',
        'answers' => OFFLINE_ANSWERS + ['is_game' => '1', 'game_saves' => 'device', 'nearby' => '1', 'game_multiplayer' => 'local'],
    ],
    'ads_game' => [
        'label' => 'Game with ads',
        'group' => 'Games',
        'about' => 'Single player, shows personalised ads, and saves progress on the device.',
        'check' => ADS_CHECK . ' Turn on rewarded ads in the Game step if you use them.',
        'answers' => ADS_ANSWERS + ['is_game' => '1', 'game_saves' => 'device'],
    ],
    'online_game' => [
        'label' => 'Online multiplayer game with accounts',
        'group' => 'Games',
        'about' => 'Players sign in, play online, and see each other\'s names and scores.',
        'check' => 'Look at chat, saved games, game services and anti-cheat in the Game step.',
        'answers' => [
            'data_types' => ['email', 'user_id', 'usage'],
            'data_purpose' => ['email' => 'sign you in and recover your account', 'user_id' => 'identify you to the game and other players', 'usage' => 'run matches and show scores'],
            'data_handling' => ['email' => 'developer', 'user_id' => 'developer', 'usage' => 'developer'],
            'is_game' => '1',
            'game_multiplayer' => 'online',
            'game_display_name' => '1',
            'game_leaderboards' => '1',
        ] + ACCOUNT_ANSWERS,
    ],
];

/* Replace the yes/no answers and data types. What a preset cannot know is kept. */
function apply_preset(array $answers, string $key): array
{
    if (!isset(WIZARD_PRESETS[$key])) {
        return $answers;
    }
    $kept = array_intersect_key($answers, array_flip([...ANSWER_TEXTS, 'stores', 'audience', 'age_screen', 'security_components']));

    return clean_answers(array_merge($kept, WIZARD_PRESETS[$key]['answers']));
}

/* Bring answers saved by an older release into the current shape. */
function normalize_answers(array $old, int $version): array
{
    if ($version >= ANSWERS_VERSION) {
        return clean_answers($old);
    }

    $new = $old;
    $on = static fn (string $key): bool => one_line($old[$key] ?? '') === '1';

    if ($on('camera_microphone')) {
        $new['camera'] = $new['microphone'] = '1';
        $new['camera_purpose'] = $new['microphone_purpose'] = $old['camera_microphone_purpose'] ?? '';
    }

    $new['data_mode'] = $on('collects_personal_info') || $on('ads') || $on('analytics') || $on('account_registration') ? 'collects' : 'none';
    if ($on('collects_personal_info')) {
        $new['data_types'] = ['other'];
        $new['data_other_details'] = $old['personal_info_details'] ?? '';
    }

    $providers = one_line($old['service_provider_mode'] ?? '');
    $new['offline'] = $providers === 'offline_no_data' || one_line($old['data_retention_mode'] ?? '') === 'offline_no_data' ? '1' : '';
    $new['service_provider_mode'] = $providers === 'uses_providers' || $on('third_party_services') ? 'uses_providers' : 'no_providers';

    $audiences = ['offline_no_collection' => 'general', 'general_no_collection' => 'general', 'directed_with_consent' => 'children'];
    $new['audience'] = $audiences[one_line($old['children_privacy_mode'] ?? '')] ?? ($on('children') ? 'children' : 'not_directed');

    return clean_answers($new);
}

function store_keys(string $stored): array
{
    return array_values(array_intersect(array_keys(STORES), explode(',', $stored)));
}

/* Health data counts even if an older policy never answered the health questions. */
function uses_health_data(array $a): bool
{
    return in_array('health', $a['data_types'], true);
}

function uses_biometric_data(array $a): bool
{
    return in_array('biometric', $a['data_types'], true);
}

function platform_label(array $stores): string
{
    return implode(' and ', array_map(static fn (string $key): string => STORES[$key]['platform'], $stores));
}

/* The answers behind a saved policy, with its current app details on top. */
function policy_answers(array $row): array
{
    $saved = json_decode((string) ($row['answers_json'] ?? ''), true);
    $answers = normalize_answers(is_array($saved) ? $saved : [], (int) ($row['answers_version'] ?? 1));

    foreach (['app_name', 'app_website', 'package_name', 'windows_identity', 'developer_name', 'organization', 'contact_email', 'organization_website'] as $key) {
        if (array_key_exists($key, $row)) {
            $answers[$key] = one_line($row[$key] ?? '');
        }
    }
    $answers['stores'] = store_keys((string) ($row['stores'] ?? 'google_play'));
    $answers['is_game'] = (int) ($row['is_game'] ?? 0) === 1 ? '1' : '';

    return $answers;
}
