<?php

namespace App\Deadlines;

use App\Enums\ContractStatus;
use App\Enums\DeadlineType;
use App\Enums\RenewalType;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Calculates contract terms, notice deadlines and renewal dates. The rules are documented in docs/deadlines.md.
 *
 * - Terms of an automatically renewing contract follow each other without gaps: a renewal term starts the day after
 *   the previous one ends and lasts the renewal period. Term n ends on (end date + 1 day + n × period) − 1 day, with
 *   month arithmetic that never overflows into the next month (31 January + 1 month = 28/29 February).
 * - The notice deadline is the last day on which notice can be given: the term end minus the notice period, with the
 *   same month arithmetic.
 * - Deadlines that have passed stay in the schedule while they still need attention (an expired contract that has
 *   not been marked as ended, a missed notice deadline before the renewal date, a passed review date).
 */
final class DeadlineCalculator
{
    /** Upper bound for term iterations: 100 years of monthly renewals. */
    private const MAX_TERMS = 1200;

    public function schedule(ContractTerms $terms, CarbonImmutable $today): ContractSchedule
    {
        $today = $today->startOfDay();
        // An ended contract has no more deadlines, and a draft none yet.
        if (! $terms->status->isRunning()) {
            return ContractSchedule::none();
        }

        $schedule = match ($terms->renewalType) {
            RenewalType::Fixed => $this->fixed($terms),
            RenewalType::Manual => $this->manual($terms),
            RenewalType::Automatic => $this->automatic($terms, $today),
            RenewalType::Indefinite => $this->indefinite($terms),
        };

        return $this->withReview($schedule, $terms);
    }

    /**
     * All deadlines between $from and $to (inclusive), including those of future and past renewal terms. Used by the
     * calendar.
     *
     * @return list<Deadline>
     */
    public function between(ContractTerms $terms, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $from = $from->startOfDay();
        $to = $to->startOfDay();
        if (! $terms->status->isRunning()) {
            return [];
        }

        $deadlines = [];
        if ($terms->renewalType === RenewalType::Automatic && $terms->endDate !== null) {
            $lastTerm = $terms->status === ContractStatus::NoticeGiven ? $this->terminatingTerm($terms) : null;
            for ($n = 0; $n <= self::MAX_TERMS; $n++) {
                $end = $this->termEnd($terms, $n);
                if ($lastTerm !== null && $n === $lastTerm) {
                    $deadlines[] = new Deadline(DeadlineType::Expiry, $end);
                    break;
                }

                $notice = $terms->hasNoticePeriod() ? $terms->noticePeriodBefore($end) : null;
                $renewal = $end->addDay();
                if (($notice ?? $renewal)->greaterThan($to)) {
                    break;
                }

                if ($notice !== null) {
                    $deadlines[] = new Deadline(DeadlineType::Notice, $notice);
                }
                $deadlines[] = new Deadline(DeadlineType::Renewal, $renewal);
            }

            if ($terms->reviewDate !== null) {
                $deadlines[] = new Deadline(DeadlineType::Review, $terms->reviewDate);
            }
        } else {
            $deadlines = $this->schedule($terms, $from)->deadlines;
        }

        $inRange = array_filter($deadlines, fn (Deadline $d) => $d->date->betweenIncluded($from, $to));

        return $this->sorted(array_values($inRange));
    }

    /** End of term $n of an automatically renewing contract (term 0 ends on the end date). */
    public function termEnd(ContractTerms $terms, int $n): CarbonImmutable
    {
        $end = $terms->endDate ?? throw new LogicException('An automatically renewing contract needs an end date.');
        if ($n === 0) {
            return $end;
        }

        $months = $n * max(1, (int) $terms->renewalPeriodMonths);

        return $end->addDay()->addMonthsNoOverflow($months)->subDay();
    }

    private function termStart(ContractTerms $terms, int $n): CarbonImmutable
    {
        return $n === 0 ? $terms->startDate : $this->termEnd($terms, $n - 1)->addDay();
    }

    private function fixed(ContractTerms $terms): ContractSchedule
    {
        $end = $terms->endDate;
        if ($end === null) {
            return ContractSchedule::none();
        }

        return new ContractSchedule($terms->startDate, $end, null, null, $end, [new Deadline(DeadlineType::Expiry, $end)]);
    }

    private function manual(ContractTerms $terms): ContractSchedule
    {
        $end = $terms->endDate;
        if ($end === null) {
            return ContractSchedule::none();
        }

        $deadlines = [];
        $decision = null;
        if ($terms->status === ContractStatus::Active && $terms->hasNoticePeriod()) {
            $decision = $terms->noticePeriodBefore($end);
            $deadlines[] = new Deadline(DeadlineType::Decision, $decision);
        }
        $deadlines[] = new Deadline(DeadlineType::Expiry, $end);

        return new ContractSchedule($terms->startDate, $end, $decision, null, $end, $deadlines);
    }

    private function automatic(ContractTerms $terms, CarbonImmutable $today): ContractSchedule
    {
        if ($terms->endDate === null) {
            return ContractSchedule::none();
        }

        if ($terms->status === ContractStatus::NoticeGiven) {
            $n = $this->terminatingTerm($terms);
            $end = $this->termEnd($terms, $n);

            return new ContractSchedule($this->termStart($terms, $n), $end, null, null, $end, [new Deadline(DeadlineType::Expiry, $end)]);
        }

        // The current term is the first one that has not ended before today.
        $n = 0;
        while ($n < self::MAX_TERMS && $this->termEnd($terms, $n)->lessThan($today)) {
            $n++;
        }

        $end = $this->termEnd($terms, $n);
        $renewsOn = $end->addDay();
        $deadlines = [];
        $notice = null;
        if ($terms->hasNoticePeriod()) {
            $notice = $terms->noticePeriodBefore($end);
            $deadlines[] = new Deadline(DeadlineType::Notice, $notice);
        }
        $deadlines[] = new Deadline(DeadlineType::Renewal, $renewsOn);

        return new ContractSchedule($this->termStart($terms, $n), $end, $notice, $renewsOn, null, $deadlines);
    }

    private function indefinite(ContractTerms $terms): ContractSchedule
    {
        if ($terms->status === ContractStatus::NoticeGiven && $terms->noticeGivenOn !== null) {
            $end = $terms->noticePeriodAfter($terms->noticeGivenOn);

            return new ContractSchedule($terms->startDate, $end, null, null, $end, [new Deadline(DeadlineType::Expiry, $end)]);
        }

        return new ContractSchedule($terms->startDate, null, null, null, null, []);
    }

    /**
     * The term at the end of which an automatically renewing contract ends after notice: the first term whose notice
     * deadline is on or after the day notice was given. Notice given after a notice deadline ends the following term.
     */
    private function terminatingTerm(ContractTerms $terms): int
    {
        $givenOn = $terms->noticeGivenOn;
        if ($givenOn === null) {
            return 0;
        }

        for ($n = 0; $n < self::MAX_TERMS; $n++) {
            if ($terms->noticePeriodBefore($this->termEnd($terms, $n))->greaterThanOrEqualTo($givenOn)) {
                return $n;
            }
        }

        return self::MAX_TERMS;
    }

    private function withReview(ContractSchedule $schedule, ContractTerms $terms): ContractSchedule
    {
        if ($terms->reviewDate === null) {
            return $schedule;
        }

        $deadlines = $schedule->deadlines;
        $deadlines[] = new Deadline(DeadlineType::Review, $terms->reviewDate);

        return new ContractSchedule(
            $schedule->termStart,
            $schedule->termEnd,
            $schedule->noticeDeadline,
            $schedule->renewsOn,
            $schedule->endsOn,
            $this->sorted($deadlines),
        );
    }

    /**
     * @param  list<Deadline>  $deadlines
     * @return list<Deadline>
     */
    private function sorted(array $deadlines): array
    {
        $order = array_flip(array_map(fn (DeadlineType $t) => $t->value, DeadlineType::cases()));
        usort($deadlines, fn (Deadline $a, Deadline $b) => [$a->date->getTimestamp(), $order[$a->type->value]] <=> [$b->date->getTimestamp(), $order[$b->type->value]]);

        return $deadlines;
    }
}
