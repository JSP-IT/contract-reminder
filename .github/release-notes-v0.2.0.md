Contract Reminder 0.2.0 adds single sign-on and makes Contract Reminder part of [JSP Business Suite](https://github.com/JSP-IT/jsp-business-suite): one sign-in for the suite's apps and the contract deadlines on the suite dashboard.

## Highlights

- **Single sign-on** with any OpenID Connect provider, such as Keycloak or Microsoft Entra ID: authorization code flow with PKCE, a sign-in button and sign-out at the provider. Set `OIDC_ISSUER`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET` and `APP_URL`.
- **People and roles from the provider**: users are linked by the provider's subject or a verified email address, or created at their first sign-in, and get their role (viewer, editor or admin) from the provider's client roles at every sign-in.
- **Single sign-on only** with `AUTH_LOCAL_LOGIN=false`: no passwords in Contract Reminder and no first-run setup; the first person with the admin role administers the application.
- **Suite summary endpoint** `GET /api/suite/summary`: overdue deadlines, notice periods ending within 30 days, deadlines within 30 days and active contracts, counted with your own permissions.
- **Container images** for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.2.0`.

## Upgrading

The database is migrated automatically on start (with Docker, or run `php artisan migrate --force`). Without the new settings Contract Reminder works exactly as before.

## Downloads

`contract-reminder-v0.2.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
