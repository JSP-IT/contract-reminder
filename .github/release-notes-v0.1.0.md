First release of Contract Reminder, a self-hosted contract deadline and renewal tracker for small and medium-sized businesses. Record your contracts with their renewal rules and notice periods, and Contract Reminder calculates the notice deadlines, renewal dates and expiry dates, shows them on a dashboard, deadline list and calendar, and sends email reminders before each deadline. Finnish and English.

## Highlights

- **Four renewal types**: fixed term, renews automatically, renewal by decision and indefinite, with notice periods in days, weeks or months and an optional review date.
- **Calculated deadlines**: notice deadlines, renewal dates, renewal decisions and expiry dates, with automatic roll-over of renewing contracts and correct handling of late notice and month ends. Overdue deadlines stay visible until you act on them.
- **Dashboard, deadline list and calendar** with colour-coded urgency (overdue, today, soon, upcoming, later), always paired with a symbol and text.
- **Email reminders** before each deadline (by default 90, 30, 14, 7 and 1 days before, configurable globally and per contract). Each reminder is sent at most once, missed days are caught up, and failed deliveries are retried. SMTP is optional.
- **Partners, categories, search, filters and CSV export** (Excel-friendly in both languages).
- **Viewer, editor and administrator roles** and confidential contracts visible only to administrators, the owner and the creator.
- **Security**: account lockout and rate limiting, encrypted `SameSite=Strict` sessions, CSRF protection, a strict Content Security Policy, escaped emails and formula-safe CSV exports. No external services or telemetry.
- **Self-hosted**: Docker image and Compose setup with a scheduler service; SQLite by default, PostgreSQL supported.

## Getting started

```bash
git clone https://github.com/JSP-IT/contract-reminder.git
cd contract-reminder
docker compose up -d
```

Open http://localhost:8080 and create the administrator account. Add `SEED_DEMO_DATA=true` to try it with sample data (sign in as `admin@example.com` / `demo-password`). See the [README](https://github.com/JSP-IT/contract-reminder#readme) for SMTP, the scheduler and installing without Docker.

## Downloads

`contract-reminder-v0.1.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

Contract Reminder calculates dates from the terms you enter; it is not legal advice. Always check the contract itself.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
