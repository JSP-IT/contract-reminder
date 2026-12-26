Contract Reminder 0.12.0 fits Business Suite 0.19.0: one language and one sign-out in the whole suite, the same link back in every header, and a more complete **Today** on the dashboard. Without the suite the app works as before, and it can also be isolated from all networks.

## Security

- The library that handles dates is updated to a version without two known faults, with which a very long date text could keep the server busy (Carbon 3.17.0).

## Added

- **Isolated mode** for closed networks: with `ISOLATED_MODE=true` the app makes no outbound connections at all, whatever the other settings say. Single sign-on, the features of Business Suite and email are off, and people sign in with passwords. Administrators see a badge and the settings that are ignored. Reminders that become due while the mode is on are not sent later. Without the setting nothing changes.
- If everyone has used single sign-on when isolated mode is turned on, an administrator gets a password with a code from the log of the server.
- The example contracts of the suite open the right quotation, task and document in the other apps. This needs Business Suite 0.19.0; add the example data again after updating.
- **Only my tasks** in the suite's Today: the app tells which deadlines are of your own contracts.
- Signing out of Business Suite, or of another of its apps, also ends the session in this app. This needs Business Suite 0.19.0, or the back-channel logout URL in the provider's settings for the app.
- The README tells in which ways the app can be used and what it does together with the other JSP-IT apps.

## Changed

- The link back to Business Suite is always first in the header and says *← Business Suite*, the name of the suite in all the texts of the app now. On a narrow screen it is on a row of its own above the app's name.
- In Finnish, this app and the others of Business Suite are called by their Finnish names everywhere, as here *Sopimusmuistuttaja*. Earlier the names were partly in English. This also goes for the emails and their sender, unless you have set a `MAIL_FROM_NAME` of your own.
- Staff Manager and Timesheet are shown by these names, without *JSP-* in front.

## Fixed

- The app follows the language chosen in Business Suite, from the first page on, and a language changed here changes in the suite and its other apps too. Before, each app stayed in its own language. This needs Business Suite 0.19.0.
- The header fits every screen from a small phone to a wide display; before, its end could be outside the screen. On a phone the language is chosen in the account menu. On a computer the pages are on a row of their own.
- The start page no longer scrolls sideways on a phone; a wide table scrolls in its own card.
- The suite's Today and calendars show a deadline as overdue exactly when this app does. A contract whose end date or review date has passed is now shown as overdue, and the notice deadlines of terms that have already been renewed are not.

## Upgrading

Take a backup first, as before every update. Then pull the new image and restart the container, or replace the application. The database is updated by itself at the start. `ISOLATED_MODE` is a new, optional setting; without it nothing changes.

Business Suite 0.19.0 uses this version. Update there the whole suite and run its `upgrade.sh`, which makes signing out reach every app; an older suite stays with version 0.11.

## Downloads

`contract-reminder-v0.12.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`. Container images for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.12.0` (or `:0.12`).

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
