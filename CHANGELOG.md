# Changelog

The release number describes features. The build number goes up by one with every published release.

## 2.3.0 (build 5), 2026-12-26

### Added

- A Health step in the wizard for health, fitness and medical apps, and any app that uses health data: which information, where it comes from (including Health Connect), exporting records, medical device status, and research on people.
- Biometric data as a type of data, with its own section. Fingerprint or face unlock done by the device is a separate feature, because the app never receives that data.
- An optional section on the Malaysian Personal Data Protection Act (PDPA), covering access, correction, withdrawal of consent, data portability, transfers outside Malaysia and the data protection officer.
- Checks for consent, encryption in transit, ad networks, Health Connect in children's apps, and withdrawing consent in Microsoft Store apps.
- Checklist topics and reminders for health data, biometric data and the PDPA, each with a link to the rule.
- Two presets for health and fitness apps.
- A reminder that Android backs up app data to the user's Google Drive unless the app turns it off.

### Changed

- The Google Play reminders now include the Health apps declaration, which every app needs, even one with no health features.
- A policy that lists health information but does not mention consent is shown with a topic not found. Its text is not changed.

## 2.2.0 (build 4), 2026-12-24

### Added

- Eight presets in the wizard for new policies: offline app, app with ads, app with accounts, app with online AI, offline game, nearby multiplayer game, game with ads, and online game with accounts. The wizard then lists what the preset assumed and what is still to fill in.
- A "Goes only to another company, not to us" answer for where data goes, used by the ad and AI presets.

## 2.1.0 (build 3), 2026-12-24

### Added

- Search and a status filter in the policy list, and a button that copies a policy's public address.
- Web and email addresses in a policy are links on the public page. The wording is unchanged.
- The editor keeps Save on screen and warns before unsaved text is lost.
- The wizard shows the step number.
- Print styles for public policies.

### Changed

- New look for the admin panel, the wizard, the editor and the public pages. The five display styles are kept.
- Deactivate, Activate and Delete moved from the policy row into its menu.
- On phones, lists show each policy as a block, and the menu takes one row.
- Dates are written out, such as 2 February 2026.
- Browsers load new styles and scripts as soon as the files change.

### Fixed

- Administrators could not log out on phones and tablets.
- On phones, the status and buttons of a policy were outside the screen.

## 2.0.0 (build 2), 2026-12-24

### Added

- Microsoft Store support beside Google Play. A policy can name one store or both.
- An optional games step: multiplayer, chat, player content, saves, game services, virtual items, random rewards, rewarded ads and anti-cheat.
- Questions about AI features, crash reporting, nearby devices, notifications, files, account deletion, ad opt-out and security measures.
- A preview before anything is saved, with a store checklist and reminders for Play Console and Partner Center.
- A store checklist in the policy editor, with draft wording for topics that were not found.
- History: the replaced text is kept each time a policy changes, and can be restored.
- Classify Apps: set the stores and game label of every policy on one page.
- Release, build, database and PHP versions on the dashboard, and the release in the sidebar.
- Tests, run with `php tests/run.php`.

### Changed

- Databases from 1.0.0 are upgraded on the first visit, after a backup. Policy text, IDs, addresses, dates and passwords are not changed.
- Pretty public addresses such as `/policy/34` are switched on in `.htaccess`.
- Contradicting answers, such as "fully offline" together with ads or shared data, are refused with an explanation.

### Fixed

- The login lockout did nothing on sites upgraded from an older copy, because its table was only created by the installer.
- Page links lost the port number when the site did not run on a standard port.

## 1.0.0 (build 1), 2026-07-01

- First public release: Android privacy policy wizard, editor, public pages and administrator accounts.
