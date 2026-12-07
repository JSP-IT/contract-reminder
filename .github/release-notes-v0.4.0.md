Contract Reminder 0.4.0 lets a [JSP Business Suite](https://github.com/JSP-IT/jsp-business-suite) administrator fill the app with example data and remove it again, and gives the suite the contract deadlines of a range of days for its calendars.

## Highlights

- **Suite demo data** `GET`, `POST` and `DELETE /api/suite/demo`: an administrator adds about twenty contracts of a fictitious small Finnish company, with partners, categories, documents, three fictitious colleagues and reminder history, dated relative to today: overdue deadlines, deadlines today, this week and this month, and contracts added earlier today. The administrator owns part of them, so the suite's numbers and "Today" feed show something at once. The content is in Finnish or English, as the suite asks.
- **Removable without touching real data**: every demo row is marked in the database, and DELETE removes those rows only. A real contract that was given a demo owner, partner or category stays, without that reference. Existing data is never changed by the demo.
- **Demo users cannot sign in**: they have `.invalid` email addresses and no password, and single sign-on never links a person to them.
- **Demo data sends no email**: the daily reminder run skips demo contracts and never writes to demo users or `.invalid` addresses. The suite's numbers, feed and agenda show the demo data like any other.
- **Suite agenda endpoint** `GET /api/suite/agenda?from=…&to=…&tz=…`: the notice, renewal decision, end and review deadlines of the contracts you can see for up to 92 days, with recurring renewal terms expanded, for the suite's calendars. Each item has the same id as in the "Today" feed.
- **Container images** for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.4.0`.

## Upgrading

Replace the application or image. A database migration adds a `demo` column to seven tables; the image runs it at start-up, otherwise run `php artisan migrate --force`. There are no new settings. The ids of the feed's deadline items now end with the date. Without single sign-on the suite endpoints answer 404 and nothing changes.

## Downloads

`contract-reminder-v0.4.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
