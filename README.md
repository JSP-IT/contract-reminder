# Contract Reminder

[![CI](https://github.com/JSP-IT/contract-reminder/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/JSP-IT/contract-reminder/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/JSP-IT/contract-reminder)](https://github.com/JSP-IT/contract-reminder/releases)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777bb4)
![Laravel 13](https://img.shields.io/badge/Laravel-13-ff2d20)
![SQLite or PostgreSQL](https://img.shields.io/badge/SQLite%20or%20PostgreSQL-003b57)

> **Part of [Business Suite](https://github.com/JSP-IT/jsp-business-suite)**: JSP-IT business apps as one self-hosted suite, with single sign-on, a shared dashboard and one Docker Compose setup. Contract Reminder also works on its own, as described below.

A self-hosted **contract deadline and renewal tracker** for small and medium-sized businesses. Record your
contracts with their partners, terms, renewal rules and notice periods, and Contract Reminder works out the
**notice deadlines, renewal dates and expiry dates**, shows them on a **dashboard, deadline list and calendar**,
and sends **email reminders** before each deadline, so that no lease, subscription or service contract renews
or lapses by accident. Finnish and English. In Finnish the app is called *Sopimusmuistuttaja*.

Runs on your own server with SQLite (or PostgreSQL). No paid services or telemetry, and no external APIs are needed.

![Dashboard with overdue and upcoming deadlines and the automatic renewals of the next 90 days](docs/screenshots/dashboard.png)

> **Status: v0.14.0.** Invoice drafts of a contract's payments can be made in Invoicing. Partners can be linked to the customers of several apps, and the forecast counts a contract and its quotation once. The contracts' recurring payments, costs and income, go to the cash flow forecast of Cashflow Planner in the Business Suite. See the [changelog](CHANGELOG.md).

> **Not legal advice.** The dates are calculated from the terms you enter. Always check the contract itself for
> the exact notice terms and how notice must be given.

## Contents

- [Features](#features)
- [Screenshots](#screenshots)
- [Quick start](#quick-start)
- [Usage](#usage)
- [Operating Modes and Deployment Options](#operating-modes-and-deployment-options)
- [Integrations with other JSP-IT applications](#integrations-with-other-jsp-it-applications)
- [How deadlines are calculated](#how-deadlines-are-calculated)
- [Email reminders](#email-reminders)
- [Configuration](#configuration)
- [Roles and permissions](#roles-and-permissions)
- [Single sign-on and Business Suite](#single-sign-on-and-business-suite)
- [Architecture](#architecture)
- [Security](#security)
- [Backup and restore](#backup-and-restore)
- [Development](#development)
- [License](#license)

## Features

- **Contracts**: title, reference, partner, category, owner, start and end dates, value (amount without VAT, currency,
  one-time, monthly, quarterly or annual, cost or income, VAT rate), notes and a **confidential** flag. Create, edit,
  record notice, renew, mark as ended, archive, restore and delete.
- **Four renewal types**: fixed term, **renews automatically** for a renewal period (for example 12 months) unless
  notice is given, **renewal by decision**, and **indefinite** (valid until notice is given).
- **Notice periods** in days, weeks or months, and an optional **review date** of your own (for example to compare
  prices before a renewal).
- **Deadlines calculated for you**: the notice deadline of the current term, the next renewal date, the renewal
  decision deadline and the expiry date. Automatic renewals roll forward by themselves; overdue deadlines stay
  visible until you act on them.
- **Dashboard** with overdue deadlines, deadlines due within 14 and 30 days, the automatic renewals of the next 90
  days and a warning if the reminder task has not run.
- **Colour-coded urgency** everywhere: overdue (red), today, soon (within 14 days), upcoming (within 30 days) and
  later. The colour is always paired with a symbol and text, so it does not rely on colour alone.
- **Deadline list** (30, 90 or 365 days, by type, only mine) and a **monthly calendar** with previous and next
  month navigation and the month's deadlines as a list. Future renewals are projected from the current terms.
- **Email reminders** before each deadline, by default 90, 30, 14, 7 and 1 days before, configurable globally and
  per contract (or off). Reminders go to the contract owner and any additional addresses; each reminder is sent
  **at most once**, and missed days are caught up. Optional: without SMTP settings, reminders are written to the
  log.
- **Partners** with business ID, contact person, email, phone, website and address, and their contracts. In the
  suite, a new partner can be filled in from a customer of Quotation Calculator, with a link back to it.
- **Search and filters** (title, reference, partner, notes; Finnish letters are matched case-insensitively), sorting
  and **CSV export** of the filtered list for Excel or LibreOffice (semicolons and decimal commas in Finnish).
- **Document references**: links or paths to where the signed contract is stored (a document management system or
  a shared drive). Files are not uploaded to the application.
- **Users and roles**: viewer, editor and administrator. Categories, users and settings are managed in the browser.
- **Single sign-on** (optional) with Keycloak, Microsoft Entra ID or any other OpenID Connect provider, and a summary,
  the day's deadlines, an agenda, removable demo data, contract drafts from accepted quotations, partners shared
  with Quotation Calculator's customers, deadlines sent as tasks to Business Checklists or Employee Onboarding with
  their status shown back, documents the contract requires tracked in Document Expiry Tracker with their expiry
  status shown back, deadline reminders in the suite's bell, the suite's notification count and
  administrators' messages in the header, the contracts' payments in Cashflow Planner's forecast and as invoice drafts in
  Invoicing, and moving all data to another installation for the
  [Business Suite](https://github.com/JSP-IT/jsp-business-suite).
- **Finnish and English** user interface and emails; each user chooses their language.
- **Dark theme**: follows the device's light or dark setting. Printed pages and emails stay light.
- **Self-hosted**: one Docker image (web application and scheduler), SQLite by default, PostgreSQL supported.
- **Isolated mode** for closed networks: one setting stops every outbound connection (from version 0.12.0).

## Screenshots

| | |
| --- | --- |
| ![Contract list with filters, next deadlines and urgency](docs/screenshots/contracts.png) | ![Contract page with calculated deadlines, actions, reminders and documents](docs/screenshots/contract.png) |
| **Contracts**: filters, next deadline and status | **Contract**: deadlines, actions and reminder history |
| ![Deadline list for the next 90 days](docs/screenshots/deadlines.png) | ![Monthly calendar with colour-coded deadlines](docs/screenshots/calendar.png) |
| **Deadlines**: everything due in the chosen period | **Calendar**: month view and list |
| ![Contract form](docs/screenshots/contract-form.png) | ![Settings with reminder days and email status](docs/screenshots/settings.png) |
| **New contract**: terms, reminders and documents | **Settings**: default reminder days and email status |
| ![Finnish dashboard](docs/screenshots/dashboard-fi.png) | ![Finnish calendar](docs/screenshots/calendar-fi.png) |
| **Yleiskatsaus**: the dashboard in Finnish | **Kalenteri**: the calendar in Finnish |
| ![Contract page in the dark theme](docs/screenshots/contract-dark.png) | ![Contract form in the dark theme](docs/screenshots/contract-form-dark.png) |
| **Contract** in the dark theme | **New contract** in the dark theme |
| ![The quarters of a maintenance agreement, each with its amount, to choose for an invoice draft](docs/screenshots/invoice-payments.png) | |
| **Payments to invoice**: an invoice draft in Invoicing for the months, quarters or years you choose | |

## Quick start

### Docker (recommended)

Requirements: Docker with Compose.

```bash
git clone https://github.com/JSP-IT/contract-reminder.git
cd contract-reminder
docker compose up -d
```

Open <http://localhost:8080>. On the first visit you create the administrator account. The `app` service serves
the application; the `scheduler` service sends the reminders every day. The database and the generated
application key are kept in the `data` volume.

Settings are passed as environment variables, for example in a `.env` file next to `compose.yaml` (see
[Configuration](#configuration)):

```dotenv
APP_URL=https://contracts.example.com
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_USERNAME=reminders@example.com
MAIL_PASSWORD=change-me
MAIL_FROM_ADDRESS=reminders@example.com
```

Use another host port with `HTTP_PORT=8090 docker compose up -d`. Put the application behind a reverse proxy that
terminates HTTPS when it is reachable from other machines, and set `TRUSTED_PROXIES` to the proxy's address.

Ready-made images for `linux/amd64` and `linux/arm64` are published with each release as
`ghcr.io/jsp-it/contract-reminder:<version>` (for example `0.14.0`, or `0.14` for the latest 0.14 release).

### Sample data

To try the application with fictional data, start it with `SEED_DEMO_DATA=true`:

```bash
SEED_DEMO_DATA=true docker compose up -d
```

This adds three users, five categories, ten partners and thirteen contracts whose dates are relative to today, so
the dashboard always shows overdue, current and upcoming deadlines. The data is written in the language of
`APP_LOCALE` (Finnish by default). Sign in with:

| Email | Role | Password |
| --- | --- | --- |
| `admin@example.com` | Administrator | `demo-password` |
| `editor@example.com` | Editor | `demo-password` |
| `viewer@example.com` | Viewer | `demo-password` |

Demo data is added only to an empty database (no contracts). Do not use it in production; to start over, run
`docker compose down -v`, which **deletes all data**. In [Business Suite](#single-sign-on-and-business-suite),
an administrator can instead add marked demo data next to real data and remove it again from the suite.

### From a release

Requirements: PHP 8.4 or 8.5 with the `intl`, `pdo_sqlite` (or `pdo_pgsql`) and `mbstring` extensions, and a web
server that runs PHP (Apache, nginx with PHP-FPM, Caddy).

1. Download `contract-reminder-v0.14.0.tar.gz` (or `.zip`) from the [releases](https://github.com/JSP-IT/contract-reminder/releases)
   and check it against `SHA256SUMS`. The archive contains the PHP dependencies and the built assets.
2. Extract it and prepare the application:

   ```bash
   cd contract-reminder-v0.14.0
   cp .env.example .env            # then edit APP_URL, APP_ENV=production, APP_DEBUG=false, mail settings
   php artisan key:generate
   touch database/database.sqlite
   php artisan migrate --force
   php artisan optimize
   ```

3. Point the web server's document root to the `public` folder. The web server user needs write access to
   `storage`, `bootstrap/cache` and the database file.
4. Set up the [scheduler](#scheduler) so that the reminders are sent.

### From source

Requirements: PHP 8.4+, Composer and Node.js 24.

```bash
composer install
npm ci && npm run build
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed         # --seed adds the sample data
php artisan serve                  # http://localhost:8000
php artisan schedule:work          # in another terminal: sends the reminders
```

## Usage

1. **Settings** (administrator): organisation name, default reminder days and whether email reminders are sent.
   **Send a test email to me** checks the mail settings.
2. **Categories** and **Users** (administrator): add categories (for example leases, IT, insurance) and the people
   who use the application.
3. **Partners**: add suppliers and customers, or add them from the contract form. In the suite, **Find in another
   app** on the new partner form fills in the details of a customer of Quotation Calculator.
4. **Contracts → New contract**: enter the terms as written in the contract. Choose the renewal type, the start
   and end dates, the renewal period and the notice period. The calculated deadlines appear on the contract page.
5. **Act on deadlines** from the contract page:
   - **Record notice** when you have given notice. The contract then ends at the end of the right term, and the
     reminders change from the notice deadline to the end date.
   - **Renew** a fixed-term contract or one renewed by decision with a new end date.
   - **Mark as ended**, **Reopen** (for example if notice was withdrawn) or **Archive** contracts you no longer
     need to see.
   - **Activate** a draft made in another suite app (for example from an accepted quotation) after checking its
     terms. A draft has no deadlines until then.
6. Follow the **Dashboard**, **Deadlines** and **Calendar**, and use **Export CSV** on the contract list for
   reporting.

## Operating Modes and Deployment Options

Contract Reminder works on its own, without Business Suite or any other service: one server with its own database
and accounts, and a browser for everyone. That is the default.

| Mode | Support | In this app |
| --- | --- | --- |
| Standalone | Supported | The default: accounts and passwords of its own, and an SQLite database on the same server. |
| Server | Supported | Always a server: Docker Compose, the ready-made image, or a web server with PHP. PostgreSQL if you want it. |
| Local | Not supported | The contracts are shared and stay on the server, never only in one browser. For one person, run the server on your own computer. |
| Offline | Not supported | The pages need a connection to the application's server. The internet is not needed. |
| Isolated | Supported **from version 0.12.0** | `ISOLATED_MODE=true` stops every outbound connection, email included. See [Isolated mode](#isolated-mode). |
| Headless | Not supported | Contracts are kept up in the browser. The [reminder command](#scheduler) is a part of the server. |
| Suite-integrated | Supported | Single sign-on, the dashboard's figures and notifications, and the [integrations](#integrations-with-other-jsp-it-applications) below. |

| | |
| --- | --- |
| Needs a server | Yes, one of your own. A computer in the office network is enough. |
| Internet | Not needed by the application. Email needs a mail server and single sign-on its provider; both can be in your own network. |
| Local network | From the browsers to the server, and from the server to PostgreSQL if you use it |
| Sign-in | Own accounts with passwords; [single sign-on](#single-sign-on-and-business-suite) next to them or instead of them |
| Where the data is | In the database on your server. Signed contracts are only linked, never uploaded. |
| Data this app owns | Contracts and drafts, their deadlines, partners, categories, the reminder history and its own users |
| Synchronization | None. A task, a document or an invoice draft is sent once, and its status is read from the other app. |
| Backup and restore | See [Backup and restore](#backup-and-restore) |

### Isolated mode

*From version 0.12.0.* `ISOLATED_MODE=true` stops every outbound connection of the application, whatever the other
settings say. Single sign-on, the suite features and all email are off, and people sign in with passwords. The connection
to the application's own database is not affected.

With Docker Compose, add the line to `.env` and run `docker compose up -d`. In an installation from a release, add it to
`.env` and run `php artisan optimize`. Then check the log:

```bash
docker compose logs app | grep -i isolated
```

- **You see that it is on**: the log names the settings that are ignored, without their values. Administrators have a
  badge in the header and the same list in **Settings**. A value that is neither `true` nor `false` stops the start.
- **Nobody has a password?** When everyone has used single sign-on, the sign-in page has a link for setting an
  administrator's password. As there is data already, it asks for a code. Opening the page writes the code to the log of
  the server: `docker compose logs app | grep code`. It works for an hour.
- **Reminders**: no email is sent. The deadlines are in the dashboard, the deadline list and the calendar as usual. After
  the mode is turned off, the reminders that became due meanwhile are **not** sent late; the next ones are sent as usual.
- **Links stay**: a contract still shows its quotation, tasks and documents as they were last known. Opening a link is
  done by your browser, not by the application.

### When something is not available

- **The application's server or database**: the pages do not work until it answers. A form that is not saved is lost if
  the page is closed.
- **The internet**: no effect, unless your mail server or single sign-on provider is there.
- **The mail server**: a failed reminder is tried again on the next runs, up to three times. The dashboard and the
  calendar show the deadline in any case.
- **The scheduler**: no reminders are sent. The dashboard warns about it after 36 hours, and the next run catches up.
- **The single sign-on provider**: signing in through it is not possible. People who are signed in go on, and passwords
  work if they are on.
- **Another application or the dashboard**: see [Integrations](#integrations-with-other-jsp-it-applications).

### Examples

- **A small office on its own**: `docker compose up -d` as in [Quick start](#quick-start), and the `MAIL_*` settings for
  the reminders. Without them the reminders are only written to the log, and the deadlines are followed on the dashboard.
- **In the suite**: the suite's Compose file sets `OIDC_ISSUER`, `SUITE_URL` and the addresses of the other apps. An
  accepted quotation then becomes a contract draft with one button.
- **In a closed network**: build the image where there is internet, carry it in as a file and start it with
  `ISOLATED_MODE=true` in `.env`. Look at the dashboard regularly, as no email reminds you.

  ```bash
  docker compose build && docker save -o contract-reminder.tar contract-reminder:local   # with internet
  docker load -i contract-reminder.tar && docker compose up -d --no-build                # in the closed network
  ```

**Limitations**: no offline use, no uploading of files, and no email in isolated mode. How the modes work in the whole
suite: [operating modes](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/operating-modes.md).

## Integrations with other JSP-IT applications

Every integration is optional and needs single sign-on. Without the settings nothing is shown and nothing is sent.

| Application | Integration | Data exchanged | Requirements |
| --- | --- | --- | --- |
| Quotation Calculator | [Contract draft](#single-sign-on-and-business-suite), to this app | An accepted quotation: title, number, customer, dates, value and a link | `SUITE_CONTRACT_URL` in Quotation Calculator |
| Quotation Calculator | [Partner details](#partners-from-other-apps), both ways | Name, business ID, contact person, email, phone and address, copied once | `SUITE_DIRECTORY_URL` in the app that searches |
| [Customer Management](https://github.com/JSP-IT/customer-management) | [Partner details](#partners-from-other-apps), to this app | Name, business ID, contact person, email, phone and address, copied once, with the customer's id and a link | `SUITE_DIRECTORY_URL` |
| [Customer Management](https://github.com/JSP-IT/customer-management) | [The customer's contracts](#single-sign-on-and-business-suite), from this app | Title, status, start date and a link of the contracts that the person may see | Customer Management's setting `SUITE_CUSTOMER_RECORDS_URLS` |
| Timesheet | Partner details, from this app | A partner's name, business ID and a link, for a project's customer | Timesheet's `SUITE_DIRECTORY_URL` set to this app |
| Business Checklists, Employee Onboarding | [Deadline as a task](#deadlines-as-tasks-in-other-apps), from this app; its status back | Title, partner, due date, responsible person and a link; back: open, done or cancelled | `SUITE_TASK_URLS` |
| Document Expiry Tracker | [Document to keep valid](#documents-in-document-expiry-tracker), from this app; its status back | Name, category, number, holder, expiry date, responsible person and a link; back: the expiry date and status | `SUITE_DOCUMENTS_URL` |
| [Invoicing](https://github.com/JSP-IT/invoicing) | [Invoice draft of the payments](#invoice-drafts-in-invoicing), from this app; what is invoiced back | The partner as the customer, the chosen payments with their periods, sums and VAT rate, and a link; back: the invoice's number, title and status | `SUITE_INVOICE_DRAFT_URL` |
| Cashflow Planner | [Expected payments](#payments-in-cashflow-planner), from this app | The contracts' payments: date, amount, VAT, partner, a link and the quotation that the contract was made from | `SUITE_CASHFLOW_URLS` in Cashflow Planner (server mode) |
| Business Calendar, Meeting Minutes | Agenda, from this app | The contracts' deadlines: title, day and a link | `SUITE_AGENDA_URLS` in those apps |
| Business Suite | Dashboard, from this app | Figures, today's deadlines and reminders for the bell | This app in the suite |
| Business Suite | [Bell and messages](#notifications-and-messages-in-the-suite), to this app | The number of unread notifications and the administrators' messages | `SUITE_URL` |
| Business Suite | Example data, export and import, both ways | Removable example records; all data as one JSON file for moving to another server | The `admin` role |
| Excel, LibreOffice | File, from this app | The filtered contract list as CSV | None: works in every mode |

**From a sale to a contract**: a customer accepts a renovation in Quotation Calculator. One button makes the draft here,
with the customer and the sum. Someone checks the terms and selects **Activate**, and the reminders begin.

**A lease that must be decided on**: the notice deadline is sent to Business Checklists as a task for the office manager.
When it is ticked off there, the contract's page shows it as done. Recording the notice is still done here.

**A subcontractor's insurance**: the certificate is added from the contract to Document Expiry Tracker, which reminds
about it. The contract shows when it is about to expire.

**A maintenance contract every month**: the contract brings 400 euros a month. At the end of February someone chooses
February on the contract's page, and a draft is in Invoicing to be checked and issued. The page then shows the invoice
beside February, so nobody invoices the same month again.

**The rent in the forecast**: the lease's monthly payments are in Cashflow Planner's forecast without typing them again.

- **Configuration**: the suite's Compose file sets everything for you. Elsewhere, see the `OIDC_*` and `SUITE_*` settings
  in [Configuration](#configuration).
- **Sign-in and roles**: every call has the signed-in person's own access token, so each app gives only what that person
  may see and do there. After a password sign-in the calls to other apps are not possible.
- **Who owns the data**: contracts and partners belong here, and a task or a document to the app that received it. Partner
  details are copied once, and later changes stay in the app where they are made.
- **When the other app is away**: the form says so after at most 5 seconds and keeps what was typed, and the contract
  shows the last known status. Without the dashboard only the bell and the messages are missing.
- **Sending twice** does not make two tasks, documents or invoice drafts.
- **In isolated mode** the integrations are off, and this app does not answer the other apps either. The CSV file works.

How the apps of the suite work together:
[app connections](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/app-connections.md).

## How deadlines are calculated

The short version (details and examples in [docs/deadlines.md](docs/deadlines.md)):

| Renewal type | Deadlines |
| --- | --- |
| Fixed term | **Expires** on the end date. |
| Renews automatically | **Notice deadline** = end of the current term minus the notice period; **Renews** on the day after the term ends. When a term passes, the next one starts automatically. |
| Renewal by decision | **Renewal decision** = end date minus the notice period; **Expires** on the end date. |
| Indefinite | No deadlines until notice is given; then **Expires** when the notice period has passed. |

- Each automatic renewal lasts the renewal period: a term that ends on 31 December 2026 renews with a 12-month
  period until 31 December 2027. Month arithmetic never overflows: one month before 31 March is 28 (or 29)
  February.
- **Late notice**: notice given after the notice deadline ends the contract at the end of the following term.
- The optional **review date** is listed as its own deadline.
- **Urgency**: overdue (the date has passed), today, soon (within 14 days), upcoming (within 30 days), later.
- All dates are calendar dates in the application's time zone (`APP_TIMEZONE`, Europe/Helsinki by default).

## Email reminders

### Scheduler

Reminders are sent by the `reminders:send` command, which the Laravel scheduler runs once a day at
`REMINDER_TIME` (07:00 by default). With Docker Compose the `scheduler` service does this. Elsewhere, add one cron
entry for the web server user:

```cron
* * * * * cd /path/to/contract-reminder && php artisan schedule:run >> /dev/null 2>&1
```

or keep `php artisan schedule:work` running as a service (for example a systemd unit). The dashboard shows a
warning if the reminders have not run for 36 hours. You can also run the command by hand:

```bash
php artisan reminders:send --dry-run   # shows what would be sent, sends nothing
php artisan reminders:send
```

### Which reminders are sent

- For every deadline except a renewal date, a reminder is sent on each **reminder day** (by default 90, 30, 14, 7
  and 1 days before). A contract can use the default days, its own days or no reminders.
- **No duplicates**: each delivery (contract, deadline, date, reminder day, recipient) is recorded before the email
  is sent, under a unique key, so a reminder is sent at most once, even if the command runs several times or two
  runs overlap.
- **Catching up**: if the scheduler was not running on a reminder day, the next run sends the most recent missed
  reminder (not every missed one). Nothing is sent after the deadline; overdue deadlines are shown on the
  dashboard instead.
- **Failures** are retried on the next runs, up to three attempts. The contract page shows the reminder history.
- **Recipients**: the contract owner (if active and they have not turned reminders off in **My account**) and the
  contract's additional addresses. A contract with neither goes to the active administrators. Each user receives
  reminders in their own language.
- Turning **Send email reminders** off in the settings pauses all reminders. In [isolated mode](#isolated-mode) none are
  sent.

### SMTP configuration

Mail settings are environment variables, so passwords are never stored in the database:

| Variable | Example | Notes |
| --- | --- | --- |
| `MAIL_MAILER` | `smtp` | `log` (default) only writes the messages to the log. |
| `MAIL_HOST` | `smtp.example.com` | |
| `MAIL_PORT` | `587` | `587` for STARTTLS, `465` for implicit TLS. |
| `MAIL_SCHEME` | *(empty)* or `smtps` | Use `smtps` with port 465. |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | | Your SMTP account. |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `reminders@example.com` | Sender of the reminders. |

Set `APP_URL` to the address users open, because the reminders link to the contract. After changing the settings,
use **Settings → Send a test email to me**.

## Configuration

All settings are environment variables (or `.env` lines). The most important ones:

| Variable | Default | Description |
| --- | --- | --- |
| `APP_URL` | `http://localhost:8080` | Public address, used in reminder links. |
| `APP_KEY` | generated | Encryption key. In Docker it is generated once and kept in `/data/app_key`; set it yourself to manage it elsewhere. |
| `APP_LOCALE` | `fi` | Default language (`fi` or `en`) for new users, the sign-in page and the sample data. |
| `APP_TIMEZONE` | `Europe/Helsinki` | Time zone of the deadlines and the reminder time. |
| `APP_CURRENCY` | `EUR` | The organisation's own currency (ISO 4217): the default currency of a new contract's value and the currency of the [cash flow](#payments-in-cashflow-planner) that the suite reads. |
| `REMINDER_TIME` | `07:00` | Daily time of the reminder run. |
| `DB_CONNECTION` | `sqlite` | `sqlite` or `pgsql` (with `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). |
| `DB_DATABASE` | `/data/database.sqlite` (Docker) | SQLite file or PostgreSQL database name. |
| `SESSION_LIFETIME` | `120` | Minutes of inactivity before signing out. |
| `SESSION_SECURE_COOKIE` | `false` | Set to `true` behind HTTPS. |
| `TRUSTED_PROXIES` | *(none)* | Reverse proxy addresses (comma-separated, or `*`). Without it everybody behind the proxy shares one address in the sign-in limits. |
| `SEED_DEMO_DATA` | `false` | Docker: add the sample data to an empty database at start-up. |
| `RUN_MIGRATIONS` | `true` | Docker: run database migrations at start-up. |
| `HTTP_PORT` | `8080` | Compose: host port of the application. |
| `ISOLATED_MODE` | `false` | From version 0.12.0: `true` stops every outbound connection, whatever the other settings say. See [Isolated mode](#isolated-mode). |
| `OIDC_ISSUER` | *(none)* | Single sign-on provider, for example `https://auth.example.com/realms/jsp-suite`. Turns single sign-on on; the redirect addresses are built from `APP_URL`. See [Single sign-on](#single-sign-on-and-business-suite). |
| `OIDC_CLIENT_ID` | `contract-reminder` | The application's client id at the provider. |
| `OIDC_CLIENT_SECRET` | *(none)* | The client secret (or `OIDC_CLIENT_SECRET_FILE` with the path of a file that holds it). |
| `OIDC_PROVIDER_NAME` | *(none)* | Name on the sign-in button, for example `Business Suite`. |
| `AUTH_LOCAL_LOGIN` | `true` | `false` turns off password sign-in, first-run setup and user and password management when single sign-on is on. |
| `SUITE_URL` | *(none)* | Address of the Business Suite dashboard, linked from the header. With single sign-on it also turns on the [suite bar](#notifications-and-messages-in-the-suite). |
| `SUITE_INTERNAL_URL` | *(none)* | Address of the suite dashboard for calls from this server, for example `http://portal:8080` inside the suite's Compose network. Empty uses `SUITE_URL`. |
| `SUITE_DIRECTORY_URL` | *(none)* | Internal addresses of the suite apps whose customers the new partner form and the linking of a partner search, normally Quotation Calculator, separated by commas (for example `http://customers:8080,http://quotation-calculator:8080`). One address works as before. Needs single sign-on. See [Partners from other apps](#partners-from-other-apps). |
| `SUITE_TASK_URLS` | *(none)* | Internal addresses of the suite apps that take tasks, normally Business Checklists and Employee Onboarding, separated by commas (for example `http://checklists:3000,http://onboarding:8080`). Needs single sign-on. See [Deadlines as tasks in other apps](#deadlines-as-tasks-in-other-apps). |
| `SUITE_DOCUMENTS_URL` | *(none)* | Internal address of the suite app that tracks documents' expiry, normally Document Expiry Tracker (for example `http://documents:8080`). Needs single sign-on. See [Documents in Document Expiry Tracker](#documents-in-document-expiry-tracker). |
| `SUITE_INVOICE_DRAFT_URL` | *(none)* | Internal address of the suite app that makes invoices, normally Invoicing (for example `http://invoices:8080`). Needs single sign-on. See [Invoice drafts in Invoicing](#invoice-drafts-in-invoicing). |

Organisation name, default reminder days and the reminder switch are changed in **Settings**.

## Roles and permissions

| | Viewer | Editor | Administrator |
| --- | :---: | :---: | :---: |
| View contracts, deadlines, calendar and partners; export CSV | ✓ | ✓ | ✓ |
| Add and edit contracts and partners, record notice, renew, end, archive | | ✓ | ✓ |
| Delete contracts and partners | | | ✓ |
| Manage categories, users and settings | | | ✓ |
| See all confidential contracts | | | ✓ |

A **confidential** contract is visible only to administrators, its owner and the user who created it: it is left
out of lists, deadlines, the calendar, the dashboard and CSV exports for everyone else, and its page returns 403.
The last active administrator cannot be demoted or deactivated in the user administration (roles that come from
single sign-on are applied as they are).

## Single sign-on and Business Suite

Contract Reminder can sign people in through an OpenID Connect provider such as Keycloak, Microsoft Entra ID or any
other standard provider. In [Business Suite](https://github.com/JSP-IT/jsp-business-suite) this is set up for
you. What the apps then do together is in
[Integrations with other JSP-IT applications](#integrations-with-other-jsp-it-applications); this section has the details.

**Moving to another suite installation.** The suite exports the data of all its apps, Contract Reminder's included,
into one package and imports it into the apps of another, empty installation, for example when an organisation moves
from a hosted suite to its own server. Everything moves: the contracts with their partners, categories, document
references and reminder history, the settings and the people (who sign in with single sign-on as before). Reminders
that were sent already are not sent again. See the
[suite's README](https://github.com/JSP-IT/jsp-business-suite#readme).

Register Contract Reminder at the provider as a confidential client with:

- redirect URI `APP_URL/auth/oidc/callback`, post-logout redirect URI `APP_URL/`;
- back-channel logout URL `/auth/oidc/backchannel-logout` at an address of the app that the provider's server reaches, with
  the session's id (`sid`) in the notice, if signing out elsewhere should end the sessions here (optional);
- PKCE (`S256`) and the scopes `openid profile email`;
- the person's roles for the client in the claim `resource_access.<client id>.roles` (Keycloak's client roles):
  `viewer`, `editor` or `admin`. With several roles the most privileged one counts.

Then set `OIDC_ISSUER`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET` and `APP_URL` (see [Configuration](#configuration)).
The sign-in page gets a single sign-on button. Behind the suite's reverse proxy, set `TRUSTED_PROXIES=*` and
`SESSION_SECURE_COOKIE=true`.

- **People and roles.** At each sign-in Contract Reminder finds the person's user by the provider's subject, or
  links an existing user with the same email address if the provider has verified it, or creates a new user without
  a password. The name, email address and role come from the provider at every sign-in. A person without any of the
  three roles gets no access. A user deactivated in Contract Reminder stays out.
- **Single sign-on only.** With `AUTH_LOCAL_LOGIN=false` there is no password sign-in and no first-run setup:
  people, passwords and roles are managed at the provider. The first person with the `admin` role administers
  Contract Reminder. The sign-in page then goes straight to single sign-on, so a person already signed in to the
  provider gets in without a click. It stays, with its button, when it has a message to show, after signing out and
  if it sent the browser to single sign-on less than a minute ago.
- **Signing out** also ends the session at the provider, which returns to the sign-in page with a notice. When the person
  signs out of the suite or another of its apps, a provider that has the back-channel logout URL tells it to this app
  (OpenID Connect Back-Channel Logout, `POST /auth/oidc/backchannel-logout`), and the sessions that came from the same
  sign-in at the provider end here too: a page that is open leads to the sign-in at its next request. The person's other browsers and password sign-ins stay. If the app
  does not answer when the provider calls, the session ends after `SESSION_LIFETIME` minutes without use, as before.
- **Language.** From version 0.12.0 the app is in the language the person has chosen in Business Suite, from the first
  page on: the dashboard's links have it (`/auth/oidc/login?next=…&lang=fi`), and the
  [suite bar](#notifications-and-messages-in-the-suite) gives it to a page opened in another way. It is saved as the
  person's own language, which the reminder emails follow too. Changing the language here
  tells it to the dashboard (`PUT /api/suite-bar/language`, with the person's own access token), so the other apps follow.
  A page is never loaded again over something typed: then the next page is in the new language. Without the suite and in
  isolated mode the app's language is its own.
- **Suite summary.** `GET /api/suite/summary` answers the suite dashboard with the numbers of overdue deadlines,
  notice periods ending within 30 days, deadlines within 30 days and active contracts, counted with the person's own
  permissions. It accepts only the provider's access tokens whose audience includes Contract Reminder's client. See
  the suite's [integration contract](https://github.com/JSP-IT/jsp-business-suite/blob/main/docs/integration.md).
- **Suite feed.** `GET /api/suite/feed?date=YYYY-MM-DD&tz=<time zone>` answers the suite dashboard's "Today" feed
  with the same tokens: the notice, renewal decision, end and review deadlines of the day of the contracts the person
  can see (their own contracts first; renewal dates are left out), and the contracts the person can see that were
  added during the day. Without `date` and `tz` it uses today in the application's time zone (`APP_TIMEZONE`).
  From version 0.12.0 every item has `mine`: `true` when the person owns the contract (or, for an added contract, added
  it).
- **Suite agenda.** `GET /api/suite/agenda?from=YYYY-MM-DD&to=YYYY-MM-DD&tz=<time zone>` gives the same deadline
  items as the feed for every day from `from` to `to` (at most 92 days, at most 500 items, sorted by time), with
  the same tokens and permissions, for the suite's calendars. Recurring renewal terms are expanded within the
  range. An item has the same id as in the feed for that day (`deadline:<contract>:<kind>:<date>`). `tz` defaults
  to `APP_TIMEZONE`; a missing or invalid `from` or `to`, `to` before `from`, a longer range or an invalid `tz`
  gives 400. From version 0.12.0 a passed deadline has the tone `danger` as long as the application's dashboard counts it
  as overdue, and `neutral` when it needs nothing any more, such as the notice deadline of a term that has been renewed
  since. So the dashboard's **Today** and the number of overdue deadlines agree. `scope=all`, which Today asks with, gives
  the same items, as the application shows and counts every contract the person can see.
- **Suite demo data.** `GET /api/suite/demo` (any role) tells whether demo data is there and how many rows it has.
  `POST /api/suite/demo?tz=<time zone>` (the `admin` role) adds a fresh set: about twenty contracts of a small
  Finnish company with their partners, categories and documents, three fictitious colleagues and reminder history,
  dated relative to today in `tz` (overdue, today, this week, this month and later), in the language of
  `Accept-Language`. The administrator who adds it owns part of the contracts. A second POST replaces the set.
  `DELETE /api/suite/demo` (the `admin` role) removes it. Every demo row is marked in the database (a `demo`
  column), so DELETE removes exactly the demo data: a real contract that was given a demo owner, partner or
  category keeps existing without it, and documents and reminders of demo contracts go with them. Existing data is
  never changed; only an empty organisation name in the settings gets the demo company's name, and it is emptied
  again. The demo users have `.invalid` email addresses and no password, and cannot sign in or be linked by single
  sign-on. Demo data never sends email: the daily reminder run skips demo contracts (their page shows no
  recipients) and never writes to demo users or `.invalid` addresses; a real contract owned by a demo user sends its
  reminders to the administrators. The suite summary, feed and agenda show the demo data like any other.
  From version 0.12.0 the answers also have `records`, the pages of the contracts that the other apps' example data
  refers to, and `PUT /api/suite/demo/links` (the `admin` role) takes the other apps' pages, so that the example
  quotation, task and document of a demo contract open the right page. The demo draft then also tells the forecast which
  quotation it was made from. It changes only demo rows and answers 400 for anything that is not an http or https
  address.
- **Suite export and import.** `GET /api/suite/export` (the `admin` role) gives all of the organisation's data as one
  JSON document (format `contract-reminder-suite-export`, version 1): `users` (every user except the demo users,
  with a `ref`, the email address, the name, whether they are active and their `prefs`: `locale` and
  `emailReminders`) and `data` with `settings` (`organizationName`, `defaultReminderDays`, `emailRemindersEnabled`,
  `lastReminderRunAt`) and the lists `categories`, `partners`, `contracts`, `contractDocuments`,
  `reminderDeliveries`, `deadlineTasks` (deadlines sent as tasks to other suite apps) and `trackedDocuments`
  (documents added to Document Expiry Tracker, with their `idempotencyKey`). Records keep their ids and refer to each other by id (`partnerId`, `categoryId`,
  `contractId`) and to people by ref (`owner`, `createdBy`, `user`); the field names are the columns in camelCase,
  times are UTC (RFC 3339), dates `YYYY-MM-DD` and amounts decimal strings. A contract's `valueDirection` (`cost` or
  `income`) and `valueVatRate` are missing from exports of versions before 0.11.0; such contracts are imported as costs
  with the VAT not known. The deadlines calculated from a
  contract's terms are left out and calculated again on import. Demo data, passwords, sessions and single sign-on
  subjects are never exported; a reference to demo data is left out. `GET /api/suite/import` tells whether the app
  is empty (no contracts, partners or categories of its own; users, settings and demo data do not count), and
  `POST /api/suite/import` (`{"exportId": …, "document": …, "urlRewrites": [{"from": …, "to": …}]}`) takes a
  document into an empty app in one transaction: the demo data is removed first, people are matched by email
  address or created without a password with the `viewer` role, the settings are replaced, links to other suite
  apps in document references, in the source links of drafts and partners (`sourceApp`, `sourceTitle`,
  `sourceUrl`, and `sourceId`, which is missing from exports of version 0.12.0 and older) and in the links of tasks (`taskUrl`) and tracked documents (`url`) are rewritten, and the ids are kept. It answers 409 when the app has data of its
  own and 400 for another format or an invalid document, and changes nothing then. Nothing is sent, and the
  imported reminder history keeps sent reminders from being sent again. The import accepts up to 64 MB; without the
  Docker image, allow that for `/api/suite/import` in PHP (`post_max_size`) and the web server.
- **Contract drafts from other apps.** `POST /api/suite/contract-drafts` (the `admin` or `editor` role, with the
  same tokens) makes a contract draft from a record of another suite app, for example an accepted quotation of
  Quotation Calculator. The body is JSON: `title` (required), `reference`, `partner` (`name` required, `businessId`,
  `contactPerson`, `email`, `phone`, `address`), `startDate` (required) and `endDate` (`YYYY-MM-DD`), `value`
  (`amount` as a decimal string such as `"12500.00"`, `currency` such as `"EUR"` and `period`: `one_time`,
  `monthly`, `quarterly` or `annual`), `notes` and `source` (`app`, `title`, `url`: the record there, and optionally its
  `id` there, such as `quote:42`, which the [cash flow](#payments-in-cashflow-planner) gives on). The value of a
  draft is income, as the partner is a customer; the person can change that before activating it. `partner` can also
  have `app` and `id` together, the customer's record in the directory (such as `customer-management` and
  `customer:12`). An existing partner that is linked to that record is used first, then one with the same business ID,
  then one with the same name, no other business ID and no link to another customer of that app; otherwise a new partner
  is added, linked to the record. An existing partner is never changed, not even to add the link, and demo partners are
  never used. `contract-reminder` and
  `partner:3` mean the partner here that the other app's customer was copied from. The draft is owned by the person
  who sent the request. It answers 201 with
  `{"contract": 1, "app": "contract-reminder", "draft": {"id": "contract:12", "title": …, "status": "draft", "url": …, "partner": {"id": "partner:3", "name": …}}}`,
  where `url` is the contract's page (`PUBLIC_URL`). With an `Idempotency-Key` header (1 to 80 letters, digits and
  `_ . : -`, per person) the same request answers 200 with the same draft and `Idempotent-Replayed: true`, and
  another request with the same key answers 422 `idempotency_key_reused`. Errors follow the JSP-IT
  interoperability standard: `{"error": …, "message": …}` with `message` in the language of `Accept-Language`,
  and `issues` (`path`, `message`) for 400 `validation`. A draft has no deadlines and sends no reminders, is not
  counted as an active contract, and shows where it came from with a link. Someone checks its terms (renewal,
  notice period, reminders) and selects **Activate**; the dashboard tells how many drafts are waiting.
- **Suite directory.** `GET /api/suite/directory?q=<search>&limit=<1-50>` (any role, with the same tokens) lists the
  partners for another suite app to fill in its own form, for example a new customer in Quotation Calculator:
  `{"contract": 1, "app": "contract-reminder", "name": "Contract Reminder", "items": [{"id": "partner:3", "name": …, "businessId": …, "contactPerson": …, "email": …, "phone": …, "address": …, "url": …}]}`,
  sorted by name. `q` (at most 100 characters) matches the name, business ID, contact person or email address
  case-insensitively; `limit` defaults to 20. Missing details are empty strings, `url` is the partner's page and
  `name` is the application's name in the language of `Accept-Language`. Notes and websites are not shared. An
  invalid `q` or `limit` gives 400 `{"error": "validation", "message": …}`.
- **Records of a customer.** `GET /api/suite/customer-records?customer=<id>&businessId=<business ID>&refs=<app>/<id>,…&limit=<1-50>`
  (any role, with the same tokens) lists the contracts of a customer of Customer Management, for the customer's page there:
  `{"contract": 1, "app": "contract-reminder", "name": "Contract Reminder", "total": 1, "items": [{"id": "contract:12", "kind": "contract", "title": …, "status": "active", "statusText": "Active", "date": "2026-12-14", "url": …}]}`.
  `customer` (required, such as `customer:12`) finds the partners that are linked to that customer (copied from it,
  linked on their page or added with a contract draft), and `businessId` (at most 50 characters) those with the same
  business ID, compared without spaces and case. `refs` tells the other records that Customer Management knows to be the
  same customer, at most 50, such as `contract-reminder/partner:5,quotation-calculator/customer:3`: it finds this app's partner
  of that id and the partners that are linked to that record of another app. That is how a partner that was imported to
  Customer Management is found without a business ID. A name alone is never enough. Only the contracts that the person sees here are given and counted in `total`, so nobody learns of a
  confidential contract of others. `date` is the start date, the newest are first, `status` is `draft`, `active`, `notice_given`,
  `ended` or `archived` and there are no amounts. `limit` defaults to 20. An invalid value gives 400
  `{"error": "validation", "message": …}`.
- **Suite notifications.** `GET /api/suite/notifications?since=<RFC 3339 time>` (any role, with the same tokens)
  gives the person's deadline reminders for the suite dashboard's bell: see
  [Notifications and messages in the suite](#notifications-and-messages-in-the-suite).
- **Suite cash flow.** `GET /api/suite/cashflow?from=YYYY-MM-DD&to=YYYY-MM-DD` (any role, with the same tokens) gives
  the payments of the contracts' values for Cashflow Planner's forecast: see
  [Payments in Cashflow Planner](#payments-in-cashflow-planner).

### Payments in Cashflow Planner

In the suite, Cashflow Planner (in server mode) shows the contracts' payments in its forecast as lines of their own,
linked back to the contracts. Contract Reminder needs no setting for this: Cashflow Planner asks
`GET /api/suite/cashflow?from=YYYY-MM-DD&to=YYYY-MM-DD` with the person's own access token, so they see the contracts
that their role and the confidentiality rules let them see here, and Contract Reminder works on its own as before.

- **Which contracts**: those with a value, a value period and the organisation's currency (`APP_CURRENCY`). A value in
  another currency is left out, as it cannot be converted here.
- **Drafts**: a draft made from another suite app (`POST /api/suite/contract-drafts` with a `source`), such as one from
  an accepted quotation, is included with the status `draft`, so that its income stays in the forecast while it waits
  to be activated; the app it came from leaves its own record out once the draft has been made, so nothing is counted
  twice. When the draft is activated, its payments keep the same ids and become `active` (or `ending`). Other drafts,
  and archived drafts, are left out.
- **Cost or income**: each contract's value is a **cost** (we pay: a supplier, a lease, a licence) or **income** (we
  are paid: a customer contract), chosen on the contract form. Existing contracts are costs.
- **When**: the value is paid on the start date and then every month, quarter or year on the same day of the month
  (the last day of a shorter month); a one-time value on the start date.
- **Until when**: a fixed-term contract or one renewed by decision until its end date; an automatically renewing
  contract until the end of the term at which notice ends it, an indefinite one until its notice period has passed,
  and either without notice to the end of the asked range. An archived contract stops on the day it was archived, an
  ended one at its end date (one renewing automatically or indefinite that was ended without recorded notice has no
  payments).
- **Amount and VAT**: the value is entered without VAT. With a **VAT rate** the payment is the value with the VAT
  added, and the VAT in it is given; without one, the value itself with the VAT not known.
- **The answer**: `{"contract": 1, "app": "contract-reminder", "currency": "EUR", "items": [...]}`, one item per
  payment: `id` (`contract:<id>:<date>`, or `contract:<id>` for a one-time value; stable), `source`
  (`contract:<id>`), `direction` (`out` for a cost, `in` for income), `date`, `amount` and `vat` (decimal strings,
  `vat` `null` when not known), `title`, `counterparty` (the partner, or empty), `status` (`draft`, `active`, `ending`
  when notice is given or the contract ends inside the range, `ended` for an ended or archived contract), `probability`
  (`null`) and `url` (the contract's page). A contract that was made from a record of another app, such as a quotation,
  also has `origin` (`{"app": "quotation-calculator", "source": "quote:42"}`), so that the forecast can count the same
  sale once; it is left out when the id of the record is not known. At most 2,000 items, sorted by date, the nearest kept. `from` and `to` are
  included, and `to` is at most 731 days after `from`; a missing or invalid range answers 400
  `{"error": "invalid_range", "message": …}`.

### Notifications and messages in the suite

With single sign-on and `SUITE_URL`, the header gets the suite's bell next to the link back to the dashboard, with the
number of the person's unread notifications from all the suite's apps, and the suite administrators' messages appear
as banners under the header. The bell leads to the dashboard's notification panel.

- **Contract Reminder's notifications** are its deadline reminders: the same notice deadline, renewal decision,
  contract end and review date reminders that the reminder emails send, on the same reminder days (the contract's own
  or the default ones), to the same people: the contract's owner, and the administrators for a contract without an
  active owner or other addresses. They do not depend on email: a reminder is in the bell from the start of the day
  its reminder step is reached, whether the email was sent, failed, or email reminders are off. Each deadline is one
  notification (`reminder:<contract>:<kind>:<date>`) that becomes unread again at each later reminder step; a deadline
  that has passed while it still needs attention (a contract that has ended but is not marked ended, a missed notice
  deadline, a passed review date) gets one more (`…:passed`). A contract without reminder days has none. The kinds
  are `notice_reminder`, `decision_reminder`, `expiry_reminder` and `review_reminder`, so each can be turned off in the
  dashboard. `since` defaults to 30 days back; an invalid value gives 400 `{"error": "validation", "message": …}`.
- **The bar** is loaded by the page's script after the page has appeared: `GET /suite-bar` asks the dashboard
  (`SUITE_INTERNAL_URL`, or `SUITE_URL`) from the server with the person's own access token, at most 3 seconds, and
  keeps the answer for a minute; the page asks again every five minutes while it is open. **Dismiss** on a banner
  (`POST /suite-bar/messages/<id>/dismiss`, with the page's CSRF token) dismisses the message in every app of the suite.
- Nothing appears without single sign-on, after a password sign-in, or when the dashboard is down, slow or answers
  something unexpected: the link back to the dashboard stays as before and the page works as usual. The dashboard's
  answer is checked (types, lengths, http or https links, the panel's address under `SUITE_URL`) and its texts are
  shown as plain text.

### Partners from other apps

With `SUITE_DIRECTORY_URL` set to the internal address of Quotation Calculator (or another suite app with a
directory), the new partner form has **Find in another app**. A search asks that app's `GET /api/suite/directory`
from the server with the signed-in person's own access token, so they see only what their role there allows. **Use
these details** fills in the form (an email address or phone number that the form would not accept is left out),
and the saved partner shows **In another app** with a link to the customer there. The details are copied once; later
changes in either app stay in that app.

`SUITE_DIRECTORY_URL` can have several addresses separated by commas, for example Customer Management
first and then Quotation Calculator. They are asked at the same time and the results are shown by app in that order.
When one of them does not answer, the form tells so and shows what the others have.

The partner keeps the customer's id in the other app beside the copied name and link. With it, **Get the current
details** on the partner's page opens the form filled in with what the other app has now, and tells which details differ,
and if the customer has been archived there or combined with another. Nothing changes before you save. Partners that were
copied with version 0.12.0 or older have no id and do not have the button before they are linked.

**Link to a customer in another app** on the partner's page links a partner that is already here, for example one that
was typed in. It makes the same search, and **Link** adds only the link: the partner's own details do not change. The
server takes the link from the other app's answer, not from the browser. A linked partner has **Get the current
details**, and its contracts are found by the customer's id for the customer's page in Customer Management. **Remove the
link** takes the link off after a confirmation; the details stay, and nothing changes in the other app. Another
customer can be linked after that. Both are for editors and administrators, who may edit partners. A link can be removed
also without `SUITE_DIRECTORY_URL`.

- The search needs single sign-on: the person's access and refresh tokens are kept in the server-side session
  (stored encrypted in the database), refreshed when needed and never sent to the browser. After a password sign-in,
  or when the other app does not accept the token, the form asks to sign in again.
- Each app is asked at most 5 seconds and redirects are not followed. When it is down, does not know the
  person or has no directory, the form says so and works as before; nothing typed is lost. Its answers are checked
  (contract, size of at most 1 MB, types, lengths, http or https links) and entries that do not fit are left out.
- Without `SUITE_DIRECTORY_URL` the search is not shown and Contract Reminder works on its own as before.

### Deadlines as tasks in other apps

With `SUITE_TASK_URLS` set to the internal addresses of the suite apps that take tasks (normally Business Checklists
and Employee Onboarding), people who may change a contract see **Send as a task** on its notice deadline, renewal
decision, contract end and review date. The form asks each app's `GET /api/suite/tasks/targets` and lists where the
task can go: a new one-off checklist in Business Checklists, or an onboarding in progress in Employee Onboarding.
**Send** calls that app's `POST /api/suite/tasks`. The task gets the contract's title (for example "Decide on giving
notice: Office lease"), the deadline and the partner as its text, the deadline as its due date, the contract's owner
as the responsible person (the sender when there is no active owner) and a link back to the contract. A renewal date
cannot be sent: the notice deadline before it is the one to act on.

- The deadline then shows **Sent as a task to &lt;app&gt;: &lt;title&gt;** with a link to the task, who sent it and when,
  and the task's status there: not done yet, done (with the date) or cancelled. The status is asked with
  `GET /api/suite/tasks?ids=` when someone who may change the contract opens its page, at most once a minute for each
  task and only until the task is done or cancelled. Tasks of deadlines that are no longer in the schedule are listed
  under **Earlier deadlines sent as tasks**.
- **A done review task finishes the review**: the review date is removed from the contract, once, if it is still the
  date that was sent; set a new review date for the next review. The other deadlines have no single "done" (notice may
  or may not be given, a renewal may or may not be agreed), so their tasks only show their status, and notice,
  renewal and ending are recorded on the contract as before.
- Sending again to the same app gives the same task: the request has the `Idempotency-Key`
  `contract-reminder:deadline:<contract>:<type>:<date>:<app>`. The same deadline can go to each app once.
- The calls go from the server with the signed-in person's own access token, so the other app applies their own role
  there; 5 seconds at most, without following redirects, the apps in parallel. When an app is down, does not accept
  the person, or the chosen place is gone, the form says so and nothing is lost; after a password sign-in it asks to
  sign in with single sign-on. The answers are checked (contract, app, types, lengths, http or https links) and shown
  as plain text.
- A confidential contract warns that everyone who can see the task in the other app sees the contract's title.
- Without `SUITE_TASK_URLS` or single sign-on, nothing is shown and Contract Reminder works on its own as before.

### Documents in Document Expiry Tracker

With `SUITE_DOCUMENTS_URL` set to the internal address of Document Expiry Tracker, a contract's page has **Documents
to keep valid**: the insurance certificates, licences and permits that the contract requires, tracked in Document
Expiry Tracker. People who may change the contract see **Add a document to Document Expiry Tracker**. The form asks
that app's `GET /api/suite/documents/targets` for its categories; **Add document** calls its
`POST /api/suite/documents` with the document's name, category, number, holder (the partner by default) and expiry
date.
The document gets the contract's owner as the responsible person (the sender when there is no active owner) and a
link back to the contract, and Document Expiry Tracker reminds about its expiry as about any other document.

- The contract lists each document with a link to it and its status there: valid, expires soon, expired, does not
  expire or archived, with the expiry date and the latest renewal. The status is asked with
  `GET /api/suite/documents?ids=` when someone who may change the contract opens its page, at most once a minute for
  each document. A document whose expiry date has passed since it was last asked is shown as expired. **Remove**
  takes a document off the contract; it stays in Document Expiry Tracker.
- Sending the form again gives the same document: the form carries a random key, and the request has the
  `Idempotency-Key` `contract-reminder:document:<contract>:<key>`.
- The calls work as for tasks: from the server with the signed-in person's own access token, 5 seconds at most,
  without following redirects. When the app is down, does not accept the person or the details, or the category is
  gone, the form says so and keeps what was typed; after a password sign-in it asks to sign in with single sign-on.
  The answers are checked and shown as plain text.
- A confidential contract warns that everyone who can see the document in Document Expiry Tracker sees the
  contract's title.
- Without `SUITE_DOCUMENTS_URL` or single sign-on, nothing is shown and Contract Reminder works on its own as before.

### Invoice drafts in Invoicing

With `SUITE_INVOICE_DRAFT_URL` set to the internal address of Invoicing, the page of a contract that **brings income in
euros** has **Invoicing the payments** for the people who may change the contract. **Choose payments to invoice** asks
Invoicing which payments are on an invoice already (`GET /api/suite/source-invoices`) and lists the payments from 12
months back to 2 months ahead with their periods. **Make an invoice draft** sends the chosen ones to
`POST /api/suite/invoice-drafts`, one row for each. Nothing goes to the customer: a person checks and issues the draft in
Invoicing.

- The payments are the same as in [Cashflow Planner](#payments-in-cashflow-planner): the value on the start date and then
  every month, quarter or year until the contract's last day. An ended contract still has its last months to invoice. A
  draft is activated first, and an archived contract is not invoiced.
- **Each payment once**: a payment on a draft or an issued invoice has the invoice's number, title and status with a link
  in the place of the check box. If someone else invoiced it meanwhile, no draft is made and the invoice is shown.
  Deleting the draft or crediting the invoice in full in Invoicing frees the payment. This app keeps no list of its own.
- The draft has the contract's title and reference, the partner as the customer (the same customer as in Customer
  Management when the partner is linked), the value without VAT and the VAT rate. Without a VAT rate it is chosen in
  Invoicing. A contract without a partner needs one first.
- Invoices of payments that are not in the list, for example from before the contract's dates were changed, are shown
  below it. A contract that was made from a quotation warns when the quotation has invoices of its own.
- The calls work as for tasks. When Invoicing does not answer, does not accept the person or does not know what has been
  invoiced, the page says so and nothing can be chosen. Sending the same form again gives the same draft.
- A confidential contract warns that everyone who can see the invoice in Invoicing sees the contract's title and sum.
- Without `SUITE_INVOICE_DRAFT_URL` or single sign-on, nothing is shown and Contract Reminder works on its own as before.

## Architecture

- **Laravel 13** (PHP 8.4+) with **Blade** templates and **Tailwind CSS 4** built by Vite. A few lines of plain
  JavaScript for confirmations, showing form fields and the suite bar; every page works without it.
- **SQLite** by default; **PostgreSQL** supported and tested in CI.
- `app/Deadlines`: the deadline rules (`DeadlineCalculator`, `ContractSchedule`, `ReminderPlanner`). Plain PHP
  without database access, covered by unit tests.
- `app/Reminders/ReminderSender` and the `reminders:send` command: delivery with duplicate protection.
- Each contract stores its calculated current term end, notice deadline and next deadline, so that lists can be
  sorted and filtered in the database. They are recalculated on every save and by the daily reminder run.
- `app/Providers/IsolatedModeServiceProvider`: the gate for outbound connections. Everything that connects out uses
  Laravel's HTTP client or mailer, and a test refuses other ways.
- Docker: one image (Apache and PHP 8.5, non-root, port 8080) used for both the web application and the
  scheduler.

```text
app/
  Deadlines/        deadline rules (no database)
  Reminders/        reminder delivery
  Http/Controllers/ pages and actions        Policies/ permissions
  Oidc/             single sign-on (OpenID Connect) and the Business Suite summary
  Directory/        search in the directories of other suite apps for the partner form
  Tasks/            deadlines as tasks in other suite apps, and their status
  Invoices/         invoice drafts of a contract's payments in the suite app that makes invoices
  Documents/        documents the contracts require, tracked in Document Expiry Tracker
  Demo/             demo data of the Business Suite
  Transfer/         export to and import from another Business Suite installation
  Models/ Enums/ Support/ (formatting, CSV, search)
lang/fi, lang/en    translations
resources/views     Blade templates          resources/css, resources/js
tests/Unit          deadline rules           tests/Feature  pages, permissions, reminders, export
```

## Security

- Single sign-on uses the authorization code flow with PKCE, `state` and `nonce`; ID tokens are checked for their
  signature, issuer, audience, expiry and nonce. The suite endpoints accept only signed access tokens for the
  application's client; only administrators can add or remove the suite's demo data, which is marked in the
  database and removed by that mark only, and export or import the application's data.
- Calls to another suite app (the partner search, deadlines sent as tasks, documents to keep valid) go from the server
  with the person's own access token, which stays in the encrypted server-side session; they time out after 5 seconds,
  do not follow redirects, and their answers are checked before anything is shown.
- The only outgoing connections go to the single sign-on provider, the suite apps, the mail server and the log service
  that you configure. All of them go through one gate, which refuses everything in [isolated mode](#isolated-mode).
- Sign-in with email and password (bcrypt, at least 10 characters). Five failed attempts lock the account for 15
  minutes, sign-in is rate limited, and the error message does not reveal whether an account exists.
- Encrypted, `HttpOnly`, `SameSite=Strict` session cookies (`Secure` with `SESSION_SECURE_COOKIE=true`); sessions
  end when a user is deactivated or changes their password on another device.
- CSRF tokens on every form; permissions checked on the server with policies and gates.
- All input validated on the server. Output escaped in pages and emails (contract text cannot inject Markdown
  links into reminders); CSV cells that start like formulas are neutralised.
- Strict Content Security Policy without inline scripts or styles, `X-Frame-Options: DENY`, `nosniff` and a
  same-origin referrer policy. Pages with contract data are not cached.
- No external services, CDNs, fonts or telemetry. Mail passwords stay in environment variables.

See [SECURITY.md](SECURITY.md) for reporting vulnerabilities.

## Backup and restore

All data is in the database: the SQLite file (`/data/database.sqlite` in Docker, `database/database.sqlite`
otherwise) or your PostgreSQL database. Back up the application key too (`/data/app_key` or `APP_KEY`): without it,
existing sessions are lost, but no contract data is encrypted with it.

```bash
# Docker: a consistent copy of the SQLite database while the application runs
docker compose exec app rm -f /data/backup.sqlite
docker compose exec app php -r '$db = new PDO("sqlite:/data/database.sqlite"); $db->exec("VACUUM INTO \"/data/backup.sqlite\"");'
docker compose cp app:/data/backup.sqlite ./contract-reminder-backup.sqlite
docker compose cp app:/data/app_key ./contract-reminder-app_key
```

To restore, stop the application, copy the backup over `/data/database.sqlite` (for example with
`docker compose cp`), and start it again. For PostgreSQL use `pg_dump` and `pg_restore`.

## Development

```bash
composer install && npm ci
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
npm run dev                                  # Vite with hot reload, next to "php artisan serve"

vendor/bin/phpunit                           # tests
vendor/bin/pint                              # code style
vendor/bin/phpstan analyse                   # static analysis (Larastan, level 6)
composer audit && npm audit                  # known vulnerabilities
php scripts/check-licenses.php               # dependency licences
```

See [CONTRIBUTING.md](CONTRIBUTING.md). The README screenshots are made with `scripts/screenshots.mjs` from two
instances with sample data (English and Finnish); the Finnish instance also gives a Finnish version of every English
screenshot in `docs/screenshots/fi/`, with the same file name.

## License

[MIT](LICENSE) © 2026 JSP-IT. The licences of the dependencies are listed in
[docs/dependency-licenses.md](docs/dependency-licenses.md).
