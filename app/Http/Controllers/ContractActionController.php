<?php

namespace App\Http\Controllers;

use App\Enums\ContractStatus;
use App\Enums\RenewalType;
use App\Models\Contract;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Status changes of a contract: notice given, renewal, end, reopening and archiving. */
class ContractActionController extends Controller
{
    /** Records that notice of termination was given (or, for a manual renewal, that the contract is not renewed). */
    public function giveNotice(Request $request, Contract $contract): RedirectResponse
    {
        Gate::authorize('update', $contract);
        abort_unless($contract->status === ContractStatus::Active && $contract->renewal_type->allowsNotice(), 409);

        $data = $request->validate([
            'notice_given_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$contract->start_date->toDateString(), 'before_or_equal:'.today()->addYear()->toDateString()],
        ]);
        $contract->update(['status' => ContractStatus::NoticeGiven, 'notice_given_on' => $data['notice_given_on']]);

        return back()->with('status', __('contracts.actions.notice_saved', ['date' => Format::date($contract->fresh()?->schedule()->endsOn)]));
    }

    /** Extends a fixed-term or manually renewed contract to a new end date. */
    public function renew(Request $request, Contract $contract): RedirectResponse
    {
        Gate::authorize('update', $contract);
        abort_unless(in_array($contract->renewal_type, [RenewalType::Fixed, RenewalType::Manual], true) && $contract->status !== ContractStatus::Ended, 409);

        $data = $request->validate([
            'end_date' => ['required', 'date_format:Y-m-d', 'after:'.$contract->end_date?->toDateString(), 'before_or_equal:2199-12-31'],
        ]);
        $contract->update(['end_date' => $data['end_date'], 'status' => ContractStatus::Active, 'notice_given_on' => null]);

        return back()->with('status', __('contracts.actions.renewed'));
    }

    public function end(Contract $contract): RedirectResponse
    {
        Gate::authorize('update', $contract);
        $contract->update(['status' => ContractStatus::Ended]);

        return back()->with('status', __('contracts.actions.ended'));
    }

    /** Makes an ended contract, or one with notice given, active again (for example when notice was withdrawn). */
    public function reopen(Contract $contract): RedirectResponse
    {
        Gate::authorize('update', $contract);
        $contract->update(['status' => ContractStatus::Active, 'notice_given_on' => null]);

        return back()->with('status', __('contracts.actions.reopened'));
    }

    public function archive(Contract $contract): RedirectResponse
    {
        Gate::authorize('update', $contract);
        $contract->archived_at = now();
        $contract->save();

        return redirect()->route('contracts.show', $contract)->with('status', __('contracts.actions.archived'));
    }

    public function restore(Contract $contract): RedirectResponse
    {
        Gate::authorize('update', $contract);
        $contract->archived_at = null;
        $contract->save();

        return redirect()->route('contracts.show', $contract)->with('status', __('contracts.actions.restored'));
    }
}
