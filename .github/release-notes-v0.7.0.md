Contract Reminder 0.7.0 shares partners with the customers of Quotation Calculator in [JSP-IT Business Suite](https://github.com/JSP-IT/jsp-business-suite). A new partner can be filled in from a customer there, and Quotation Calculator can fill in a new customer from the partners here, so the same organisation is not typed twice.

## Highlights

- **Find in another app**: with `SUITE_DIRECTORY_URL` set to Quotation Calculator's internal address, the new partner form searches its customers with the person's own single sign-on token. **Use these details** fills in the form, and the saved partner shows **Copied from** with a link to the customer. When the other app is down, does not accept the person or has no directory, the form says so and works as before; nothing typed is lost.
- **Suite directory** `GET /api/suite/directory?q=&limit=` (every role): the partners with their business ID, contact person, email, phone, address and page address, for another suite app to fill in its own form. Notes and websites are not shared. Errors follow the JSP-IT interoperability standard, in Finnish or English.
- **The person's own tokens**: single sign-on keeps the access and refresh tokens in the encrypted server-side session, refreshes the access token when needed and never sends them to the browser.
- **Export and import**: the suite export and import keep where a partner was copied from and rewrite its link to the new suite addresses.
- **Container images** for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.7.0`.

## Upgrading

Replace the application or image. A database migration adds the source of a copied partner to the partners table; the image runs it at start-up, otherwise run `php artisan migrate --force`. The new setting `SUITE_DIRECTORY_URL` is optional: without it the partner form has no search and nothing changes. People signed in before the upgrade sign in again before their first search. Without single sign-on the suite endpoints answer 404 as before.

## Downloads

`contract-reminder-v0.7.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
