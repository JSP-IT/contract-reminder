<?php

namespace App\Http\Controllers;

use App\Documents\SuiteDocuments;
use App\Models\Contract;
use App\Models\TrackedDocument;
use App\Models\User;
use App\Tasks\SuiteTasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * "Add a document": a document that a contract requires, such as an insurance certificate or a licence, added to the
 * suite app that tracks documents' expiry (see App\Documents\SuiteDocuments). The form is on the contract's page
 * (`?document=add`); this sends it. Only with single sign-on and SUITE_DOCUMENTS_URL, for the people who may change the
 * contract, while it is not archived. Removing takes the link off the contract; the document stays in the other app.
 */
class TrackedDocumentController extends Controller
{
    public function store(Request $request, Contract $contract, SuiteDocuments $documents): RedirectResponse
    {
        abort_unless(SuiteDocuments::enabled(), 404);
        $user = $request->user();
        abort_unless($user instanceof User && SuiteDocuments::allowed($user, $contract), 403);

        $back = route('contracts.show', ['contract' => $contract, 'document' => 'add']).'#add-document';
        $validator = Validator::make($request->all(), [
            'target' => ['required', 'string', 'regex:/^[A-Za-z0-9_.:-]{1,80}$/'],
            'title' => ['required', 'string', 'max:'.SuiteDocuments::FIELD_MAX],
            'identifier' => ['nullable', 'string', 'max:'.SuiteDocuments::FIELD_MAX],
            'owner' => ['nullable', 'string', 'max:'.SuiteDocuments::FIELD_MAX],
            'expiry_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2199-12-31'],
            'key' => ['required', 'string', 'regex:'.SuiteDocuments::FORM_KEY],
        ], [], array_map(fn (mixed $label) => mb_strtolower((string) $label), [
            'target' => __('tracked.category'),
            'title' => __('tracked.name'),
            'identifier' => __('tracked.identifier'),
            'owner' => __('tracked.owner'),
            'expiry_date' => __('tracked.expiry'),
            'key' => __('tracked.form'),
        ]));
        if ($validator->fails()) {
            return redirect()->to($back)->withErrors($validator)->withInput($request->except('key'));
        }
        $data = $validator->validated();

        $result = $documents->add($request, $contract, [
            'target' => $data['target'],
            'title' => trim($data['title']),
            'identifier' => trim((string) ($data['identifier'] ?? '')),
            'owner' => trim((string) ($data['owner'] ?? '')),
            'expiry' => $data['expiry_date'] ?? null,
            'key' => $data['key'],
        ]);
        $document = $result['document'];
        if ($result['state'] !== SuiteTasks::OK || $document === null) {
            // A key used for other details is not sent again: the form gets a new one.
            $input = $result['state'] === SuiteDocuments::REUSED ? $request->except('key') : $request->all();

            return redirect()->to($back)->withInput($input)->with('document_failure', ['state' => $result['state'], 'issues' => $result['issues']]);
        }

        return redirect()->to(route('contracts.show', $contract).'#tracked-documents')
            ->with('status', __('tracked.added_done', ['app' => $document->appName(), 'title' => $document->title]));
    }

    public function destroy(Contract $contract, TrackedDocument $trackedDocument): RedirectResponse
    {
        Gate::authorize('update', $contract);
        abort_if($contract->isArchived(), 403);
        $trackedDocument->delete();

        return redirect()->to(route('contracts.show', $contract).'#tracked-documents')
            ->with('status', __('tracked.removed', ['app' => $trackedDocument->appName()]));
    }
}
