Contract Reminder 0.10.0 adds the documents that a contract requires, such as the partner's insurance certificate or a licence, to Document Expiry Tracker in [JSP-IT Business Suite](https://github.com/JSP-IT/jsp-business-suite), and shows their expiry status back on the contract.

## Highlights

- **Add a document to Document Expiry Tracker**: with `SUITE_DOCUMENTS_URL` and single sign-on, people who may change a contract add a certificate, licence or permit with its category, number, holder and expiry date. The document gets the contract's owner as the responsible person and a link back to the contract, and Document Expiry Tracker reminds about its expiry. Sending the form again gives the same document, never a second one.
- **Status shown back**: the contract's page lists its documents with a link to each and its status there: valid, expires soon, expired, does not expire or archived, with the expiry date and the latest renewal. It is asked when someone who may change the contract opens its page, at most once a minute for each document. **Remove** takes a document off the contract and leaves it in Document Expiry Tracker.
- **Works alone**: the calls use the person's own token, wait at most 5 seconds and are checked before anything is shown. When Document Expiry Tracker is down, does not accept the person or the details, or the category is gone, the form says so and keeps what was typed. Without `SUITE_DOCUMENTS_URL` or single sign-on nothing changes. Finnish and English, light and dark theme.
- **Export and import**: the suite export and import keep the documents with their idempotency keys and rewrite their links to the new suite addresses.
- **Container images** for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.10.0`.

## Upgrading

Replace the application or image. A database migration adds the table of tracked documents; the image runs it at start-up, otherwise run `php artisan migrate --force`. The new setting `SUITE_DOCUMENTS_URL` is optional: the internal address of Document Expiry Tracker (the suite's Compose file sets it). Document Expiry Tracker 0.8.0 or later is needed. People signed in with a password are asked to sign in with single sign-on before they add a document.

## Downloads

`contract-reminder-v0.10.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
