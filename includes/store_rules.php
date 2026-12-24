<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/policy_builder.php';

/*
 * What each store expects a privacy policy to say. 'sources' lists only the
 * stores that require the topic. 'when' names the answer that makes it apply.
 * Recheck the linked pages from time to time and update 'checked'.
 */
const GOOGLE_USER_DATA = 'https://support.google.com/googleplay/android-developer/answer/10144311';
const MICROSOFT_POLICIES = 'https://learn.microsoft.com/windows/apps/publish/store-policies';

const STORE_RULES = [
    'title' => ['label' => 'Labelled as a privacy policy', 'pattern' => '/privacy policy/i', 'sources' => ['google_play' => GOOGLE_USER_DATA], 'checked' => '2026-12-24'],
    'data' => ['label' => 'Information collected and used', 'pattern' => '/^##.*(information|data).*(collect|use)|^##.*(collect|use).*(information|data)/im', 'sources' => ['google_play' => GOOGLE_USER_DATA, 'microsoft_store' => MICROSOFT_POLICIES . '#105-personal-information'], 'checked' => '2026-12-24'],
    'sharing' => ['label' => 'Who information is shared with', 'pattern' => '/^##.*(shar|service provider|third.part)|\bshar(e|ed|es|ing)\b/im', 'sources' => ['google_play' => GOOGLE_USER_DATA, 'microsoft_store' => MICROSOFT_POLICIES . '#105-personal-information'], 'checked' => '2026-12-24'],
    'security' => ['label' => 'How information is secured', 'pattern' => '/^##.*security|\bencrypt|\bsafeguard|(security|technical|organi[sz]ational) measures/im', 'sources' => ['google_play' => GOOGLE_USER_DATA, 'microsoft_store' => MICROSOFT_POLICIES . '#105-personal-information'], 'checked' => '2026-12-24'],
    'retention' => ['label' => 'Data retention and deletion', 'pattern' => '/^##.*(retention|deletion)|\bretain(ed|s)?\b/im', 'sources' => ['google_play' => GOOGLE_USER_DATA, 'microsoft_store' => MICROSOFT_POLICIES . '#105-personal-information'], 'checked' => '2026-12-24'],
    'controls' => ['label' => 'User choices and access', 'pattern' => '/^##.*(rights|choices|controls?)\b/im', 'sources' => ['google_play' => GOOGLE_USER_DATA, 'microsoft_store' => MICROSOFT_POLICIES . '#105-personal-information'], 'checked' => '2026-12-24'],
    'contact' => ['label' => 'Privacy contact', 'pattern' => '/^##.*contact|[^\s@]+@[^\s@]+\.[a-z]{2,}/im', 'sources' => ['google_play' => GOOGLE_USER_DATA, 'microsoft_store' => MICROSOFT_POLICIES . '#105-personal-information'], 'checked' => '2026-12-24'],
    'account_deletion' => ['label' => 'How to delete an account', 'when' => 'account_registration', 'pattern' => '/account deletion|delet\w* (your|an|the) account/i', 'sources' => ['google_play' => 'https://support.google.com/googleplay/android-developer/answer/13327111'], 'checked' => '2026-12-24'],
    'location_off' => ['label' => 'How to turn location off', 'when' => 'location', 'pattern' => '/(turn(ed)?|switch(ed)?|disabl\w*|revok\w*|opt)\b[^.]{0,60}\b(off|location|disabled?|out)\b/i', 'sources' => ['microsoft_store' => MICROSOFT_POLICIES . '#105-personal-information'], 'checked' => '2026-12-24'],
    'ads' => ['label' => 'Advertising data and how to opt out', 'when' => 'ads', 'pattern' => '/\bopt(ing)?[ -]?out\b/i', 'sources' => ['google_play' => GOOGLE_USER_DATA, 'microsoft_store' => MICROSOFT_POLICIES . '#1010-advertising-conduct-and-content'], 'checked' => '2026-12-24'],
];

/* The answers that mean information leaves the device. Label => used. */
function online_features(array $a): array
{
    $game = $a['is_game'] === '1';
    // Players in the same room can chat or compare scores without the internet.
    $remote = $game && !in_array($a['game_multiplayer'], ['same_device', 'local'], true);

    return array_keys(array_filter([
        'accounts' => $a['account_registration'] === '1',
        'ads' => $a['ads'] === '1' || ($game && $a['game_rewarded_ads'] === '1'),
        'analytics' => $a['analytics'] === '1',
        'crash reporting' => $a['crash_reporting'] === '1',
        'online AI' => $a['ai'] === '1' && $a['ai_processing'] === 'cloud',
        'online multiplayer' => $game && $a['game_multiplayer'] === 'online',
        'chat' => $remote && $a['game_chat'] !== 'none',
        'player content' => $remote && $a['game_ugc'] === '1',
        'leaderboards' => $remote && $a['game_leaderboards'] === '1',
        'cloud saves' => $game && $a['game_saves'] === 'cloud',
        'online game services' => $game && $a['game_services'] !== [],
    ]));
}

/* Problems that stop a wizard policy from being saved, in plain words. */
function validate_answers(array $a): array
{
    $errors = [];
    $google = in_array('google_play', $a['stores'], true);
    $microsoft = in_array('microsoft_store', $a['stores'], true);
    $online = online_features($a);

    if ($a['app_name'] === '') {
        $errors[] = 'Application name is required.';
    }
    if (!$a['stores']) {
        $errors[] = 'Choose at least one store.';
    }
    if (filter_var($a['contact_email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Enter a valid contact email. Both stores expect a privacy contact.';
    }
    foreach (['app_website' => 'Application website', 'organization_website' => 'Organization website', 'account_deletion_url' => 'Account deletion page'] as $key => $label) {
        if ($a[$key] !== '' && (filter_var($a[$key], FILTER_VALIDATE_URL) === false || preg_match('~^https?://~i', $a[$key]) !== 1)) {
            $errors[] = $label . ' must be a web address starting with https:// or http://.';
        }
    }

    if ($google && $a['account_registration'] === '1' && $a['account_deletion_url'] === '') {
        $errors[] = 'Google Play requires a web page where users can request account deletion. Enter its address.';
    }
    if ($microsoft && $a['location'] === '1' && $a['location_off'] === '') {
        $errors[] = 'The Microsoft Store requires a way to turn location off. Explain where that setting is.';
    }
    if ($a['ads'] === '1') {
        if ($a['ad_networks'] === '') {
            $errors[] = 'Name each ad network that receives data.';
        }
        if ($a['ads_opt_out'] === '') {
            $errors[] = 'Explain how users can opt out of interest-based advertising.';
        }
    }
    if ($a['is_game'] === '1' && $a['game_rewarded_ads'] === '1' && $a['ads'] !== '1') {
        $errors[] = 'Rewarded ads are advertising. Turn on the advertising question and fill it in too.';
    }
    if ($a['data_mode'] === 'collects' && !$a['data_types']) {
        $errors[] = 'Choose at least one type of data the app collects.';
    }

    $leaving = array_filter($a['data_handling'], static fn (string $where): bool => $where !== 'device');
    $sent = array_map(static fn (string $type): string => strtolower(DATA_TYPES[$type]), array_keys($leaving));
    if ($a['offline'] === '1' && ($online || $sent)) {
        $errors[] = 'The app is marked fully offline, but it also uses or sends: ' . implode(', ', array_merge($online, $sent)) . '. Change one of them.';
    }
    if (array_intersect(['shared', 'provider'], $a['data_handling']) && data_recipients($a) === []) {
        $errors[] = 'You said some data goes to other companies. Name the companies that receive it under Sharing.';
    }
    $provided = array_values(array_diff($online, ['accounts', 'online multiplayer', 'chat', 'player content', 'leaderboards', 'cloud saves']));
    if ($a['service_provider_mode'] === 'no_providers' && $provided) {
        $errors[] = 'You chose no service providers, but the app uses ' . implode(', ', $provided) . '. Choose "Uses service providers".';
    }
    if ($a['data_mode'] === 'none' && ($online || $sent)) {
        $errors[] = 'You said the app collects no data, but it sends data for: ' . implode(', ', array_merge($online, $sent)) . '. Change one of them.';
    }

    if ($a['ads'] === '1' && $a['ads_personalized'] === '1' && ($a['audience'] === 'children' || ($a['audience'] === 'general' && $a['age_screen'] !== '1'))) {
        $errors[] = 'Children must not be shown personalised ads. Turn them off, or add an age screen for a mixed audience.';
    }
    if ($google && $a['audience'] === 'children') {
        if ($a['location'] === '1' || array_intersect(['precise_location', 'approximate_location'], $a['data_types'])) {
            $errors[] = 'Google Play does not allow children-only apps to request location.';
        }
        if (in_array('ad_id', $a['data_types'], true)) {
            $errors[] = 'Google Play does not allow children-only apps to send the advertising ID.';
        }
    }

    return $errors;
}

/*
 * Look for each required topic in a policy's text. This is a keyword search:
 * 'missing' means "not found", never "breaks the rules".
 * Status is found, missing or mismatch.
 */
function audit_policy(array $row): array
{
    $answers = policy_answers($row);
    $stores = $answers['stores'];
    $content = str_replace("\r", '', (string) $row['content']);
    $results = [];

    $add = static function (string $key, string $label, bool $found, string $bad = 'missing', array $sources = [], bool $insert = true) use (&$results): void {
        $results[] = ['key' => $key, 'label' => $label, 'status' => $found ? 'found' : $bad, 'sources' => $sources, 'can_insert' => $insert && !$found];
    };

    $names = array_filter([$answers['app_name'], $answers['developer_name'], $answers['organization']], static fn (string $name): bool => $name !== '');
    $named = array_filter($names, static fn (string $name): bool => mb_stripos($content, $name) !== false);
    $add('identity', 'App or developer name', $named !== [], 'missing', ['google_play' => GOOGLE_USER_DATA]);

    $wrong = false;
    $mentioned = [];
    foreach (STORES as $key => $store) {
        if (preg_match('/\b' . $store['platform'] . '\b/i', $content) === 1) {
            $mentioned[] = $key;
            $wrong = $wrong || !in_array($key, $stores, true);
        }
    }
    $partial = $mentioned !== [] && array_diff($stores, $mentioned) !== [];
    $add('platform', 'Names the right platform (' . (platform_label($stores) ?: 'none chosen') . ')', !$wrong && !$partial, 'mismatch', [], false);

    foreach (STORE_RULES as $key => $rule) {
        $sources = array_intersect_key($rule['sources'], array_flip($stores));
        if (!$sources || (isset($rule['when']) && $answers[$rule['when']] !== '1')) {
            continue;
        }
        $add($key, $rule['label'], preg_match($rule['pattern'], $content) === 1, 'missing', $sources, $key !== 'title');
    }

    return $results;
}

function audit_problem_count(array $audit): int
{
    return count(array_filter($audit, static fn (array $item): bool => $item['status'] !== 'found'));
}

/*
 * Draft wording for one topic, from the policy's own answers. '' if none fits,
 * or if the policy already has a section with the same heading.
 */
function suggested_section(array $row, string $key): string
{
    foreach (build_policy_sections(policy_answers($row)) as $section) {
        if ($section['key'] === $key) {
            if (preg_match('/^##\s*' . preg_quote($section['title'], '/') . '\s*$/im', (string) ($row['content'] ?? '')) === 1) {
                return '';
            }

            return trim(render_section_text($section)) . "\n";
        }
    }

    return '';
}

/* Store steps that happen outside the policy text. */
function store_reminders(array $a): array
{
    $google = in_array('google_play', $a['stores'], true);
    $microsoft = in_array('microsoft_store', $a['stores'], true);
    $game = $a['is_game'] === '1';
    $chat = $game && ($a['game_chat'] !== 'none' || $a['game_ugc'] === '1');
    $list = [];

    if ($google) {
        $list[] = 'Google Play: enter the policy address in Play Console and link to it inside the app, even if the app collects nothing.';
        $list[] = 'Google Play: make the Data safety form match this policy.';
        if ($a['account_registration'] === '1') {
            $list[] = 'Google Play: offer account deletion inside the app, and enter the deletion page in the Data safety form.';
        }
        if ($a['audience'] !== 'not_directed') {
            $list[] = 'Google Play: declare the target ages, and use only Families self-certified ad SDKs for children.';
        }
    }
    if ($microsoft) {
        $list[] = 'Microsoft Store: enter the policy address in Partner Center. Win32 and packaged desktop apps always need one.';
        if ($a['ai'] === '1') {
            $list[] = 'Microsoft Store: say in the listing and submission notes that the app uses live generative AI, and give users a way to report bad output.';
        }
        if ($chat) {
            $list[] = 'Microsoft Store: publish terms or content guidelines for user content, and include a way to report it.';
        }
        if ($a['audience'] === 'children') {
            $list[] = 'Microsoft Store: declare in Partner Center that the product is directed at children under 13.';
        }
        if ($game && in_array('xbox', $a['game_services'], true)) {
            $list[] = 'Xbox network: check the deleted account list at least every 30 days.';
        }
    }
    if ($game && $a['game_loot_boxes'] === '1') {
        $list[] = 'Show the odds of every randomised item before purchase.';
    }
    if (array_intersect(['health', 'financial'], $a['data_types'])) {
        $list[] = 'Ask for clear consent in the app before collecting health or financial information.';
    }

    return $list;
}
