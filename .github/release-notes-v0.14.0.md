Contract Reminder 0.14.0 makes invoice drafts in Invoicing of a contract's payments, and shows which of them have been invoiced. Invoicing 0.3.0 or later is needed for it.

## Added

- **Invoice drafts of a contract's payments**: with `SUITE_INVOICE_DRAFT_URL` and single sign-on, people who may change a contract that brings income in euros choose its months, quarters or years on the contract's page, and a draft with a row for each is made in Invoicing. The page shows which payments are on an invoice already, with the invoice's status and a link. A payment is invoiced once: a second try shows the invoice, and a deleted draft or a full credit frees the payment. When the contract was made from a quotation that has invoices of its own, they are shown too. Without the setting nothing changes.

## Upgrading

Take a backup first, as before every update. Then pull the new image and restart the container, or replace the application. No database changes. The new setting `SUITE_INVOICE_DRAFT_URL` is optional; without it nothing changes.

Business Suite 0.22.0 uses this version. Update there the whole suite as its README tells; an older suite stays with version 0.13.

## Downloads

`contract-reminder-v0.14.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`. Container images for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.14.0` (or `:0.14`).

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
