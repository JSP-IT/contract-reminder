Contract Reminder 0.3.0 brings the day's contract deadlines to the "Today" feed of the [JSP Business Suite](https://github.com/JSP-IT/jsp-business-suite) dashboard.

## Highlights

- **Suite feed endpoint** `GET /api/suite/feed`: the day's items and today's activity for the suite dashboard's feed, with the same single sign-on tokens and permissions as the suite summary.
- **Deadlines of the day**: notice deadlines and renewal decisions (danger), contract ends and review dates (warning) of the contracts you can see, your own contracts first. Each item links to the contract.
- **Today's activity**: the contracts you can see that were added during the day, with who added them.
- **Container images** for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.3.0`.

## Upgrading

Replace the application or image; there are no database changes and no new settings. Without single sign-on the endpoint answers 404 and nothing changes.

## Downloads

`contract-reminder-v0.3.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
