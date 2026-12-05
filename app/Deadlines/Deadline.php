<?php

namespace App\Deadlines;

use App\Enums\DeadlineType;
use App\Enums\Urgency;
use Carbon\CarbonImmutable;

final readonly class Deadline
{
    public function __construct(
        public DeadlineType $type,
        public CarbonImmutable $date,
    ) {}

    public function urgency(CarbonImmutable $today): Urgency
    {
        return Urgency::for($this->date, $today);
    }

    /** Days from $today to the deadline; negative when it has passed. */
    public function daysFrom(CarbonImmutable $today): int
    {
        return (int) $today->startOfDay()->diffInDays($this->date, false);
    }
}
