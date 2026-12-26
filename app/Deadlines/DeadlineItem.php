<?php

namespace App\Deadlines;

use App\Models\Contract;
use Carbon\CarbonImmutable;

/** A deadline together with the contract it belongs to. */
final readonly class DeadlineItem
{
    public function __construct(
        public Contract $contract,
        public Deadline $deadline,
    ) {}

    /**
     * Whether the deadline still needs attention: it is one that DeadlineBoard::open() lists and the dashboard counts.
     * The calendar also has the notice deadlines of terms that have been renewed since, and those of later terms.
     */
    public function isOpen(CarbonImmutable $today): bool
    {
        foreach ($this->contract->schedule($today)->deadlines as $open) {
            if ($open->type === $this->deadline->type && $open->date->equalTo($this->deadline->date)) {
                return true;
            }
        }

        return false;
    }
}
