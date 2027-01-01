@props(['invoices'])
<ul {{ $attributes->class('space-y-1') }}>
    @foreach ($invoices as $invoice)
        <li><x-invoice-link :invoice="$invoice" /></li>
    @endforeach
</ul>
