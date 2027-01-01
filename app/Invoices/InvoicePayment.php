<?php

namespace App\Invoices;

use Carbon\CarbonImmutable;

/** One payment of a contract that an invoice can be made of. */
final readonly class InvoicePayment
{
    /**
     * @param  string  $id  The same id as in the cash flow, such as `contract:17:2027-02-01`.
     * @param  CarbonImmutable|null  $until  The last day of the period, or null for a one-time payment.
     */
    public function __construct(public string $id, public CarbonImmutable $date, public ?CarbonImmutable $until) {}
}
