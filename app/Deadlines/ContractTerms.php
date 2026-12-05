<?php

namespace App\Deadlines;

use App\Enums\ContractStatus;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use Carbon\CarbonImmutable;

/**
 * The date-related terms of a contract, independent of the database. All dates are calendar dates (time 00:00).
 */
final readonly class ContractTerms
{
    public CarbonImmutable $startDate;

    public ?CarbonImmutable $endDate;

    public ?CarbonImmutable $noticeGivenOn;

    public ?CarbonImmutable $reviewDate;

    public function __construct(
        CarbonImmutable $startDate,
        ?CarbonImmutable $endDate,
        public RenewalType $renewalType,
        public ?int $renewalPeriodMonths = null,
        public ?int $noticePeriod = null,
        public ?NoticeUnit $noticeUnit = null,
        public ContractStatus $status = ContractStatus::Active,
        ?CarbonImmutable $noticeGivenOn = null,
        ?CarbonImmutable $reviewDate = null,
    ) {
        $this->startDate = $startDate->startOfDay();
        $this->endDate = $endDate?->startOfDay();
        $this->noticeGivenOn = $noticeGivenOn?->startOfDay();
        $this->reviewDate = $reviewDate?->startOfDay();
    }

    public function hasNoticePeriod(): bool
    {
        return $this->noticePeriod !== null && $this->noticePeriod > 0 && $this->noticeUnit !== null;
    }

    /** The date that lies one notice period before $date (the last day on which notice can be given). */
    public function noticePeriodBefore(CarbonImmutable $date): CarbonImmutable
    {
        if (! $this->hasNoticePeriod()) {
            return $date;
        }

        return match ($this->noticeUnit) {
            null => $date,
            NoticeUnit::Days => $date->subDays($this->noticePeriod),
            NoticeUnit::Weeks => $date->subDays(7 * $this->noticePeriod),
            NoticeUnit::Months => $date->subMonthsNoOverflow($this->noticePeriod),
        };
    }

    /** The date that lies one notice period after $date (when a contract ends after notice given on $date). */
    public function noticePeriodAfter(CarbonImmutable $date): CarbonImmutable
    {
        if (! $this->hasNoticePeriod()) {
            return $date;
        }

        return match ($this->noticeUnit) {
            null => $date,
            NoticeUnit::Days => $date->addDays($this->noticePeriod),
            NoticeUnit::Weeks => $date->addDays(7 * $this->noticePeriod),
            NoticeUnit::Months => $date->addMonthsNoOverflow($this->noticePeriod),
        };
    }
}
