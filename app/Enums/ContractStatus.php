<?php

namespace App\Enums;

enum ContractStatus: string
{
    case Active = 'active';

    /** Notice of termination (or a decision not to renew) has been given; the contract runs until its end. */
    case NoticeGiven = 'notice_given';

    /** The contract has ended. No more deadlines or reminders. */
    case Ended = 'ended';

    public function label(): string
    {
        return __('enums.status.'.$this->value);
    }
}
