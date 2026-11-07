# PolicyMaker

PolicyMaker is a lightweight PHP and SQLite web application for creating, managing, publishing, and displaying privacy policies for Android mobile applications.

It includes an administrator-only Privacy Policy wizard that generates structured policy text from simple yes/no, radio, checkbox, and text-field inputs. Each generated policy receives a permanent `policy_id` that can be activated and displayed publicly.

![PolicyMaker Dashboard Screenshot](https://blog.mypapit.net/wp-content/uploads/2026/07/Screenshot-2026-07-02-150407.png)

![PolicyMaker Policy Wizard Screenshot](https://blog.mypapit.net/wp-content/uploads/2026/07/Screenshot-2026-07-02-151513.png)

## Requirements

- PHP **8.3** or newer (tested on 8.3.6 and 8.4.27).
- The `pdo_sqlite`, `sqlite3`, `session`, and `json` extensions. `mbstring` is used for password length validation.
- A web server that can run PHP, or PHP's built-in server for local use.

There is no `composer.json`. The application has no third-party PHP dependencies, so there is nothing to install.

## Features

- Password-protected administrator dashboard.
- Installation script that creates the SQLite database and generates the first administrator password.
- Administrator profile fields for author name, organization, contact email, and website.
- Privacy Policy wizard for Android apps with questions for:
  - application name, package name, website, and effective date
  - personal information collection
  - account registration
  - analytics and crash reporting
  - advertising
  - location, camera, microphone, and contacts access
  - Android permissions
  - service providers
  - payments and in-app purchases
  - data retention
  - security measures
  - user privacy rights
  - children's privacy
- Data retention presets and checkboxes for common policy components.
- Children's Privacy options, including simple offline apps that do not collect children's information.
- Service Providers options, including fully offline apps with no third-party data sharing.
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

Rewrite examples are included in `.htaccess` (commented) and `nginx-policy-rewrite.sample`.

Example pretty URLs:

```text
http://localhost/policymaker/policy/34
http://localhost/policymaker/privacy-policy/34
```

## Upgrading from an earlier version

Existing installations keep working with no migration step: the schema is created with `CREATE TABLE IF NOT EXISTS`, and the login-throttle table is added on first use. Two things to check after upgrading:

1. If your `data` directory is inside the web root, confirm the `.htaccess` or Nginx deny rule is active (see above).
2. Existing passwords shorter than 12 characters still work for login. Change them from the Administrators page; the new policy applies when you set one.

## Author

Mohammad Hafiz bin Ismail
Email: mypapit@gmail.com
GitHub: https://github.com/mypapit

## Project URL

GitHub: https://github.com/mypapit/policymaker

## License

Copyright (c) 2026 Mohammad Hafiz bin Ismail (mypapit@gmail.com)

PolicyMaker is licensed under the Simple 2-Clause BSD license. See `LICENSE` for details.
