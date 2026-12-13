Contract Reminder 0.9.0 sends a contract's deadlines as tasks to the other apps of [JSP-IT Business Suite](https://github.com/JSP-IT/jsp-business-suite), so that deciding on notice, a renewal or a price review becomes a checklist or an onboarding task for the right person, and shows back how the task is doing.

## Highlights

- **Send as a task**: with `SUITE_TASK_URLS` and single sign-on, people who may change a contract send its notice deadline, renewal decision, contract end or review date to Business Checklists (a new one-off checklist) or to an onboarding in Employee Onboarding. The task gets the contract's title, the deadline as its due date, the contract's owner as the responsible person and a link back to the contract. Sending again to the same app gives the same task, never a second one.
- **Status shown back**: the deadline shows "Sent as a task to <app>: <title>" with a link to the task and its status there: not done yet, done with the date, or cancelled. It is asked when someone who may change the contract opens its page, at most once a minute for each task and only until the task is finished.
- **A done review finishes the review**: when a review date's task is done, the review date is removed from the contract, once, if it has not been changed since. Notice deadlines, renewal decisions and contract ends only show the status, because their outcome is recorded here as before.
- **Works alone**: the calls use the person's own token, wait at most 5 seconds and are checked before anything is shown. When the other app is down, does not accept the person or the chosen place is gone, the form says so and nothing is lost. Without `SUITE_TASK_URLS` or single sign-on nothing changes. Finnish and English, light and dark theme.
- **Export and import**: the suite export and import keep the deadlines sent as tasks and rewrite their links to the new suite addresses.
- **Container images** for `linux/amd64` and `linux/arm64`: `ghcr.io/jsp-it/contract-reminder:0.9.0`.

## Upgrading

Replace the application or image. A database migration adds the table of deadlines sent as tasks; the image runs it at start-up, otherwise run `php artisan migrate --force`. The new setting `SUITE_TASK_URLS` is optional: the internal addresses of the apps that take tasks, separated by commas (the suite's Compose file sets it). People signed in with a password are asked to sign in with single sign-on before they send a task.

## Downloads

`contract-reminder-v0.9.0.tar.gz` and `.zip` contain the application with its PHP dependencies and built assets (PHP 8.4 or 8.5 required). Check them against `SHA256SUMS`.

See the [changelog](https://github.com/JSP-IT/contract-reminder/blob/main/CHANGELOG.md) for details.
