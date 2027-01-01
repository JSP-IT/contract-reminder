@php
    use App\Cashflow\ContractPayments;
    use App\Documents\SuiteDocuments;
    use App\Invoices\SuiteInvoices;
    use App\Support\Format;
    use App\Tasks\SuiteTasks;
    $app = SuiteInvoices::appName();
    $failure = session('invoice_failure');
    $failure = is_array($failure) ? $failure : null;
    $draft = session('invoice_draft');
    $chosen = is_array(old('payments')) ? old('payments') : [];
    $oldKey = old('key');
    $formKey = is_string($oldKey) && preg_match(SuiteDocuments::FORM_KEY, $oldKey) === 1 ? $oldKey : SuiteDocuments::newFormKey();
    $signIn = $invoiceOffer?->state === SuiteTasks::SIGN_IN || ($failure['state'] ?? null) === SuiteTasks::SIGN_IN;
    $gross = ContractPayments::payment((string) $contract->value_amount, $contract->value_vat_rate)['amount'];
@endphp
<section id="invoice-payments" class="card" aria-labelledby="invoice-payments-heading" data-invoice-payments>
    <div class="space-y-4 px-5 py-4">
        <div>
            <h2 id="invoice-payments-heading">{{ __('invoices.title') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('invoices.intro', ['app' => $app]) }}</p>
        </div>

        @if (is_array($draft))
            <div class="alert-success alert" role="status" data-invoice-draft>
                <p>{{ __('invoices.made', ['app' => $app, 'title' => $draft['title']]) }}</p>
                @if ($draft['url'] !== null)
                    <p class="mt-1"><a href="{{ $draft['url'] }}" target="_blank" rel="noopener noreferrer">{{ __('invoices.open_draft') }} <span class="sr-only">{{ __('app.opens_new_tab') }}</span><span aria-hidden="true">↗</span></a></p>
                @endif
            </div>
        @endif

        @if ($contract->partner === null)
            <p class="alert-info alert">{{ __('invoices.no_partner') }}</p>
        @elseif ($invoiceOffer === null)
            <a href="{{ route('contracts.show', ['contract' => $contract, 'invoice' => 'choose']) }}#invoice-payments" class="btn btn-secondary" data-choose-payments>{{ __('invoices.choose_payments') }}</a>
        @else
            @if ($contract->is_confidential)
                <p class="alert-warning alert">{{ __('invoices.confidential', ['app' => $app]) }}</p>
            @endif
            @if ($signIn)
                <div class="alert-warning alert" role="status">
                    <p>{{ __('invoices.sign_in', ['app' => $app]) }}</p>
                    <a href="{{ route('oidc.login', ['next' => route('contracts.show', ['contract' => $contract, 'invoice' => 'choose'], false)]) }}" class="btn btn-secondary btn-sm mt-2">{{ __('tasks.sign_in_link') }}</a>
                </div>
            @elseif ($failure !== null)
                <div class="alert-error alert" role="alert" data-invoice-failure="{{ $failure['state'] }}">
                    <p>{{ match ($failure['state']) {
                        'choose' => __('invoices.errors.choose'),
                        'gone' => __('invoices.errors.gone'),
                        SuiteInvoices::INVOICED => __('invoices.errors.invoiced', ['app' => $app]),
                        SuiteInvoices::REJECTED => __('invoices.errors.rejected', ['app' => $app]),
                        SuiteTasks::FORBIDDEN => __('invoices.errors.forbidden', ['app' => $app]),
                        SuiteTasks::UNSUPPORTED => __('invoices.errors.unsupported', ['app' => $app]),
                        default => __('invoices.errors.failed', ['app' => $app]),
                    } }}</p>
                    @if ($failure['existing'] !== [])
                        <x-invoice-list :invoices="$failure['existing']" class="mt-1" />
                    @endif
                    @if ($failure['issues'] !== [])
                        <ul class="mt-1 list-disc pl-5">
                            @foreach ($failure['issues'] as $issue)
                                <li>{{ $issue }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            @if ($invoiceOffer->state !== SuiteTasks::OK && ! $signIn)
                <p class="alert-info alert" role="status" data-invoice-state="{{ $invoiceOffer->state }}">{{ match ($invoiceOffer->state) {
                    SuiteTasks::FORBIDDEN => __('invoices.no_access', ['app' => $app]),
                    SuiteTasks::UNSUPPORTED => __('invoices.errors.unsupported', ['app' => $app]),
                    default => __('invoices.unavailable', ['app' => $app]),
                } }}</p>
            @endif
            @if ($invoiceOffer->origin !== [])
                <div class="alert-warning alert" data-origin-invoices>
                    <p>{{ __('invoices.origin', ['source' => $contract->sourceText()]) }}</p>
                    <x-invoice-list :invoices="$invoiceOffer->origin" class="mt-1" />
                </div>
            @endif
        @endif
    </div>

    @if ($invoiceOffer !== null && $invoiceOffer->state === SuiteTasks::OK)
        @if ($invoiceOffer->payments === [])
            <p class="border-t border-slate-200 px-5 py-4 text-sm">{{ __('invoices.none', ['back' => SuiteInvoices::MONTHS_BACK, 'ahead' => SuiteInvoices::MONTHS_AHEAD]) }}</p>
        @else
            <form method="POST" action="{{ route('contracts.invoice-drafts.store', $contract) }}" class="border-t border-slate-200">
                @csrf
                <input type="hidden" name="key" value="{{ $formKey }}">
                <fieldset>
                    <legend class="sr-only">{{ __('invoices.payments') }}</legend>
                    <ul class="divide-y divide-slate-100">
                        @foreach ($invoiceOffer->payments as $payment)
                            @php($invoice = $invoiceOffer->invoiced[$payment->id] ?? null)
                            <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3 text-sm" data-payment="{{ $payment->id }}">
                                @if ($invoice === null)
                                    <label class="flex items-center gap-3">
                                        <input type="checkbox" name="payments[]" value="{{ $payment->id }}" @checked(in_array($payment->id, $chosen, true))>
                                        <span>
                                            <span class="font-medium">{{ SuiteInvoices::period($payment) }}</span>
                                            @if ($payment->date->greaterThan($today))
                                                <span class="text-slate-600">· {{ __('invoices.coming') }}</span>
                                            @endif
                                        </span>
                                    </label>
                                @else
                                    <span>
                                        <span class="font-medium">{{ SuiteInvoices::period($payment) }}</span>
                                        <span class="block text-slate-600" data-payment-invoice>{{ __('invoices.on_invoice') }}
                                            <x-invoice-link :invoice="$invoice" /></span>
                                    </span>
                                @endif
                                <span class="text-right whitespace-nowrap">{{ Format::money($contract->value_amount, $contract->value_currency) }}
                                    @if ($contract->value_vat_rate !== null && (float) $contract->value_vat_rate > 0)
                                        <span class="block text-xs text-slate-600">{{ __('invoices.with_vat', ['amount' => Format::money($gross, $contract->value_currency)]) }}</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </fieldset>
                <div class="space-y-3 border-t border-slate-200 px-5 py-4">
                    <p class="text-sm text-slate-600">{{ __('invoices.range', ['back' => SuiteInvoices::MONTHS_BACK, 'ahead' => SuiteInvoices::MONTHS_AHEAD]) }}
                        @if ($contract->value_vat_rate === null){{ __('invoices.no_vat_rate', ['app' => $app]) }}@endif</p>
                    <div class="flex flex-wrap gap-2">
                        @if ($invoiceOffer->usable())
                            <button type="submit" class="btn btn-primary">{{ __('invoices.confirm') }}</button>
                        @endif
                        <a href="{{ route('contracts.show', $contract) }}#invoice-payments" class="btn btn-secondary">{{ $invoiceOffer->usable() ? __('app.cancel') : __('invoices.close') }}</a>
                    </div>
                </div>
            </form>
        @endif
        @if ($invoiceOffer->others !== [])
            <div class="border-t border-slate-200 px-5 py-4" data-other-invoices>
                <h3 class="text-sm font-semibold">{{ __('invoices.others') }}</h3>
                <x-invoice-list :invoices="$invoiceOffer->others" class="mt-2 text-sm" />
            </div>
        @endif
    @endif
</section>
