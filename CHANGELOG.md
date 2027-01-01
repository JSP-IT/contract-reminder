# Changelog

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.14.0] - 2027-01-01

### Added

- **Invoice drafts of a contract's payments**: with `SUITE_INVOICE_DRAFT_URL` and single sign-on, people who may change a
  contract that brings income in euros choose its months, quarters or years on the contract's page, and a draft with a row
  for each is made in Invoicing. The page shows which payments are on an invoice already, with the invoice's status and a
  link. A payment is invoiced once: a second try shows the invoice, and a deleted draft or a full credit frees the payment.
  When the contract was made from a quotation that has invoices of its own, they are shown too. Without the setting nothing
  changes.

## [0.13.1] - 2027-01-01

### Fixed

- Notice, or a decision not to renew, can be recorded for a contract that has not started yet: the date can be up to a year
  before the start date or today, whichever is earlier. Before, the form suggested today and then refused it.
- An indefinite contract whose notice period passes before the start date brings no payments to the cash flow.
- Messages about a date that is too early or too late write the limit in the form of the person's language (8.1.2027, or
  8 Jan 2027), not as 2027-01-08.
- A search of partners that finds nothing tells so, instead of telling that there are no partners yet.
- Single sign-on lets a large office in: 300 requests a minute from one network address instead of 30, which was full after
  15 people had signed in from behind the same address.

## [0.13.0] - 2027-01-01

### Added

- **Customers of several apps in the partner form**: `SUITE_DIRECTORY_URL` can have several addresses separated by commas,
  for example Customer Management and Quotation Calculator. The results are shown by app, and an app that does not answer
  does not hide the others. One address works as before.
- A partner that was copied from another app keeps the customer's id there. **Get the current details** on the partner's
  page shows what the other app has now, also when the customer has been archived or combined with another there. Nothing
  changes before you save.
- **Link to a customer in another app** on the page of a partner that is already here: search the customer in the other
  apps and link the partner to it, or remove the link. The partner's own details do not change. Only for the people who
  may edit partners.
- Contract drafts can tell the customer's record in the directory (`partner.app` and `partner.id`). A partner with the
  same link is used first, then the business ID and the name as before, and a new partner keeps the link.
- `GET /api/suite/customer-records` gives the contracts of a customer to Customer Management, only those that the person
  may see here. The contracts of a partner that was imported there from this app are found also without a business ID.
- The cash flow tells the quotation that a contract was made from (`origin`), so that Cashflow Planner can count the
  same sale once.
- Customer Management, Project Management and Invoicing have their Finnish names in the Finnish texts.

### Changed

- The link to the customer on a partner's page is called **In another app** instead of **Copied from**, as a partner can
  now have it without its details being copied.
- The example data fits with that of the other apps in Business Suite: the example customer has a business ID, so Customer
  Management finds its contracts, and the contract draft tells the forecast which example quotation it was made from.

### Security

- Three libraries are updated to versions without known faults, with which a long or hostile text could keep the server
  busy (email-validator 4.0.7, CommonMark 2.13.0, nette/utils 4.1.7).

## [0.12.0] - 2026-12-26

### Security

- The library that handles dates is updated to a version without two known faults, with which a very long date text
  could keep the server busy (Carbon 3.17.0).

### Added

- **Isolated mode** for closed networks: with `ISOLATED_MODE=true` the app makes no outbound connections at all, whatever
  the other settings say. Single sign-on, the features of Business Suite and email are off, and people sign in
  with passwords. Administrators see a badge and the settings that are ignored. Reminders that become due while the mode
  is on are not sent later. Without the setting nothing changes.
- If everyone has used single sign-on when isolated mode is turned on, an administrator gets a password with a code from
  the log of the server.
- The example contracts of the suite open the right quotation, task and document in the other apps. This needs Business Suite 0.19.0; add the example data again after updating.
- **Only my tasks** in the suite's Today: the app tells which deadlines are of your own contracts.
- Signing out of Business Suite, or of another of its apps, also ends the session in this app. This needs Business Suite 0.19.0, or the back-channel logout URL in the provider's settings for the app.
- The README tells in which ways the app can be used and what it does together with the other JSP-IT apps.

### Changed

- The link back to Business Suite is always first in the header and says *← Business Suite*, the name of the suite
  in all the texts of the app now. On a narrow screen it is on a row of its own above the app's name.
- In Finnish, this app and the others of Business Suite are called by their Finnish names everywhere, as here
  *Sopimusmuistuttaja*. Earlier the names were partly in English. This also goes for the emails and their sender, unless
  you have set a `MAIL_FROM_NAME` of your own.
- Staff Manager and Timesheet are shown by these names, without *JSP-* in front.

### Fixed

- The app follows the language chosen in Business Suite, from the first page on, and a language changed here changes
  in the suite and its other apps too. Before, each app stayed in its own language. This needs Business Suite 0.19.0.
- The header fits every screen from a small phone to a wide display; before, its end could be outside the screen. On a phone
  the language is chosen in the account menu. On a computer the pages are on a row of their own.
- The start page no longer scrolls sideways on a phone; a wide table scrolls in its own card.
- The suite's Today and calendars show a deadline as overdue exactly when this app does. A contract whose end date or review
  date has passed is now shown as overdue, and the notice deadlines of terms that have already been renewed are not.

## [0.11.3] - 2026-12-26

### Changed

- The example data that JSP-IT Business Suite adds is now that of the example company the suite's apps share: the
  draft of the club room renovation has the net total of the quotation it was made from, 4,510.80 euros.

### Fixed

- With single sign-on, a link to a page in an email or in another app opens that page also when you have to sign in
  first. The link used to open the front page, because the browser leaves the session cookie out of such a visit.
- Two people who sign in or save at the same moment no longer get an error page on SQLite (*database is locked*): the
  other one waits for its turn.

## [0.11.2] - 2026-12-25

### Changed

- The new apps of JSP-IT Business Suite are shown by their names, JSP-StaffManager and JSP-Timesheet, and not by their
  ids.
- Updated Vite to 8.4.4 (the build tool).

## [0.11.1] - 2026-12-25

### Security

- Updated Laravel to 13.47.0, Symfony from 8.2 to 7.4.27, Guzzle to 8.8.1 and league/commonmark to 2.11.4, which fix known
  vulnerabilities, some of them rated high (the release notes name them). No visible changes.

### Changed

- The README screenshots are retaken and also come in Finnish (`docs/screenshots/fi/`).

## [0.11.0] - 2026-12-13

### Added

- `GET /api/suite/cashflow?from=&to=`: the payments of the contracts' values for the cash flow forecast of Cashflow
  Planner in JSP-IT Business Suite, one item per payment (`contract:<id>:<date>`, stable), with the person's own
  permissions and the confidentiality rules. A value is paid on the start date and then every month, quarter or year
  on the same day; the payments stop at the contract's end (end date, end after notice, archiving), and an
  automatically renewing or indefinite contract without notice runs to the end of the range. A draft made from another
  suite app is included with the status `draft` (the app it came from leaves its own record out), and keeps its ids
  when activated; other drafts, values in another currency and contracts without a value period are left out. `to` at most 731 days after `from`, at most 2,000
  items; errors follow the JSP-IT interoperability standard (400 `invalid_range`).
- A contract's value is a **cost** (we pay) or **income** (we are paid), and has an optional **VAT rate**: the value
  is entered without VAT and the cash flow adds the VAT. Both are on the contract form and page, in the CSV export and
  in the suite export and import. Existing contracts are costs with the VAT not known; so are the contracts of an
  export made by an earlier version.
- **Quarterly** value period, also for contract drafts from other apps.
- New optional setting `APP_CURRENCY` (default `EUR`): the organisation's own currency, the default currency of a new
  contract's value and the currency of the cash flow.
- The sample and demo data have a customer's quarterly maintenance agreement as income, and VAT rates.

### Changed

- A contract draft made by another app, such as from an accepted quotation, is income.

## [0.10.0] - 2026-12-13

### Added

- **Add a document to Document Expiry Tracker**: with `SUITE_DOCUMENTS_URL` and single sign-on, people who may change
  a contract add the insurance certificate, licence or permit that it requires to Document Expiry Tracker, in a
  category of their choice, with its number, holder (the partner by default) and expiry date. The document gets the
  contract's owner as the responsible person and a link back to the contract. The calls use the person's own access
  token; sending the form again gives the same document (`Idempotency-Key`). A confidential contract warns that its
  title is seen in the other app.
- **Documents to keep valid** on the contract's page: each document with a link to it and its status there (valid,
  expires soon, expired, does not expire or archived), the expiry date and the latest renewal, asked when someone who
  may change the contract opens its page, at most once a minute for each document. A document whose expiry date has
  passed since is shown as expired. **Remove** takes a document off the contract; it stays in Document Expiry
  Tracker.
- When Document Expiry Tracker is down, does not accept the person or the details, or the category is gone, the form
  says so and keeps what was typed. Without `SUITE_DOCUMENTS_URL` or single sign-on nothing changes.
- The suite export and import keep the documents (`trackedDocuments`) with their idempotency keys and rewrite their
  links; the demo data has the club room renovation draft's liability insurance certificate.

## [0.9.0] - 2026-12-13

### Added

- **Send as a task**: with `SUITE_TASK_URLS` and single sign-on, people who may change a contract send its notice
  deadline, renewal decision, contract end or review date as a task to another JSP-IT Business Suite app, such as a
  new one-off checklist in Business Checklists or an onboarding in Employee Onboarding. The task gets the contract's
  title, the deadline as its due date, the contract's owner as the responsible person and a link back to the
  contract. The calls use the person's own access token; sending again to the same app gives the same task
  (`Idempotency-Key`). A confidential contract warns that its title is seen in the other app.
- The deadline shows **Sent as a task to <app>: <title>** with a link to the task and its status there (not done
  yet, done with the date, or cancelled), asked when someone who may change the contract opens its page, at most once
  a minute for each task and only until it is done or cancelled. When a review date's task is done, the review is
  done: the review date is removed from the contract, once, if it has not been changed since. The other deadlines
  only show the status, as their outcome (notice given or not, renewed or not) is recorded here.
- When the other app is down, does not accept the person or the chosen place is gone, the form says so and nothing is
  lost. Without `SUITE_TASK_URLS` or single sign-on nothing changes.
- The suite export and import keep the deadlines sent as tasks (`deadlineTasks`) and rewrite their links; the demo
  data has the office lease's notice deadline sent to Business Checklists.

## [0.8.0] - 2026-12-13

### Added

- `GET /api/suite/notifications?since=`: the person's deadline reminders for the bell of the JSP-IT Business Suite
  dashboard. They are the reminders that the emails send (notice deadlines, renewal decisions, contract ends and
  review dates, on the contract's reminder days, to the owner, or to the administrators for a contract without an
  active owner or other addresses), but they do not depend on email: a reminder is there from the start of the day
  its step is reached, also when the email failed or email reminders are off. Each later step makes it unread again,
  and a deadline that has passed while it still needs attention gets a notification of its own. Four kinds, so each
  can be turned off in the dashboard. Errors follow the JSP-IT interoperability standard.
- **Suite bar**: with single sign-on and `SUITE_URL`, the header shows the suite's bell with the number of unread
  notifications next to the link back to the dashboard, and the suite administrators' messages as banners under the
  header, with **Read more** and **Dismiss**. The page loads it after it has appeared from `GET /suite-bar`, which asks
  the dashboard with the person's own access token (3 seconds at most, kept for a minute), and refreshes the count
  every five minutes. Nothing shows when the dashboard is down, slow or answers something unexpected.
- New optional setting `SUITE_INTERNAL_URL`: the dashboard's address for calls from the server, for example
  `http://portal:8080` in the suite's Compose network. Without it `SUITE_URL` is used.

## [0.7.0] - 2026-12-12

### Added

- **Find in another app** on the new partner form: with `SUITE_DIRECTORY_URL` set to Quotation Calculator's
  internal address, a search finds its customers with the person's own access token, and **Use these details**
  fills in the form. The partner keeps a link to the customer there, shown as **Copied from** on its page. When the
  other app is down, does not accept the person or has no directory, the form says so and works as before.
- `GET /api/suite/directory?q=&limit=`: the partners (name, business ID, contact person, email, phone, address and
  the page's address) for another JSP-IT Business Suite app to fill in its own form, for every role. Errors follow
  the JSP-IT interoperability standard.
- Single sign-on keeps the person's access and refresh tokens in the encrypted server-side session for calls to other
  suite apps, and refreshes the access token when it is about to expire.
- The suite export and import keep where a partner was copied from, and the import rewrites its link with the other
  suite addresses.

## [0.6.0] - 2026-12-12

### Added

- `POST /api/suite/contract-drafts`: another JSP-IT Business Suite app, for example Quotation Calculator with an
  accepted quotation, makes a contract draft with the person's own access token (the `admin` or `editor` role). The
  customer becomes the partner, and an existing partner with the same business ID or name is used. The answer gives
  the draft's id and address. Idempotent with an `Idempotency-Key`; errors follow the JSP-IT interoperability
  standard.
- Contract status **Draft**: a draft has no deadlines, sends no reminders and is not counted as an active contract.
  Its page asks to check the terms and has **Activate**; the dashboard tells how many drafts are waiting, and the
  contract list can show only drafts.
- A contract made in another suite app shows where it came from, with a link to the record there.
- The demo data has a draft made from a quotation. The suite export and import keep where a contract came from, and
  the import rewrites its link with the other suite addresses.

### Security

- Updated laravel/framework to 13.46.0 and guzzlehttp/guzzle to 8.7.0 for their security fixes.

## [0.5.1] - 2026-12-08

### Added

- Dark theme: follows the device's light or dark setting. Printed pages and emails stay light.

## [0.5.0] - 2026-12-08

### Added

- `GET /api/suite/export`: all of the organisation's data (settings, categories, partners, contracts, document
  references, the reminder history and the people) as one document, for moving to another JSP-IT Business Suite
  installation. Demo data, passwords, sessions and single sign-on subjects are left out.
- `GET` and `POST /api/suite/import`: whether the application is empty, and importing an export into an empty
  application in one transaction, with the original ids. Demo data is removed first; people are matched by email
  address or created without a password; links to other suite apps can be rewritten. Nothing is sent, and reminders
  that were sent before the move are not sent again.

## [0.4.2] - 2026-12-08

### Changed

- Clearer Finnish in the JSP-IT Business Suite dashboard's feed: an added contract says "Lisäsi Maija Virtanen" instead of "Lisääjä: Maija Virtanen".

## [0.4.1] - 2026-12-08

### Changed

- The suite is now called JSP-IT Business Suite: in the sign-in texts, the link back to the suite and the documentation.

## [0.4.0] - 2026-12-08

### Added

- `GET /api/suite/agenda`: the feed's deadline items for a range of days, for the JSP Business Suite calendars.
- `GET`, `POST`, `DELETE /api/suite/demo`: marked demo data that suite administrators add and remove again.

### Changed

- The ids of the feed's deadline items include the date (`deadline:<contract>:<kind>:<date>`), so that they are the
  same in the feed and the agenda and unique over a range of days.
- Password sign-in and single sign-on never sign in or link a demo user.
- Reminders are never sent for demo contracts or to demo users and `.invalid` addresses; a real contract owned by a
  demo user sends its reminders to the administrators.

## [0.3.0] - 2026-12-07

### Added

- `GET /api/suite/feed`: the day's items and today's activity for the JSP Business Suite dashboard feed.
- The feed shows the notice, renewal decision, end and review deadlines of the day of the contracts the person can
  see, their own contracts first, and the contracts the person can see that were added during the day.

## [0.2.1] - 2026-12-06

### Changed

- With single sign-on on and password sign-in off (`AUTH_LOCAL_LOGIN=false`), the sign-in page goes straight to
  single sign-on, so a person already signed in to JSP Business Suite gets in without a click. The page stays, with
  its button, when it shows a message, after signing out (now with a "You have been signed out." notice) and if it
  sent the browser to single sign-on less than a minute ago.

## [0.2.0] - 2026-12-06

Single sign-on and JSP Business Suite integration.

### Added

- Single sign-on with any OpenID Connect provider (`OIDC_ISSUER`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET`): the
  authorization code flow with PKCE, a single sign-on button on the sign-in page and sign-out at the provider. People
  are linked to users by the provider's subject or by a verified email address, or created at their first
  sign-in, and get their role (`viewer`, `editor` or `admin`) from the provider's client roles.
- `AUTH_LOCAL_LOGIN=false` for single sign-on only: no password sign-in, password changes, first-run setup or adding
  users in the application.
- `GET /api/suite/summary` for the JSP Business Suite dashboard: overdue deadlines, notice periods ending within 30
  days, deadlines within 30 days and active contracts, with the person's own permissions.
- `SUITE_URL` shows a link back to the suite dashboard.
- Container images for `linux/amd64` and `linux/arm64` on GitHub Container Registry
  (`ghcr.io/jsp-it/contract-reminder`).

### Changed

- The users table gets a column for the single sign-on subject, and the password of users created by single
  sign-on is empty (migration applied automatically).
- The Docker image builds its front-end assets and PHP dependencies on the build machine's platform.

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

[Unreleased]: https://github.com/JSP-IT/contract-reminder/compare/v0.14.0...HEAD
[0.14.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.13.1...v0.14.0
[0.13.1]: https://github.com/JSP-IT/contract-reminder/compare/v0.13.0...v0.13.1
[0.13.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.12.0...v0.13.0
[0.12.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.11.3...v0.12.0
[0.11.3]: https://github.com/JSP-IT/contract-reminder/compare/v0.11.2...v0.11.3
[0.11.2]: https://github.com/JSP-IT/contract-reminder/compare/v0.11.1...v0.11.2
[0.11.1]: https://github.com/JSP-IT/contract-reminder/compare/v0.11.0...v0.11.1
[0.11.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.10.0...v0.11.0
[0.10.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.9.0...v0.10.0
[0.9.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.8.0...v0.9.0
[0.8.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.5.1...v0.6.0
[0.5.1]: https://github.com/JSP-IT/contract-reminder/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.4.2...v0.5.0
[0.4.2]: https://github.com/JSP-IT/contract-reminder/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/JSP-IT/contract-reminder/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/JSP-IT/contract-reminder/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/JSP-IT/contract-reminder/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/JSP-IT/contract-reminder/releases/tag/v0.1.0
