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
    'game_multiplayer' => ['none' => 'None', 'same_device' => 'Same device', 'local' => 'Bluetooth or local Wi-Fi', 'online' => 'Online'],
    'game_chat' => ['none' => 'None', 'text' => 'Text chat', 'voice' => 'Voice chat', 'both' => 'Text and voice chat'],
    'game_saves' => ['none' => 'Do not mention', 'device' => 'On the device', 'cloud' => 'In the cloud'],
];

/* Fields where several answers can be picked. */
const ANSWER_LISTS = [
    'stores' => ['google_play', 'microsoft_store'],
    'data_types' => ['name', 'email', 'user_id', 'device_id', 'ad_id', 'precise_location', 'approximate_location', 'photos', 'audio', 'contacts', 'files', 'health', 'financial', 'messages', 'usage', 'crash', 'other'],
    'data_retention_components' => ['local_only', 'no_server_storage', 'delete_on_uninstall', 'legal_compliance', 'support_records'],
    'security_components' => ['encrypted_transit', 'encrypted_rest', 'access_control'],
    'game_services' => ['play_games', 'xbox', 'other'],
];

const ANSWER_SWITCHES = [
    'is_game', 'offline', 'account_registration', 'location', 'camera', 'microphone', 'contacts', 'nearby',
    'notifications', 'files', 'analytics', 'crash_reporting', 'ads', 'ads_personalized', 'in_app_purchases', 'ai',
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
