<?php

namespace App\Deadlines;

use App\Models\Contract;

/** A deadline together with the contract it belongs to. */
final readonly class DeadlineItem
{
    public function __construct(
        public Contract $contract,
        public Deadline $deadline,
    ) {}
}
