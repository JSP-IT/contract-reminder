<?php

namespace App\Cashflow;

use App\Deadlines\ContractTerms;
use App\Deadlines\DeadlineCalculator;
use App\Enums\ContractStatus;
use App\Enums\RenewalType;
use App\Models\Contract;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The payments that a contract's value brings, for the cash flow of Business Suite (GET /api/suite/cashflow).
 *
 * - A contract with a value and a value period pays the value on its start date and then every month, quarter or year
 *   on the same day of the month (31 January, 28/29 February, 31 March …); a one-time value is paid on the start date.
 * - The payments stop at the contract's last day: the end date of a fixed-term contract or one renewed by decision, the
 *   end of the term at which notice ends an automatically renewing contract, or the end of the notice period of an
 *   indefinite one. An automatically renewing or indefinite contract without notice runs on. An archived contract stops
 *   on the day it was archived, if that is earlier. An ended contract stops at its last day; one whose last day is not
 *   known (it renewed automatically or was indefinite) has no payments unless it was archived.
 * - A draft made from another suite app (POST /api/suite/contract-drafts with a `source`) pays like a contract with
 *   its dates and value, so that the income of, say, an accepted quotation stays in the cash flow while the draft waits
 *   to be activated: the app it came from leaves its own record out once the draft has been made. Other drafts, and an
 *   archived draft, bring nothing: nothing says which app's record they stand for.
 * - The value is without VAT. With a VAT rate the payment is the value with the VAT added; without one, the value
 *   itself, with the VAT not known.
 */
final class ContractPayments
{
    public function __construct(private readonly DeadlineCalculator $calculator) {}

    /**
     * The days from $from to $to (both included) on which the contract's value is paid.
     *
     * @return list<CarbonImmutable>
     */
    public function dates(Contract $contract, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $period = $contract->value_period;
        $last = $this->lastDay($contract);
        if ($period === null || $last === false) {
            return [];
        }
        $start = $contract->start_date->startOfDay();
        $until = $last === null ? $to : $last->min($to);
        $months = $period->months();
        if ($months === null) {
            // Not betweenIncluded(), which turns the range around when the contract ended before $from.
            return $start->greaterThanOrEqualTo($from) && $start->lessThanOrEqualTo($until) ? [$start] : [];
        }

        // Starts a period before the month of $from, so that no payment in the range is skipped.
        $k = max(0, intdiv(($from->year - $start->year) * 12 + $from->month - $start->month, $months) - 1);
        $dates = [];
        $date = $start->addMonthsNoOverflow($k * $months);
        while ($date->lessThanOrEqualTo($until)) {
            if ($date->greaterThanOrEqualTo($from)) {
                $dates[] = $date;
            }
            $k++;
            $date = $start->addMonthsNoOverflow($k * $months);
        }

        return $dates;
    }

    /** The payment's id for the other apps: `contract:17:2027-02-01`, or `contract:17` for a one-time value. */
    public static function id(Contract $contract, CarbonImmutable $date): string
    {
        return 'contract:'.$contract->id.($contract->value_period?->months() === null ? '' : ':'.$date->toDateString());
    }

    /**
     * The last day of the period that the payment of $date is for: the day before the next payment, or the contract's
     * last day when that comes first. Null for a one-time value.
     */
    public function periodEnd(Contract $contract, CarbonImmutable $date): ?CarbonImmutable
    {
        $months = $contract->value_period?->months();
        if ($months === null) {
            return null;
        }
        // Counted from the start date, so that a payment on the last day of a short month does not move the next one.
        $start = $contract->start_date->startOfDay();
        $since = ($date->year - $start->year) * 12 + $date->month - $start->month;
        $end = $start->addMonthsNoOverflow($since + $months)->subDay();
        $last = $this->lastDay($contract);

        return $last instanceof CarbonImmutable ? $end->min($last) : $end;
    }

    /**
     * The contract's last day, after which it pays nothing: null when it runs on without an end, false when it brings
     * no payments at all.
     */
    public function lastDay(Contract $contract): CarbonImmutable|false|null
    {
        if ($contract->isDraft() && ($contract->source_app === null || $contract->isArchived())) {
            return false;
        }
        $last = match ($contract->renewal_type) {
            RenewalType::Fixed, RenewalType::Manual => $contract->end_date,
            RenewalType::Automatic, RenewalType::Indefinite => $this->noticeGiven($contract) ? $this->endAfterNotice($contract) : null,
        };
        $archived = $contract->archived_at === null
            ? null
            : CarbonImmutable::parse($contract->archived_at->setTimezone((string) config('app.timezone'))->toDateString())->startOfDay();
        if ($archived !== null) {
            $last = $last === null ? $archived : $last->min($archived);
        }

        return $last === null && $contract->status === ContractStatus::Ended ? false : $last;
    }

    /** Whether notice was given (or, for an ended contract, had been given before it ended). */
    private function noticeGiven(Contract $contract): bool
    {
        return $contract->status === ContractStatus::NoticeGiven
            || ($contract->status === ContractStatus::Ended && $contract->notice_given_on !== null);
    }

    /** The day on which an automatically renewing or indefinite contract ends after notice, as the deadlines show it. */
    private function endAfterNotice(Contract $contract): ?CarbonImmutable
    {
        $terms = new ContractTerms(
            $contract->start_date,
            $contract->end_date,
            $contract->renewal_type,
            $contract->renewal_period_months,
            $contract->notice_period,
            $contract->notice_unit,
            ContractStatus::NoticeGiven,
            $contract->notice_given_on,
        );

        return $this->calculator->schedule($terms, today())->endsOn;
    }

    /**
     * The payment of one period: the amount that moves (the value with the VAT added) and the VAT in it, or null when
     * the VAT rate is not known, as decimal strings with two decimals.
     *
     * @return array{amount: string, vat: string|null}
     */
    public static function payment(string $value, ?string $vatRate): array
    {
        $net = BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
        if ($vatRate === null) {
            return ['amount' => (string) $net, 'vat' => null];
        }
        $vat = $net->multipliedBy(BigDecimal::of($vatRate))->dividedBy(100, 2, RoundingMode::HalfUp);

        return ['amount' => (string) $net->plus($vat), 'vat' => (string) $vat];
    }
}
