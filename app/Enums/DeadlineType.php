<?php

namespace App\Enums;

enum DeadlineType: string
{
    /** Last day to give notice of termination before an automatic renewal. */
    case Notice = 'notice';

    /** Last day to decide on and agree a renewal of a manually renewed contract. */
    case Decision = 'decision';

    /** The day an automatically renewing contract starts its next term. Informational. */
    case Renewal = 'renewal';

    /** The last day of the contract. */
    case Expiry = 'expiry';

    /** A review date chosen by the user, for example for a price review. */
    case Review = 'review';

    public function label(): string
    {
        return __('enums.deadline_type.'.$this->value);
    }

    /** Whether reminders are sent for this kind of deadline. Renewals are the consequence of a missed notice deadline. */
    public function isRemindable(): bool
    {
        return $this !== self::Renewal;
    }
}
