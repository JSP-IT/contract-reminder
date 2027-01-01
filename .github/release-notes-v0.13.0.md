Contract Reminder 0.13.0 fits Business Suite 0.20.0: partners are linked to the customers of Customer Management, and the forecast counts a sale once when a quotation becomes a contract.

## Added

- **Customers of several apps in the partner form**: `SUITE_DIRECTORY_URL` can have several addresses separated by commas, for example Customer Management and Quotation Calculator. The results are shown by app, and an app that does not answer does not hide the others. One address works as before.
- A partner that was copied from another app keeps the customer's id there. **Get the current details** on the partner's page shows what the other app has now, also when the customer has been archived or combined with another there. Nothing changes before you save.
- **Link to a customer in another app** on the page of a partner that is already here: search the customer in the other apps and link the partner to it, or remove the link. The partner's own details do not change. Only for the people who may edit partners.
- Contract drafts can tell the customer's record in the directory (`partner.app` and `partner.id`). A partner with the same link is used first, then the business ID and the name as before, and a new partner keeps the link.
- `GET /api/suite/customer-records` gives the contracts of a customer to Customer Management, only those that the person may see here. The contracts of a partner that was imported there from this app are found also without a business ID.
- The cash flow tells the quotation that a contract was made from (`origin`), so that Cashflow Planner can count the same sale once.
- Customer Management, Project Management and Invoicing have their Finnish names in the Finnish texts.

## Changed

- The link to the customer on a partner's page is called **In another app** instead of **Copied from**, as a partner can now have it without its details being copied.
- The example data fits with that of the other apps in Business Suite: the example customer has a business ID, so Customer Management finds its contracts, and the contract draft tells the forecast which example quotation it was made from.

## Security

- Three libraries are updated to versions without known faults, with which a long or hostile text could keep the server busy (email-validator 4.0.7, CommonMark 2.13.0, nette/utils 4.1.7).

## Upgrading

Take a backup first, as before every update. Then pull the new image and restart the container, or replace the application. The database is updated by itself at the start. The new settings are optional; without them nothing changes.

Business Suite 0.20.0 uses this version. Update there the whole suite as its README tells; an older suite stays with version 0.12.

## Downloads

`contract-reminder-v0.13.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`. Container images for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.13.0` (or `:0.13`).

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
