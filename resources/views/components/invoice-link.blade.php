@props(['invoice'])
@if ($invoice['url'] !== null)<a href="{{ $invoice['url'] }}" target="_blank" rel="noopener noreferrer">{{ $invoice['title'] }} <span class="sr-only">{{ __('app.opens_new_tab') }}</span><span aria-hidden="true">↗</span></a>@else{{ $invoice['title'] }}@endif
<span>({{ __('invoices.status.'.$invoice['status']) }})</span>
