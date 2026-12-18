# Verification record

Verified on **18 December 2026** with PHP 8.4, MariaDB 11.8, and headless Chromium.

| Suite | Result | Coverage |
|---|---:|---|
| PHP/JavaScript syntax | Pass | All 54 PHP files and `public/assets/js/app.js` |
| CLI installer | Pass | Refusal without `--fresh`; fresh import created 12 tables using 41 SQL statements |
| `tests/integration.php` | **55/55** | Validation, exact money, ownership, review/resubmission, record issuance, transitions, slots, cancellation, challans, payment retries |
| `tests/http_workflows.py` | **204/204** | Real public/customer/admin forms, registration, login throttle, profile/password, notifications, CSRF, contact, settings, suspension, CSV |
| `tests/concurrency.php` | **84/84** | Eight-way slot competition, repeated cancellation, payment retries, pay/void races, booking/review races |
| `tests/browser_checks.py` | **875/875** | Public/customer/admin routes at 390px and 1440px; edge routes at 320/768/1024px; labels, names, IDs, overflow, menus, quick-fill, tracking, dates, filters, confirmations, history |

Total recorded functional/browser assertions: **1,218 passed, 0 failed**.

The browser suite intentionally visits one validation-error page to test history navigation; its expected HTTP 422 network log is excluded from the unexpected-console assertion. All valid routes completed without JavaScript or console errors.

## Reproduce

Use a disposable database and run the fresh installer before each mutating suite. Set the same `DB_*` environment for PHP and `BASE_URL` for HTTP/browser suites.

```bash
php scripts/install.php --fresh
php tests/integration.php

php scripts/install.php --fresh
php tests/concurrency.php

php scripts/install.php --fresh
BASE_URL=http://127.0.0.1:8080/ python3 tests/http_workflows.py

php scripts/install.php --fresh
PLAYWRIGHT_BROWSERS_PATH=/path/to/browsers \
BASE_URL=http://127.0.0.1:8080/ \
SCREENSHOT_DIR=/tmp/rto-screens \
python3 tests/browser_checks.py
```

The concurrency suite starts short-lived local PHP worker processes and removes its start-barrier file. It does not require a web server. HTTP and browser suites require the site to be running.
