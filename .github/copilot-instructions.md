# Instructions for developers and AI agents

Contract Reminder follows contracts, their notice deadlines and renewals, and reminds by email: Laravel 13 (PHP 8.4+) with
Blade and Tailwind CSS, on SQLite or PostgreSQL. It is one of the JSP-IT Business Suite apps.

## Build and test

```bash
composer install && npm ci
vendor/bin/pint --test
vendor/bin/phpstan analyse
vendor/bin/phpunit
npm run build
composer audit && npm audit
php scripts/check-licenses.php
```

Setup and the rest of the guidelines: [CONTRIBUTING.md](../CONTRIBUTING.md). CI also runs the tests on PostgreSQL and
starts the Docker image.

## Lasting rules

- **Works alone**: the main work is done with the app's own accounts, without the suite or any other service.
- **Operating modes**: standalone, server, isolated and suite-integrated. Do not add an offline or browser-only mode, a
  PWA, a command-line tool or a synchronization without a decision by the maintainers.
- **One gate for outbound connections**: `app/Providers/IsolatedModeServiceProvider.php`. Use only Laravel's `Http`
  client and mailer, which it covers. A test refuses `curl`, sockets and other ways out.
- **Isolated mode**: `ISOLATED_MODE=true` wins over every other setting (`App\Support\IsolatedMode`), and the app still
  works: `tests/Feature/IsolatedModeTest.php`. A new outbound setting goes into its list of ignored settings.
- **Data**: the app owns contracts, their deadlines and reminders, partners and categories. No
  shared database, no two-way synchronization.
- **Other apps**: a task or a document goes out one way, with a stable id and an `Idempotency-Key`; only its status
  is read back. Calls use the signed-in person's own access token, never a shared one.
- **Deadline rules** belong in `app/Deadlines`, without database access, with hand-calculated unit tests.
- **Reminders** are sent at most once, never late from isolated mode, and never for demo data.
- **Today in the suite shows the same as the app**: overdue in the agenda is what `DeadlineBoard::open()` lists
  (`tests/Feature/SuiteTodayTest.php`).
- **Confidential contracts**: every new list, export and endpoint uses `Contract::visibleTo()`.
- **Integrations are optional**, off without their setting, and never advertised before they exist.
- **No** telemetry, external services, CDNs or web fonts. The Content Security Policy blocks inline styles and scripts, and
  pages work without JavaScript.
- **Settings** are read from the environment only in `config/`, because the configuration is cached at start.
- **Texts** in English and Finnish, always both: `lang/en` and `lang/fi`.
- **Accessibility**: labels, keyboard use, never colour alone. Check the light and dark themes and a phone's width.
- **Released migrations** are never changed. SQLite and PostgreSQL both work.

## In the same change

- Tests for the changed behaviour, and a line under *Unreleased* in [CHANGELOG.md](../CHANGELOG.md).
- When a mode, a setting or an integration changes: the README sections *Operating Modes and Deployment Options* (with its
  compatibility table) and *Integrations with other JSP-IT applications*, `compose.yaml` and `.env.example`, and the suite's
  registry (`internal/modules` in [jsp-business-suite](https://github.com/JSP-IT/jsp-business-suite)).
- Commit messages are plain English sentences, with no `Co-authored-by` or AI attribution lines.

## Rules of the whole suite

- [New app checklist](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/new-app-checklist.md)
- [Operating modes](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/operating-modes.md)
- [Data ownership](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/data-ownership.md)
- [Integration contract](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/integration.md)
