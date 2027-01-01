# How deadlines are calculated

Contract Reminder calculates every deadline from the terms entered for a contract. The rules are implemented in
`app/Deadlines` (`DeadlineCalculator`, `ContractSchedule`, `ReminderPlanner`) and covered by the unit tests in
`tests/Unit`. This page describes them with examples.

> The calculation follows the terms as entered. It does not interpret the contract or the law, and it is not legal
> advice. Check the contract for the exact notice terms (for example, whether notice must be in writing, or
> whether it is counted to the end of a calendar month).

## Terms

| Term | Meaning |
| --- | --- |
| Start date | The first day of the contract. |
| End date | The last day of the first term. Empty for an indefinite contract. |
| Renewal period | Automatic renewal only: how many months each new term lasts. |
| Notice period | How long before the end of a term notice must be given: a number of days, weeks or months. Optional. |
| Notice given on | The date on which notice was given (recorded with **Record notice**). |
| Review date | An optional date of your own, for example for comparing prices. |

All dates are calendar dates in the application's time zone (`APP_TIMEZONE`). A deadline is **on time on its own
day**: notice given on the notice deadline is in time.

## Month arithmetic

Months are added and subtracted without overflowing into the next month: one month before 31 March is 28 February
(29 in a leap year), and one month after 31 January is 28 or 29 February. Weeks are seven days.

## Renewal types

### Fixed term

The contract ends on its end date.

| Deadline | Date |
| --- | --- |
| Expires | End date |

### Renews automatically

The contract renews for the renewal period at the end of each term unless notice is given by the notice deadline.

- **Term n** ends on: (end date + 1 day) + n × renewal period − 1 day. Term 0 is the first term.
- **Notice deadline** of a term: the term's last day minus the notice period. Without a notice period, the notice
  deadline is the term's last day.
- **Renews** on the day after the term's last day.
- The **current term** is the first term whose last day is today or later. Terms roll forward by themselves; the
  daily reminder run also stores the new dates.

Example: end date 31 Dec 2026, renewal period 12 months, notice period 3 months.

| Deadline | Date |
| --- | --- |
| Notice deadline | 30 Sep 2026 |
| Renews | 1 Jan 2027 (the next term ends on 31 Dec 2027) |

**After the notice deadline has passed** without notice, the deadline stays on the dashboard and the deadline list
as overdue until the term ends, so that a missed deadline is not silently replaced by next year's.

**Notice given** (status *Notice given*): the contract ends at the end of the first term whose notice deadline is on
or after the notice date. In the example, notice given on 30 Sep 2026 ends the contract on 31 Dec 2026; notice
given on 1 Oct 2026 is late and ends it on 31 Dec 2027. The remaining deadline is **Expires** on that date.

### Renewal by decision

The contract ends on its end date unless the parties agree to renew it. The reminder helps you decide in time.

| Deadline | Date |
| --- | --- |
| Renewal decision | End date minus the notice period (the end date if there is none) |
| Expires | End date |

Example: end date 30 Apr 2026, notice period 1 month: decision by 30 Mar 2026, expires 30 Apr 2026.
**Renew** sets a new end date and the deadlines move with it. **Record decision not to renew** leaves only
**Expires**.

### Indefinite

The contract continues until notice is given. It has no deadlines (except a review date) until then.

When notice is given, the contract **expires** when the notice period has passed: notice given on 10 Mar 2026
with a two-week notice period ends the contract on 24 Mar 2026.

### Notice before the start

Notice can be given before the contract starts, and the same rules apply. Example: the contract starts on 17 Mar 2026 and
notice is given on 10 Mar 2026.

- An automatically renewing contract ends at the end of its first term, if that term's notice deadline has not passed.
- An indefinite contract ends when the notice period has passed: with one month on 10 Apr 2026. With three days it ends on
  13 Mar 2026, before its start date, so it never comes into force and brings no payments to the cash flow.

The notice date can be at most a year before the start date, or a year before today if the contract starts later.

## Status and archive

- **Active** and **Notice given** contracts have deadlines and reminders.
- **Ended** contracts have none. **Reopen** makes a contract active again (for example if notice was withdrawn).
- **Archived** contracts are hidden from the lists, the deadlines and the calendar and get no reminders, whatever
  their status.

## Urgency

| Urgency | Days until the deadline | Shown as |
| --- | --- | --- |
| Overdue | less than 0 | red, "!" |
| Today | 0 | red, "●" |
| Soon | 1–14 | orange, "▲" |
| Upcoming | 15–30 | yellow, "◆" |
| Later | more than 30 | green, "○" |

## Reminders

Reminder days are numbers of days before a deadline, by default `90, 30, 14, 7, 1` (changeable in the settings and
for each contract, from 0 to 365 days). Renewal dates get no reminders of their own, because the notice deadline
or the expiry before them already does.

On each run, for each deadline, the **due reminder** is the one for the smallest reminder day that is greater than
or equal to the number of days left. It is sent unless it has already been sent to that recipient.

Example with the default days and a deadline on 31 Mar:

| Run date | Days left | Due reminder | Sent? |
| --- | --- | --- | --- |
| 1 Mar | 30 | 30 days | Yes |
| 2 Mar | 29 | 30 days | No, already sent |
| 17 Mar | 14 | 14 days | Yes |
| 30 Mar | 1 | 1 day | Yes |
| 31 Mar | 0 | 1 day | No, already sent |
| 1 Apr | −1 | none | No: the deadline has passed |

If the scheduler did not run for a while, only the latest missed reminder is sent: with 10 days left and no earlier
reminders, the 14-day reminder is sent once and the 90- and 30-day reminders are skipped.

Each delivery is recorded under a unique key (contract, deadline type, deadline date, reminder day, recipient)
**before** the email is sent, so a reminder is never sent twice, even when runs overlap. A failed delivery is
retried on the next runs, up to three attempts in all; a delivery interrupted for more than an hour is retried as
well.
