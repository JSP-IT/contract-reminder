<?php

namespace App\Enums;

/** Whether a contract's value is money that the organisation pays or is paid. */
enum ValueDirection: string
{
    /** Paid by the organisation: a supplier, a lease, a licence. */
    case Cost = 'cost';

    /** Paid to the organisation: a customer contract. */
    case Income = 'income';

    public function label(): string
    {
        return __('enums.value_direction.'.$this->value);
    }

    /** The direction of the money in the suite's cash flow: `out` for a cost, `in` for income. */
    public function cashflow(): string
    {
        return $this === self::Income ? 'in' : 'out';
    }
}
