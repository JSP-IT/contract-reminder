Contract Reminder 0.11.3 opens the right page from links in emails and other apps. Updating is worth it if you use single sign-on.

## Fixed

- With single sign-on, a link to a page in an email or in another app opens that page also when you have to sign in first. It used to open the front page.
- Two people who sign in or save at the same moment no longer get an error page on SQLite.

## Changed

- The example data that JSP-IT Business Suite adds is now about one example company in every app, with the same people, rooms and customers.

## Upgrading

Pull the new image and restart the container, or replace the application. No new settings and no database changes. JSP-IT Business Suite uses the image tag `:0.11`, so `docker compose pull && docker compose up -d` there brings this version.

## Downloads

`contract-reminder-v0.11.3.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`. Container images for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.11.3` (or `:0.11`).

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
