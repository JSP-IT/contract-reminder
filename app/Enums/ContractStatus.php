<?php

namespace App\Enums;

enum ContractStatus: string
{
    /**
     * Not yet in force here: made from another app (for example an accepted quotation in Quotation Calculator) and
     * waiting for someone to check its terms and activate it. A draft has no deadlines and sends no reminders.
     */
    case Draft = 'draft';

    case Active = 'active';

    /** Notice of termination (or a decision not to renew) has been given; the contract runs until its end. */
    case NoticeGiven = 'notice_given';

    /** The contract has ended. No more deadlines or reminders. */
    case Ended = 'ended';

    public function label(): string
    {
        return __('enums.status.'.$this->value);
    }

    /** Whether the contract is in force: it has deadlines and reminders. */
    public function isRunning(): bool
    {
        return in_array($this, self::running(), true);
    }

    /**
     * The statuses of contracts in force, with deadlines and reminders.
     *
     * @return list<self>
     */
    public static function running(): array
    {
        return [self::Active, self::NoticeGiven];
    }

    /**
     * The stored values of running(), for queries.
     *
     * @return list<string>
     */
    public static function runningValues(): array
    {
        return array_map(fn (self $status) => $status->value, self::running());
    }
}
