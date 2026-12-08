Contract Reminder 0.5.0 lets a [JSP-IT Business Suite](https://github.com/JSP-IT/jsp-business-suite) move all of the app's data to another installation, for example from a hosted suite to the organisation's own server, with one export and one import. No lock-in.

## Highlights

- **Suite export** `GET /api/suite/export` (administrators): the settings, categories, partners, contracts, document references, the history of sent reminders and the people, as one JSON document. Records keep their ids, so links to them keep working. Demo data, passwords, sessions and single sign-on subjects are never exported.
- **Suite import** `GET` and `POST /api/suite/import` (administrators): tells whether the app is empty and takes an export into an empty app, all or nothing. Demo data is removed first. People are matched by their email address or created without a password, and get their role at their first single sign-on. Links to other suite apps in document references follow the suite to its new addresses.
- **Nothing is sent twice**: the import sends no email, and the imported reminder history keeps reminders that were already sent from going out again.
- **Container images** for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.5.0`.

## Upgrading

Replace the application or image. A database migration adds two columns to the settings table for the last import; the image runs it at start-up, otherwise run `php artisan migrate --force`. There are no new settings. The image accepts import requests of up to 64 MB; without the image, allow that size for `/api/suite/import` in PHP (`post_max_size`) and in the web server. Without single sign-on the suite endpoints answer 404 and nothing changes.

## Downloads

`contract-reminder-v0.5.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
