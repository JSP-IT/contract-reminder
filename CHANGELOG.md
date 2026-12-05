# Changelog

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-05

First release.

### Added

- Contracts with partner, category, owner, start and end dates, value, notes, document references and a
  confidential flag.
- Fixed-term, automatically renewing, renewal-by-decision and indefinite contracts with notice periods in days,
  weeks or months, and an optional review date.
- Calculated notice deadlines, renewal dates, renewal decision deadlines and expiry dates, including automatic
  roll-over of renewing contracts and late notice.
- Actions: record notice or a decision not to renew, renew with a new end date, mark as ended, reopen, archive and
  restore.
- Dashboard with overdue and upcoming deadlines and the automatic renewals of the next 90 days; deadline list;
  monthly calendar with projected renewals; colour-coded urgency with symbols and text.
- Daily email reminders before each deadline with configurable reminder days (globally and per contract),
  duplicate protection, catch-up after missed days, retries and a delivery history; `reminders:send` command with
  `--dry-run`.
- Partners with contact details; categories; search, filters, sorting and CSV export.
- Users with viewer, editor and administrator roles; first-run setup; account lockout and rate limiting.
- Finnish and English user interface and emails.
- Docker image and Compose setup with a scheduler service; SQLite by default, PostgreSQL supported.
- Sample data (`SEED_DEMO_DATA=true` or `php artisan db:seed`).

[Unreleased]: https://github.com/JSP-IT/contract-reminder/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/JSP-IT/contract-reminder/releases/tag/v0.1.0
