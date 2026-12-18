# RTO Connect Management System

A complete, responsive **PHP/MySQL RTO service portal** with original generated transport imagery, a burgundy/brass/ivory design system, customer workflows, and an administrator command centre.

> **Educational simulation only.** RTO Connect is not affiliated with a government or transport authority. Records, registration numbers, licences, challans, receipts, and payments are fictional. No real identity verification, email/SMS, government notice, or payment rail is connected.

## Included workflows

- **Public:** photographic home page, service catalogue, reference tracking, and a local support-contact form.
- **Customer:** registration, profile/security settings, notifications, vehicle applications, driving-licence applications, resubmission/cancellation, appointment booking/cancellation, challans, simulated payments, and approved vehicle/licence records.
- **Administrator:** dashboard analytics, application review and record issuance, appointment status management, customer suspension/reactivation, vehicle/licence registries, challan issue/void, support inbox, office settings, activity log, reports, and CSV export.
- **Interface:** local generated hero/document/emblem artwork, responsive navigation, accessible labels, mobile layouts, CSP-safe JavaScript, timelines, filters, charts, and confirmation prompts.

## Requirements

- PHP **8.1+** with `pdo_mysql` and sessions enabled
- MySQL **8.0+** or MariaDB **10.6+**
- A web server with PHP, or PHP's built-in server for local evaluation
- Optional tests: Python 3, `requests`, `beautifulsoup4`, Playwright, and Chromium

No Composer packages, CDN assets, external fonts, or runtime third-party services are required.

## Fresh installation

**Warning:** the installer drops and recreates all 12 RTO Connect tables. Use a disposable database and back up any existing data first.

1. Set the web document root to **`public/`**. Do not use the project root as a production document root.
2. Create an empty database account with permission to install the schema, then run:

   ```bash
   cd rto-management-system
   export DB_HOST=127.0.0.1
   export DB_PORT=3306
   export DB_NAME=rto_management
   export DB_ADMIN_USER=root
   export DB_ADMIN_PASS='your-installer-password'
   php scripts/install.php --fresh
   ```

   `DB_SOCKET=/path/to/mysql.sock` can be used instead of host/port. The installer refuses to run without `--fresh` and verifies that exactly 12 tables exist afterward.

3. Create a least-privilege application account in MySQL:

   ```sql
   CREATE USER 'rto_app'@'localhost' IDENTIFIED BY 'replace-with-a-long-random-password';
   GRANT SELECT, INSERT, UPDATE, DELETE ON rto_management.* TO 'rto_app'@'localhost';
   FLUSH PRIVILEGES;
   ```

4. Configure the **web/CLI application environment**:

   ```bash
   export DB_HOST=127.0.0.1
   export DB_PORT=3306
   export DB_NAME=rto_management
   export DB_USER=rto_app
   export DB_PASS='replace-with-a-long-random-password'
   export APP_DEBUG=false
   ```

   The application reads real environment variables; it does not auto-load `.env` files. `.env.example` is a reference only. Keep installer administrator credentials out of the public web environment.

5. Ensure `storage/sessions` and `storage/logs` are writable by PHP, then open `public/index.php` through the configured site.

For a quick local evaluation after installation:

```bash
php -S 127.0.0.1:8080 -t public
```

Open `http://127.0.0.1:8080/index.php?r=home`.

## Demo accounts

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@rtoconnect.local` | `Admin@123` |
| Customer | `arav@example.com` | `Customer@123` |

The sign-in page also has quick-fill buttons. Change these credentials before any shared deployment.

Sample public tracking references:

- `RTO-V-DEMO1002` — submitted vehicle application
- `RTO-A-DEMO1001` — confirmed appointment

## Configuration

| Variable | Default | Purpose |
|---|---|---|
| `DB_HOST` | `127.0.0.1` | MySQL host |
| `DB_PORT` | `3306` | MySQL port |
| `DB_SOCKET` | empty | Optional Unix socket; takes precedence over host/port |
| `DB_NAME` | `rto_management` | Database name; installer accepts letters, numbers, underscores |
| `DB_USER` / `DB_PASS` | `root` / empty | Application database credentials; set a least-privilege user |
| `APP_DEBUG` | `false` | Shows detailed errors when true; use only in local development |
| `DB_ADMIN_USER` / `DB_ADMIN_PASS` | application credentials | CLI installer-only administrative login |

Office name, support email, slot capacity (1–20), and booking horizon (1–90 days) are manageable in the administrator settings screen. Dates and times use `Asia/Kolkata`.

## Security and data integrity

- Prepared PDO statements and allowlisted dynamic table/type names
- `password_hash`/`password_verify`, session ID regeneration, HttpOnly/SameSite cookies, and Secure cookies on HTTPS
- CSRF tokens on state-changing forms and role/ownership checks on records
- Escaped output, local-only assets, CSP, frame/MIME/referrer protections, and CSV formula-injection escaping
- Session-based login throttling and an administrator activity log
- `DECIMAL(10,2)` money storage with integer-paisa validation and formatting
- `READ COMMITTED` transactions with consistent **user → record → slot/payment** lock ordering
- Atomic slot reservation/release, related-application checks, valid review/appointment transitions, and suspension checks
- Unique payment/challan constraints and 32-character client tokens for idempotent simulated-payment retries

This is a demonstration, not a hardened internet-facing government system. A production deployment should also add HTTPS, reverse-proxy rate limiting, centralized monitoring, backups, secret management, and an independent security review.

## Tests

**Run tests only against a disposable database. Every suite mutates data; run the fresh installer between suites.**

```bash
php tests/integration.php
php tests/concurrency.php
BASE_URL=http://127.0.0.1:8080/ python3 tests/http_workflows.py
PLAYWRIGHT_BROWSERS_PATH=/path/to/browsers \
  BASE_URL=http://127.0.0.1:8080/ \
  python3 tests/browser_checks.py
```

Python test dependencies:

```bash
python3 -m pip install requests beautifulsoup4 playwright
python3 -m playwright install chromium
```

- `integration.php`: 55 service, validation, ownership, transition, money, slot, and payment checks
- `http_workflows.py`: 204 real form/authentication/admin/CSRF workflow checks
- `concurrency.php`: 84 separate-process booking, cancellation, payment, void, and review race checks; requires CLI `proc_open`
- `browser_checks.py`: 875 Chromium route, responsive, accessibility, and interaction checks at 320–1440px

See `TESTING.md` for the recorded verification summary.

## Project structure

```text
app/Core/          Bootstrap support, database, authentication, helpers, transactional service
app/Controllers/   Public, authentication, customer, and administrator controllers
app/Views/         Public/auth/dashboard layouts and all feature views
config/            Environment and session/security configuration
public/            Front controller and local CSS/JavaScript/generated images
database/          Resettable 12-table schema and fictional seed data
scripts/           CLI-only fresh installer
storage/           Protected session/log directories
tests/             Integration, HTTP, concurrency, and Chromium suites
```

The release archive excludes session files, logs, local environment files, and credentials.
