<?php

namespace App\Invoices;

use App\Tasks\SuiteTasks;

/** The payments of a contract, and which of them are on an invoice as the app that makes the invoices told. */
final readonly class InvoiceOffer
{
    /**
     * @param  string  $state  SuiteTasks::OK, or why it is not known what has been invoiced.
     * @param  list<InvoicePayment>  $payments  The newest first.
     * @param  array<string, array{id: string, title: string, status: string, url: string|null}>  $invoiced  The newest invoice of each invoiced payment, by the payment's id.
     * @param  list<array{id: string, title: string, status: string, url: string|null}>  $others  The contract's invoices for payments that are not in the list.
     * @param  list<array{id: string, title: string, status: string, url: string|null}>  $origin  The invoices made of the record that the contract was made from.
     */
    public function __construct(
        public string $state,
        public array $payments,
        public array $invoiced = [],
        public array $others = [],
        public array $origin = [],
    ) {}

    /** Whether there is something to choose from: only when it is known what has been invoiced. */
    public function usable(): bool
    {
        return $this->state === SuiteTasks::OK && array_filter($this->payments, fn (InvoicePayment $payment) => ! isset($this->invoiced[$payment->id])) !== [];
    }
}
