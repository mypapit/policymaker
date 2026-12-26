# PolicyMaker

PolicyMaker is a lightweight PHP and SQLite web application for creating, managing, publishing, and displaying privacy policies for apps and games on Google Play and the Microsoft Store.

Current release: **2.3.0 (build 5)**. See [CHANGELOG.md](CHANGELOG.md).

A step-by-step wizard for administrators turns simple questions into a finished policy and checks it against topics both stores expect. Presets fill in the answers for common kinds of app and game. Each policy gets a permanent `policy_id` and a public address for the store listing.

![List of privacy policies with store, checklist and status columns](docs/screenshots/policies.png)

## The policy wizard

The wizard has seven steps. A health app and a game each add one:

| Step | What it asks |
|---|---|
| App and stores | App name, Google Play, Microsoft Store or both, package names, whether it is a game, effective date |
| Publisher | Author, organization, contact email and website |
| Data | Whether the app collects personal data, which types, what each is used for, and where it goes. Health and biometric data also ask about consent. |
| Features | Accounts and account deletion, location, camera, microphone, contacts, nearby devices, notifications, files, fingerprint or face unlock |
| Sharing | Service providers, analytics, crash reporting, ads, purchases, AI features |
| Health (health apps only) | Which health information, where it comes from, medical device status, research on people |
| Game (games only) | Multiplayer, what other players see, chat, game services, saves, virtual items, random rewards, anti-cheat |
| Retention and rights | Audience and children, how long data is kept, security, privacy controls, Malaysian PDPA section |
| Style and preview | One of five display styles, then the preview |

![First wizard step with both stores selected and the game option on](docs/screenshots/wizard-stores.png)

### Presets

A preset fills in many answers at once. Choose the closest kind of app in the first step, press **Fill in answers**, then check every step.

| Preset | What it assumes |
|---|---|
| Offline app | Collects nothing and never goes online |
| App with ads | Personalised ads; the ad network receives device identifiers, advertising ID, approximate location, usage and crash data |
| App with accounts | Users sign in with an email address; a hosting company stores the data |
| App with online AI | What the user enters is sent to an online AI service |
| Health or fitness app, data on the device | Users enter health information and it never leaves the device; adds the PDPA section |
| Health or fitness app with accounts | Users sign in, and a hosting company stores their health information; adds the PDPA section |
| Offline game | As an offline app, with progress saved on the device |
| Bluetooth or local Wi-Fi multiplayer game | As an offline game, with nearby players connecting directly |
| Game with ads | As an app with ads, single player, with progress saved on the device |
| Online multiplayer game with accounts | Players sign in, play online, and see each other's names and scores |

After a preset is applied, the wizard lists what it assumed and what you still have to fill in, such as the name of the ad network. It keeps the app name, contact details, stores, audience and security answers. Choosing another preset replaces the first one. Presets are offered for new policies only.

A preset is a starting point. It cannot know what your app really does. The ad presets list what [Google's ads SDK collects by default](https://developers.google.com/admob/android/privacy/play-data-disclosure); other ad networks can differ. The ad and AI presets say this data goes only to the ad network or AI provider. If you receive it too, change "Where it goes" in the Data step.

![Wizard after choosing the Game with ads preset](docs/screenshots/wizard-preset.png)

### What is already filled in

Without a preset, a new policy starts with these answers. Any of them can be changed.

| Question | Starting answer |
|---|---|
| Store | Google Play |
| Effective date | Today |
| Author, organization, contact email, website | From the profile of the signed-in administrator. Another profile can be picked from a list. |
| Personal data | Collects no personal data |
| Service providers | None handle user data |
| Accounts, permissions, analytics, ads, purchases, AI | Off |
| Audience | 13 and over |
| Data retention | Only as long as needed |
| Multiplayer and chat | None |
| Display style | Clean |

**Check every step before publishing.** The starting answers describe an app that collects nothing. The wizard cannot see what your app or its SDKs really do, and it does not detect or guess anything from the app name or store.

### What it does for you

- **Shows only the questions that apply.** Choosing a store shows the fields for that store. Turning on "This is a game" adds the Game step. Turning on a feature opens its follow-up questions.
- **Writes the standard sections.** Introduction, data, use, sharing, retention, security, choices, children, changes and contact are always included. Sections such as Advertising, AI Features or Account Deletion are added when you turn on the feature.
- **Supplies default wording.** Many optional details can stay empty. For example, if no reason is given for camera access, the policy says the camera is used only for the feature the user chooses.
- **Lists the recipients.** Analytics, crash reporting, ad and online AI providers and game services are added to the sharing section by name.
- **Opens existing policies with their saved answers**, and compares the old and new text before anything is replaced.

![Game step with multiplayer, player visibility and chat questions](docs/screenshots/wizard-game.png)

### Checks before the preview

The wizard stops and explains the problem when a store rule is not met or two answers disagree. For example:

- Google Play: an app with accounts needs a web page for account deletion.
- Google Play: an app only for children cannot request location or send the advertising ID.
- Microsoft Store: an app that uses location must say how to turn it off.
- Ads: each ad network must be named, with a way to opt out. Children must not be shown personalised ads.
- Health or biometric data: the app must ask for explicit consent, and encrypt the data in transit if it leaves the device. It must not go to an ad network.
- An app marked offline, or as collecting no data, cannot also use analytics, ads or accounts.

![Wizard listing three answers to fix](docs/screenshots/wizard-checks.png)

### Health, biometric and Malaysian PDPA rules

These were read on 26 December 2026: Google Play's [Health Content and Services](https://support.google.com/googleplay/android-developer/answer/16679511), [User Data](https://support.google.com/googleplay/android-developer/answer/10144311) and [health permissions](https://support.google.com/googleplay/android-developer/answer/16558241) policies, [Microsoft Store Policies 7.20](https://learn.microsoft.com/windows/apps/publish/store-policies), section 10.5, and the [2026 reprint of the PDPA](https://www.pdp.gov.my/wp-content/uploads/2026/10/Akta-709-cetakan-semula-2026-BI.pdf). Biometric data has been sensitive personal data under the PDPA since 1 April 2025.

The PDPA requires the privacy notice in Bahasa Malaysia and English. PolicyMaker writes English only, so you need to publish the Bahasa Malaysia version yourself. This is not legal advice.

### Preview

The preview shows the finished text, the store checklist, and what is still to do in Play Console or Partner Center. Nothing is saved until you choose **Publish** or **Save as draft**.

![Preview of a policy next to the store checklist](docs/screenshots/wizard-preview.png)

## Public policy page

Each active policy has a public page that works on phones and desktops and can be printed.

![Public policy page on a desktop](docs/screenshots/public-policy.png)

<img src="docs/screenshots/public-policy-phone.png" alt="Public policy page on a phone" width="300">

## Requirements

- PHP **8.3** or newer (2.3.0 was tested on 8.3.6).
- The `pdo_sqlite`, `sqlite3`, `session`, and `json` extensions. `mbstring` is used for password length validation.
- A web server that can run PHP, or PHP's built-in server for local use.

There is no `composer.json`. The application has no third-party PHP dependencies, so there is nothing to install.

## Features

- Password-protected administrator dashboard.
- Installation script that creates the SQLite database and generates the first administrator password.
- Administrator profile fields for author name, organization, contact email, and website.
- [Policy wizard](#the-policy-wizard) with presets, store checks and a preview.
- Checklist in the editor that offers draft wording for topics it cannot find.
- History of replaced policy text, with restore.
- Classify Apps page for setting the stores and game label of many policies at once.
- Policy list with search, a status filter, and a button that copies the public address.
- Activate, deactivate, edit, and delete policies.
- Public policy display by URL, for example:

```text
http://localhost/policymaker/view.php?policy_id=34
```

- Public privacy policy pages include schema.org JSON-LD metadata.
- Five policy display styles: Clean, Formal, Compact, Developer and Friendly.
- Bootstrap and Font Awesome based interface, pinned by subresource integrity.
- Apache `.htaccess` and Nginx rules that deny access to the database, session files, and application internals.

## Installation

The default installation puts the database and session files in `<app>/data`. That directory is protected by the bundled `.htaccess` and the rules in `nginx-policy-rewrite.sample`. If you cannot use either, or you want the strongest layout, point `POLICYMAKER_DATA_DIR` at a directory outside the web root instead — see [Deployment hardening](#deployment-hardening).

1. Copy the project folder to your web root, for example:

```text
C:\xampp74\htdocs\policymaker
```

2. Make sure PHP has SQLite/PDO SQLite enabled, and that the web server can write to the `data` directory.

3. Visit the installer in your browser:

```text
http://localhost/policymaker/install.php
```

4. Fill in the initial administrator profile fields.

5. Click install. The installer creates the SQLite database, generates the first administrator password (22 characters), and writes `data/installed.lock`.

6. Save the generated password immediately, then log in at:

```text
http://localhost/policymaker/login.php
```

7. **Delete `install.php`.** The lock file already prevents reinstalling, but removing the file is the correct end state:

```bash
rm install.php
```

## Deployment hardening

PolicyMaker stores everything an attacker would want — administrator password hashes and the full text of every policy — in a single SQLite file, plus live session IDs and CSRF tokens in the session directory. Both live under `data/`.

There are two independent layers. Apply both.

### Layer 1: deny access at the web server

This is already in the repository, and it is the layer that makes the default `data` location safe.

- **Apache**: the bundled `.htaccess` denies `data/`, `includes/`, SQLite file extensions, dotfiles, `README.md`, and `*.sample`. It requires `AllowOverride All` (or at least `FileInfo`, `Options`, and `Limit`) on the virtual host, plus `mod_rewrite`, `mod_headers`, and `mod_authz_core`. Verify with:

  ```bash
  curl -s -o /dev/null -w '%{http_code}\n' http://localhost/policymaker/data/policymaker.sqlite
  # 403 is correct. 200 means .htaccess is not being read.
  ```

- **Nginx**: copy the `location` blocks from `nginx-policy-rewrite.sample` into your `server` block. The `^~ /policymaker/data/` prefix must come before the generic PHP location, or Nginx will serve the database as a static file. Verify with:

  ```bash
  curl -s -o /dev/null -w '%{http_code}\n' http://localhost/policymaker/data/policymaker.sqlite
  # 404 is correct. 200 means the deny block is missing or out of order.
  ```

The sample also includes a `limit_req` zone for `login.php`. Every failed password check costs about 140 ms of CPU because of bcrypt cost 12, so this is what keeps the PHP workers available under a guessing attack.

### Layer 2: move the data directory out of the web root

Stronger than any deny rule, because it does not depend on the web server config being right. Set an environment variable for PHP-FPM or Apache:

```apache
# Apache vhost
SetEnv POLICYMAKER_DATA_DIR /var/lib/policymaker
```

```ini
; PHP-FPM pool
env[POLICYMAKER_DATA_DIR] = /var/lib/policymaker
```

```bash
# PHP built-in server, for local testing
POLICYMAKER_DATA_DIR=/var/lib/policymaker php -S 127.0.0.1:8080
```

Then move an existing installation:

```bash
sudo mkdir -p /var/lib/policymaker
sudo mv /var/www/html/policymaker/data/* /var/lib/policymaker/
sudo chown -R www-data:www-data /var/lib/policymaker
sudo chmod 700 /var/lib/policymaker
```

The dashboard shows a red warning whenever the data directory is inside the document root, so you do not need to remember which layout is in use.

### Optional environment variables

| Variable | Purpose |
|---|---|
| `POLICYMAKER_DATA_DIR` | Absolute path for the database and sessions. Put it outside the document root. |
| `POLICYMAKER_BASE_URL` | Fixed base URL, for example `https://policy.example.com`. Recommended behind a reverse proxy; it also removes any dependence on the `Host` header. |
| `POLICYMAKER_FORCE_HTTPS` | Set to `1` to mark the session cookie `Secure` even when PHP cannot detect TLS. |

### Reverse proxy note

The login throttle counts failures per `REMOTE_ADDR`. Behind a reverse proxy every request appears to come from the proxy, so either terminate the throttle at the proxy with `limit_req`, or make the application trust a specific header and strip it at the edge. Do not blanket-trust `X-Forwarded-For`; it is client-controlled.

## Security behaviour

These are properties of the current code, not optional settings.

- **Data directory protection**: database, sessions, and the install lock are denied over HTTP by `.htaccess` and the Nginx sample.
- **Sessions**: `session.use_strict_mode` is on, so a session ID the server never issued is rejected. Cookies are `HttpOnly`, `SameSite=Lax`, and `Secure` whenever TLS is detected. The ID is regenerated on login and on password change.
- **Login throttling**: after 5 failures for one username, or 20 from one IP within 15 minutes, the account is locked for 15 minutes and the response is `429`.
- **No username oracle**: the password is verified against a dummy hash when the username does not exist, so both branches take the same time.
- **Password policy**: at least 12 characters, not equal to the username, not a single repeated character. Enforced server side, not just in the form. Hashes are upgraded automatically on login when the algorithm or cost changes.
- **Installer**: writes `data/installed.lock`, and refuses to install again while the lock exists even if the `admins` table is empty. Errors are logged, not displayed.
- **Output encoding**: policy text is escaped before rendering; JSON embedded in `<script>` uses `JSON_HEX_TAG` so `</script>` in a policy title cannot break out.
- **Headers**: `Content-Security-Policy` (no inline script, `base-uri 'self'`), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, and `X-Powered-By` removed.

## Pretty URLs

The default public policy URL is:

```text
http://localhost/policymaker/view.php?policy_id=34
```

Rewrite rules are included in `.htaccess` and `nginx-policy-rewrite.sample`.

Example pretty URLs:

```text
http://localhost/policymaker/policy/34
http://localhost/policymaker/privacy-policy/34
```

## Upgrading from an earlier version

1. Back up the whole application folder, including `data/`.
2. Copy the new files over the old ones. **Do not copy or replace `data/`.**
3. Open the site. The first visit saves a backup in `data/backups/` and then upgrades the database. The dashboard shows the result. The web server must be able to write to `data/`.
4. Open **Privacy Policies > Classify Apps**. Every existing policy starts as Google Play and not a game.

Policy text, IDs, public addresses, dates and passwords are not changed. If the upgrade fails, nothing is changed, public policies stay available, and the dashboard shows the reason.

To go back, restore both the old files and the backup of the database.

Also check:

- If `data/` is inside the web root, confirm the deny rule is active (see [Deployment hardening](#deployment-hardening)).
- Passwords shorter than 12 characters still work for login. The new rule applies when you set one.

## Store checklist

The checklist looks for keywords in the policy text. "Not found" means the words were not found, not that the policy breaks a rule. It cannot tell whether a statement is true, and it is not legal advice. The rules and the pages they came from are in `includes/store_rules.php`, with the date they were last read.

## Tests

```bash
php tests/run.php              # everything
php tests/run.php Migration    # one file
php tests/run.php Http 1/4     # a quarter of a file, to run parts side by side
```

The tests need the `curl` extension. They use temporary folders and never open `data/`.

## Author

Mohammad Hafiz bin Ismail
Email: mypapit@gmail.com
GitHub: https://github.com/mypapit

## Project URL

GitHub: https://github.com/mypapit/policymaker

## License

Copyright (c) 2026 Mohammad Hafiz bin Ismail (mypapit@gmail.com)

PolicyMaker is licensed under the Simple 2-Clause BSD license. See `LICENSE` for details.
