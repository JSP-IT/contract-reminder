<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Support\Csv;
use App\Support\Format;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV export of the contract list with the current filters. Notes and document locations are left out; confidential
 * contracts are included only for users who may see them.
 */
class ContractExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $filters = ContractController::filters($request);
        $query = ContractController::filteredQuery($request->user(), $filters)->with(['partner', 'category', 'owner']);
        $delimiter = Csv::delimiterFor(app()->getLocale());
        $filename = 'contracts-'.today()->toDateString().'.csv';

        return response()->streamDownload(function () use ($query, $delimiter) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // UTF-8 byte order mark, so that spreadsheet programs detect the encoding.
            Csv::write($out, [
                __('contracts.fields.id'), __('contracts.fields.title'), __('contracts.fields.reference'),
                __('contracts.fields.partner'), __('contracts.fields.category'), __('contracts.fields.owner'),
                __('contracts.fields.status'), __('contracts.fields.renewal_type'), __('contracts.fields.start_date'),
                __('contracts.fields.end_date'), __('contracts.fields.current_term_end'), __('contracts.fields.renewal_period_months'),
                __('contracts.fields.notice_period'), __('contracts.fields.notice_deadline'), __('contracts.fields.next_deadline'),
                __('contracts.fields.next_deadline_on'), __('contracts.fields.value_amount'), __('contracts.fields.value_currency'),
                __('contracts.fields.value_period'), __('contracts.fields.value_direction'), __('contracts.fields.value_vat_rate'),
                __('contracts.fields.is_confidential'), __('contracts.fields.archived'),
            ], $delimiter);
            $decimal = fn (?string $number) => $number !== null && $delimiter === ';' ? str_replace('.', ',', $number) : $number;

            $query->chunk(200, function ($contracts) use ($out, $delimiter, $decimal) {
                /** @var Contract $c */
                foreach ($contracts as $c) {
                    Csv::write($out, [
                        $c->id, $c->title, $c->reference, $c->partner?->name, $c->category?->name, $c->owner?->name,
                        $c->status->label(), $c->renewal_type->label(), Format::iso($c->start_date), Format::iso($c->end_date),
                        Format::iso($c->current_term_end), $c->renewal_period_months,
                        $c->notice_period !== null ? $c->notice_unit?->label($c->notice_period) : '',
                        Format::iso($c->notice_deadline), $c->next_deadline_type?->label(), Format::iso($c->next_deadline_on),
                        $decimal($c->value_amount), $c->value_currency, $c->value_period?->label(),
                        $c->value_amount !== null ? $c->value_direction->label() : '', $decimal($c->value_vat_rate),
                        $c->is_confidential ? __('app.yes') : __('app.no'), $c->isArchived() ? __('app.yes') : __('app.no'),
                    ], $delimiter);
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
