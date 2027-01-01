# Security policy

## Reporting a vulnerability

Please **do not open a public issue** for security problems. Report them privately through GitHub's
[private vulnerability reporting](https://github.com/JSP-IT/contract-reminder/security/advisories/new) for this
repository. Include the affected version, a description and, if possible, steps to reproduce.

We aim to acknowledge reports within 5 business days and will agree on a fix and disclosure timeline with you.

## Supported versions

| Version | Supported |
| --- | --- |
| 0.11.x | Yes |
| < 0.11 | No |

## Scope

Of particular interest: authentication or authorization bypass (including role escalation and access to
confidential contracts by other users), session fixation or theft, cross-site request forgery, cross-site
scripting (including through contract, partner or document text), injection into reminder emails or CSV exports,
SQL injection, information disclosure (for example confidential contracts in lists, exports, emails, error
messages or logs), duplicate or missing reminders that could be triggered on purpose, and denial of service
through a single request.

## How the application protects contract data

- **Authentication:** every page except sign-in, first-run setup, the health check and static assets requires a
  signed-in user. Passwords are hashed with bcrypt and must be at least 10 characters. After five failed sign-ins
  the account is locked for 15 minutes; sign-in is limited to 5 attempts per minute per account and IP address and
  20 per IP address, and first-run setup to 5 per minute. Single sign-on is limited to 300 requests per minute per IP
  address, two for each sign-in. The response does not reveal whether an account exists.
  First-run setup is available only while there are no users.
- **Single sign-on (optional):** the authorization code flow with PKCE (`S256`), `state` and `nonce`, with the
  pending sign-in in a short-lived, encrypted, `HttpOnly`, `SameSite=Lax` cookie; each state works once. ID tokens
  are checked for their signature (keys from the provider's `jwks_uri`), issuer, audience, expiry and nonce. People
  are linked to users by the provider's subject, or by an email address only when the provider has verified it.
  Users created by single sign-on have no password. The suite endpoints (`/api/suite/summary`, `/feed`, `/agenda`,
  `/demo`, `/export` and `/import`) accept only signed access tokens of the provider whose audience includes the
  application's client, and count or list only what the person may see. Only the `admin` role can add or remove
  demo data. Demo rows are marked in the database and removed by that mark only; the demo users have `.invalid`
  email addresses and no password, and are never signed in or linked by single sign-on. Demo contracts send no
  reminders, and demo users and `.invalid` addresses never receive email. The notifications endpoint gives a person
  only the reminders of their own contracts (and, to administrators, of contracts without an active owner).
- **Suite bar (optional):** with single sign-on and `SUITE_URL`, the server asks the suite dashboard for the bell and
  the administrators' messages with the person's own access token, kept in the encrypted server-side session and
  never sent to the browser. The dashboard's answer is checked (types, lengths, `http` and `https` links only, the
  panel's address under `SUITE_URL`), and the page's script shows its texts as plain text. A dismissal is a `POST`
  with the CSRF token.
- **Moving to another suite installation:** only the `admin` role can export all data or import it. The export
  contains no passwords, sessions, single sign-on subjects or demo data. The import works only while the
  application has no contracts, partners or categories of its own, checks the whole document before writing
  anything, writes everything in one transaction, and creates the people who are not there yet without a password
  and with the `viewer` role: they get their role from their first single sign-on. It sends no email.
- **Sessions:** stored in the database, encrypted, `HttpOnly`, `SameSite=Strict` cookies (`Secure` with
  `SESSION_SECURE_COOKIE=true`), expiring after `SESSION_LIFETIME` minutes of inactivity. The session is
  regenerated at sign-in. Deactivating a user ends their sessions at their next request; changing a password
  signs the user out on their other devices.
- **Sign-out at the provider:** `POST /auth/oidc/backchannel-logout` ends sessions that came from single sign-on. Only
  the provider's signed logout token for the application's client is accepted, never an ID token or an access token. It
  can end sessions but not read or start any, and password sessions are never touched.
- **Authorization:** roles (viewer, editor, administrator) are checked on the server with policies and gates.
  Confidential contracts are visible only to administrators, their owner and their creator, and are filtered out
  of every list, the dashboard, the calendar, the deadline list, partner pages and CSV exports. There is always at
  least one active administrator.
- **CSRF:** every form carries a CSRF token, and cookies are `SameSite=Strict`.
- **Input validation:** every field is validated on the server (dates, numbers, lengths, email addresses, enums,
  foreign keys). Document references are shown as links only for `http` and `https` addresses.
- **Output:** pages escape all user text. Reminder emails escape Markdown in contract text, so a title cannot add
  links or formatting. CSV cells starting with `=`, `+`, `-`, `@`, tab or carriage return are prefixed with `'`
  so that spreadsheet programs do not run them as formulas.
- **Headers:** a strict Content Security Policy (`default-src 'self'`, no inline scripts or styles, no third-party
  sources, `frame-ancestors 'none'`), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`,
  `Referrer-Policy: same-origin`, a restrictive `Permissions-Policy`, `Strict-Transport-Security` over HTTPS, and
  `Cache-Control: no-store` for signed-in pages.
- **Secrets:** the application key and mail credentials are environment variables (in Docker, the generated key is
  kept in `/data/app_key` with mode 600). Mail passwords are never stored in the database or shown in the
  settings.
- **Logs:** failed reminder deliveries log the delivery id and the error, not the contract details. Production runs
  with `APP_DEBUG=false`, so errors show a generic page.
- **Container:** the image runs as the unprivileged `www-data` user, the application code is read-only for it, and
  only `/data`, `storage` and `bootstrap/cache` are writable.
- **No external services:** no CDNs, web fonts, analytics or telemetry. The only outgoing connections are to the
  SMTP server, the single sign-on provider and the suite apps you configure.

## Running it safely

- Serve the application over HTTPS (for example behind a reverse proxy), set `SESSION_SECURE_COOKIE=true` and
  `TRUSTED_PROXIES` to the proxy's address, and keep `APP_DEBUG=false`.
- Keep the application key and the database backups private.
- Update to new releases; Dependabot keeps the dependencies current.
