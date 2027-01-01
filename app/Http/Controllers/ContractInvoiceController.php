<?php

namespace App\Http\Controllers;

use App\Documents\SuiteDocuments;
use App\Invoices\SuiteInvoices;
use App\Models\Contract;
use App\Models\User;
use App\Tasks\SuiteTasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * An invoice draft of the chosen payments of a contract in the suite app that makes invoices (see
 * App\Invoices\SuiteInvoices). The form is on the contract's page (`?invoice=choose`). Only with single sign-on and
 * SUITE_INVOICE_DRAFT_URL, for the people who may change the contract, while it brings income in euros.
 */
class ContractInvoiceController extends Controller
{
    public function store(Request $request, Contract $contract, SuiteInvoices $invoices): RedirectResponse
    {
        abort_unless(SuiteInvoices::enabled(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && SuiteInvoices::allowed($user, $contract), 403);

        $back = redirect()->to(route('contracts.show', ['contract' => $contract, 'invoice' => 'choose']).'#invoice-payments');
        $contract->loadMissing('partner');
        if ($contract->partner === null) {
            return $back;
        }
        $given = $request->input('payments');
        $given = array_values(array_unique(array_filter(is_array($given) ? $given : [], 'is_string')));
        $chosen = array_values(array_filter($invoices->payments($contract), fn ($payment) => in_array($payment->id, $given, true)));
        // A payment that is no longer offered: the contract was changed after the form was opened.
        if ($chosen === [] || count($chosen) !== count($given)) {
            return $back->withInput()->with('invoice_failure', ['state' => $given === [] ? 'choose' : 'gone', 'existing' => [], 'issues' => []]);
        }
        $key = $request->input('key');
        $key = is_string($key) && preg_match(SuiteDocuments::FORM_KEY, $key) === 1 ? $key : SuiteDocuments::newFormKey();

        $result = $invoices->send($request, $contract, $chosen, $key);
        if ($result['state'] !== SuiteTasks::OK) {
            return $back->withInput(['payments' => $given, 'key' => $key])
                ->with('invoice_failure', ['state' => $result['state'], 'existing' => $result['existing'], 'issues' => $result['issues']]);
        }

        return $back->with('invoice_draft', $result['draft']);
    }
}
