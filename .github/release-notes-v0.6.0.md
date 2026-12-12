Contract Reminder 0.6.0 takes contract drafts from other [JSP-IT Business Suite](https://github.com/JSP-IT/jsp-business-suite) apps. When a quotation is accepted in Quotation Calculator, a contract draft is made here with one click: the customer becomes the partner, and the quotation's value and dates come along. The quotation and the contract link to each other.

## Highlights

- **Contract drafts from other apps** `POST /api/suite/contract-drafts` (the `admin` or `editor` role, with the person's own single sign-on token): title, reference, partner, dates, value, notes and a link to the record in the other app. An existing partner with the same business ID, or the same name, is used and never changed. The answer gives the draft's id and address. Sending the same request again with the same `Idempotency-Key` gives the same draft, so nothing is made twice. Errors follow the JSP-IT interoperability standard, in Finnish or English.
- **Draft status**: a draft has no deadlines, sends no reminders and is not counted as an active contract. Its page asks to check the terms (renewal, notice period, reminders) and has **Activate**. The dashboard tells how many drafts are waiting, and the contract list can show only drafts.
- **Where it came from**: a contract made in another suite app shows the app and the record, with a link.
- **Demo data, export and import**: the demo data has a draft made from a quotation. The suite export and import keep where a contract came from and rewrite its link to the new suite addresses.
- **Security updates**: laravel/framework 13.46.0 and guzzlehttp/guzzle 8.7.0.
- **Container images** for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.6.0`.

## Upgrading

Replace the application or image. A database migration adds the source and the idempotency key of a draft to the contracts table; the image runs it at start-up, otherwise run `php artisan migrate --force`. There are no new settings. Without single sign-on the suite endpoints answer 404 and nothing changes.

## Downloads

`contract-reminder-v0.6.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
