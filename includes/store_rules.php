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
 * stores that require the topic, and 'pdpa' if Malaysian law does. 'when' names
 * the answer that makes it apply. rule_applies() holds the exceptions.
 * Recheck the linked pages from time to time and update 'checked'.
 */
const GOOGLE_USER_DATA = 'https://support.google.com/googleplay/android-developer/answer/10144311';
const MICROSOFT_POLICIES = 'https://learn.microsoft.com/windows/apps/publish/store-policies';

const GOOGLE_HEALTH = 'https://support.google.com/googleplay/android-developer/answer/16679511';
const PDPA_ACT = 'https://www.pdp.gov.my/wp-content/uploads/2026/10/Akta-709-cetakan-semula-2026-BI.pdf';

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
    'health' => ['label' => 'Health information and consent', 'when' => 'health', 'pattern' => '/\bhealth\b[^\n]{0,200}\bconsent|\bconsent[^\n]{0,200}\bhealth\b/i', 'sources' => ['google_play' => GOOGLE_HEALTH, 'microsoft_store' => MICROSOFT_POLICIES . '#105-personal-information', 'pdpa' => PDPA_ACT], 'checked' => '2026-12-26'],
    'biometric' => ['label' => 'Biometric data and consent', 'when' => 'biometric', 'pattern' => '/\bbiometric[^\n]{0,200}\bconsent|\bconsent[^\n]{0,200}\bbiometric/i', 'sources' => ['google_play' => GOOGLE_USER_DATA, 'microsoft_store' => MICROSOFT_POLICIES . '#105-personal-information', 'pdpa' => PDPA_ACT], 'checked' => '2026-12-26'],
    'pdpa' => ['label' => 'Malaysian PDPA rights', 'when' => 'pdpa', 'pattern' => '/Personal Data Protection Act|\bPDPA\b/i', 'sources' => ['pdpa' => PDPA_ACT], 'checked' => '2026-12-26'],
];

function rule_applies(array $rule, array $a): bool
{
    return match ($rule['when'] ?? '') {
        '' => true,
        'health' => uses_health_data($a),
        'biometric' => uses_biometric_data($a),
        default => $a[$rule['when']] === '1',
    };
}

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

/* Health and biometric data have extra rules in both stores and in the PDPA. */
function sensitive_data_errors(array $a): array
{
    $errors = [];
    $google = in_array('google_play', $a['stores'], true);
    $health = uses_health_data($a);
    $biometric = uses_biometric_data($a);

    if ($health && $a['is_health'] !== '1') {
        $errors[] = 'The app uses health information. Turn on "health, fitness or medical app" in the first step and fill in the Health step.';
    }
    if ($health && $a['health_kinds'] === '') {
        $errors[] = 'Say which health information the app uses.';
    }
    if ($a['is_health'] === '1' && !$health && $a['health_sources']) {
        $errors[] = 'You said where health information comes from. Also tick "Health or fitness information" in the Data step.';
    }
    if ($biometric && $a['biometric_kinds'] === '') {
        $errors[] = 'Say which biometric data the app uses.';
    }
    if ($google && $a['is_health'] === '1' && $a['audience'] === 'children' && in_array('health_connect', $a['health_sources'], true)) {
        $errors[] = 'Google Play does not allow Health Connect in apps made only for children.';
    }
    if (!$health && !$biometric) {
        return $errors;
    }

    if ($a['sensitive_consent'] !== '1') {
        $errors[] = 'Health and biometric data need explicit consent, and the policy will say the app asks for it. Confirm this in the Data step once the app does so.';
    }
    $where = array_intersect_key($a['data_handling'], ['health' => 1, 'biometric' => 1]);
    if (array_diff($where, ['device']) && !in_array('encrypted_transit', $a['security_components'], true)) {
        $errors[] = 'Both stores require health and biometric data to be encrypted in transit. Tick it under Security once the app does so.';
    }
    if (array_intersect(['shared', 'provider'], $where)) {
        if ($a['ads'] === '1' && data_recipients(['ads' => ''] + $a) === []) {
            $errors[] = 'Health and biometric data must not go to an ad network, and that is the only company you named. Change where the data goes, or name the company that receives it under Sharing.';
        }
        if (in_array('microsoft_store', $a['stores'], true) && $a['sensitive_withdraw'] === '') {
            $errors[] = 'The Microsoft Store requires a setting in the app to withdraw consent for sharing. Say where it is in the Data step.';
        }
    }

    return $errors;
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

    array_push($errors, ...sensitive_data_errors($a));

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
        $sources = array_intersect_key($rule['sources'], array_flip($answers['pdpa'] === '1' ? [...$stores, 'pdpa'] : $stores));
        if (!$sources || !rule_applies($rule, $answers)) {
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
        $list[] = $a['is_health'] === '1'
            ? 'Google Play: complete the Health apps declaration in Play Console and choose every health feature the app has.'
            : 'Google Play: complete the Health apps declaration in Play Console. Every app needs it, even one with no health features.';
        if ($a['is_health'] === '1') {
            $list[] = $a['health_medical'] === 'medical_device'
                ? 'Google Play: declare the app as a medical device, and keep proof of its approval ready.'
                : 'Google Play: say in the app description that the app is "not a medical device and does not diagnose, treat, cure, or prevent any medical condition".';
            $list[] = 'Google Play: remind users in the app to consult a healthcare professional.';
            if (array_intersect(['sensors', 'wearable'], $a['health_sources'])) {
                $list[] = 'Google Play: name the supported phones or the external device in the app description.';
            }
            if (in_array('health_connect', $a['health_sources'], true)) {
                $list[] = 'Google Play: declare each Health Connect permission in Play Console, and request only those the app needs.';
            }
            if (($a['data_handling']['health'] ?? '') === 'device') {
                $list[] = 'Android: Auto Backup copies app data to the user\'s Google Drive unless you turn it off. Turn it off or leave health records out of it, or say in this policy that Google receives a copy.';
            }
            if ($a['health_research'] === '1') {
                $list[] = 'Google Play: keep the ethics board approval for the research ready.';
            }
        }
        if (uses_health_data($a) || uses_biometric_data($a)) {
            $list[] = 'Google Play: explain in the app what health or biometric data is used and why, right before asking for consent or a permission.';
        }
        if ($a['account_registration'] === '1') {
            $list[] = 'Google Play: offer account deletion inside the app, and enter the deletion page in the Data safety form.';
        }
        if ($a['audience'] !== 'not_directed') {
            $list[] = 'Google Play: declare the target ages, and use only Families self-certified ad SDKs for children.';
        }
    }
    if ($microsoft) {
        $list[] = 'Microsoft Store: enter the policy address in Partner Center. Win32 and packaged desktop apps always need one.';
        if (uses_health_data($a) || uses_biometric_data($a)) {
            $list[] = 'Microsoft Store: collect health or biometric data only if a feature needs it.';
        }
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
    if (array_intersect(['health', 'biometric', 'financial'], $a['data_types'])) {
        $list[] = 'Ask for clear consent in the app before collecting health, biometric or financial information.';
    }

    if ($a['pdpa'] === '1') {
        $list[] = 'PDPA: the notice must be in Bahasa Malaysia and English. This policy is in English only, so publish a Bahasa Malaysia version too.';
        $list[] = 'PDPA: report a personal data breach to the Commissioner within 72 hours, and tell affected users within 7 days after that if it can cause them significant harm.';
        $list[] = 'PDPA: appoint a data protection officer if you handle data of more than 20,000 people, sensitive data of more than 10,000 people, or monitor people regularly and systematically.';
    }

    return $list;
}
