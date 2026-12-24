# PolicyMaker

PolicyMaker is a lightweight PHP and SQLite web application for creating, managing, publishing, and displaying privacy policies for apps and games on Google Play and the Microsoft Store.

Current release: **2.1.0 (build 3)**. See [CHANGELOG.md](CHANGELOG.md).

An administrator-only wizard turns simple questions into structured policy text and checks it against topics both stores expect. Each generated policy receives a permanent `policy_id` that can be activated and displayed publicly.

![PolicyMaker Dashboard Screenshot](https://blog.mypapit.net/wp-content/uploads/2026/07/Screenshot-2026-07-02-150407.png)

![PolicyMaker Policy Wizard Screenshot](https://blog.mypapit.net/wp-content/uploads/2026/07/Screenshot-2026-07-02-151513.png)

## Requirements

- PHP **8.3** or newer (2.1.0 was tested on 8.3.38).
- The `pdo_sqlite`, `sqlite3`, `session`, and `json` extensions. `mbstring` is used for password length validation.
- A web server that can run PHP, or PHP's built-in server for local use.

There is no `composer.json`. The application has no third-party PHP dependencies, so there is nothing to install.

## Features

- Password-protected administrator dashboard.
- Installation script that creates the SQLite database and generates the first administrator password.
- Administrator profile fields for author name, organization, contact email, and website.
- Privacy Policy wizard in eight steps:
  - app and stores (Google Play, Microsoft Store or both), and publisher
  - data types, what each is used for, and where it goes
  - accounts and account deletion, location, camera, microphone, contacts, nearby devices, notifications and files
  - service providers, analytics, crash reporting, ads, purchases and AI features
  - an optional games step: multiplayer, chat, player content, saves, game services, virtual items, random rewards and anti-cheat
  - audience and children's privacy, retention, security and user controls
- Preview before saving, with a store checklist and reminders for each store.
- Checklist in the editor that offers draft wording for topics it cannot find.
- History of replaced policy text, with restore.
- Classify Apps page for setting the stores and game label of many policies at once.
- Generated policy list with app name, policy ID, status, style, and update time.
- Activate, deactivate, edit, and delete generated policies.
- Public policy display by URL, for example:

```text
http://localhost/policymaker/view.php?policy_id=34
```

- Public privacy policy pages include schema.org JSON-LD metadata.
- Three to five simple policy display styles.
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
