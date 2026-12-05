<?php

namespace App\Deadlines;

use Carbon\CarbonImmutable;

/** The calculated state of a contract on a given day. */
final readonly class ContractSchedule
{
    /**
     * @param  list<Deadline>  $deadlines  Open deadlines, earliest first. Passed deadlines that still need attention are included.
     */
    public function __construct(
        public ?CarbonImmutable $termStart,
        public ?CarbonImmutable $termEnd,
        public ?CarbonImmutable $noticeDeadline,
        public ?CarbonImmutable $renewsOn,
        public ?CarbonImmutable $endsOn,
        public array $deadlines,
    ) {}

    public static function none(): self
    {
        return new self(null, null, null, null, null, []);
    }

    /** The deadline that needs attention first: the earliest one, passed or not. */
    public function next(): ?Deadline
    {
        return $this->deadlines[0] ?? null;
    }
}
