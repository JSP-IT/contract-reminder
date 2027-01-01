Contract Reminder 0.13.1 lets notice be recorded for a contract that has not started yet, and fixes the single sign-on of a large office.

## Fixed

- Notice, or a decision not to renew, can be recorded for a contract that has not started yet: the date can be up to a year before the start date or today, whichever is earlier. Before, the form suggested today and then refused it.
- An indefinite contract whose notice period passes before the start date brings no payments to the cash flow.
- Messages about a date that is too early or too late write the limit in the form of the person's language (8.1.2027, or 8 Jan 2027), not as 2027-01-08.
- A search of partners that finds nothing tells so, instead of telling that there are no partners yet.
- Single sign-on lets a large office in: 300 requests a minute from one network address instead of 30, which was full after 15 people had signed in from behind the same address.

## Upgrading

Take a backup first, as before every update. Then pull the new image and restart the container, or replace the application. No database changes and no new settings.

Business Suite 0.21.0 uses this version, and so does 0.20.0 after `docker compose pull && docker compose up -d`.

## Downloads

`contract-reminder-v0.13.1.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`. Container images for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.13.1` (or `:0.13`).

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
