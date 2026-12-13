Contract Reminder 0.11.0 brings the contracts' recurring payments to the cash flow forecast of Cashflow Planner in [JSP-IT Business Suite](https://github.com/JSP-IT/jsp-business-suite): leases, licences and services as costs, customer contracts as income, each until the contract ends.

## Highlights

- **Payments for the forecast**: `GET /api/suite/cashflow?from=&to=` gives one item per payment of each contract's value, on the start date and then every month, quarter or year on the same day. The payments stop at the contract's end date, at the end that notice gives, or when it is archived; an automatically renewing or indefinite contract without notice continues to the end of the range. A draft made from another suite app, such as one from an accepted quotation, is included with the status `draft`, so its income stays in the forecast while it waits to be activated (Quotation Calculator then leaves the quotation out, so nothing is counted twice); when it is activated, its payments keep the same ids. Other drafts are left out.
- **Cost or income, and VAT**: the contract form has two new fields. A value is a cost (we pay: a supplier, a lease, a licence) or income (we are paid: a customer contract), and the VAT rate is added to the value, which is entered without VAT. Existing contracts are costs with the VAT not known. A draft made from an accepted quotation is income.
- **Quarterly** value period, next to one-time, monthly and annual.
- **Same permissions as the app**: Cashflow Planner asks with the person's own access token, so a confidential contract is only in the forecast of the people who may see it here. Ids are stable, so choices made in Cashflow Planner survive a refresh. Errors follow the JSP-IT interoperability standard.
- **Works alone**: nothing needs to be set in Contract Reminder, and without the suite it works as before. Finnish and English, light and dark theme.
- **Export and import**: the CSV export and the suite export and import carry the direction and the VAT rate; an export of an earlier version imports its contracts as costs.
- **Container images** for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.11.0`.

## Upgrading

Replace the application or image. A database migration adds the direction (cost by default) and the VAT rate to the contracts; the image runs it at start-up, otherwise run `php artisan migrate --force`. Mark your customer contracts as income and add VAT rates on the contract form for a correct forecast. The new setting `APP_CURRENCY` is optional (default `EUR`): values in other currencies are left out of the cash flow.

## Downloads

`contract-reminder-v0.11.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
