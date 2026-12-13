<?php

namespace App\Drafts;

use App\Enums\ContractStatus;
use App\Enums\RenewalType;
use App\Enums\ValueDirection;
use App\Models\Contract;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Contract drafts that other apps of JSP-IT Business Suite make (POST /api/suite/contract-drafts), for example from an
 * accepted quotation in Quotation Calculator. A draft is an ordinary contract with the status `draft`: it has no
 * deadlines and sends no reminders until someone checks its terms and activates it. The caller owns it and created it,
 * exactly as if they had added it on the contract form.
 *
 * The other party becomes the contract's partner: an existing partner when one matches (see partner()), otherwise a new
 * one with the details given. An existing partner is never changed.
 */
final class ContractDrafts
{
    /** The draft that the person made earlier with the same idempotency key, if it still exists. */
    public function earlier(User $user, string $key): ?Contract
    {
        return Contract::query()->with('partner')->where('idempotency_user_id', $user->id)->where('idempotency_key', $key)->first();
    }

    /**
     * Makes the draft and its partner in one transaction. A draft with an end date is a fixed-term contract, one
     * without an end date an indefinite one; the person sets the real renewal terms before activating it.
     *
     * @param  array{title: string, reference: ?string, partner: array{name: string, business_id: ?string, contact_person: ?string, email: ?string, phone: ?string, address: ?string}|null, start_date: string, end_date: ?string, value: array{amount: string, currency: string, period: string}|null, notes: ?string, source: array{app: string, title: ?string, url: ?string}|null}  $input
     */
    public function create(User $caller, array $input, ?string $key, ?string $fingerprint): Contract
    {
        return DB::transaction(function () use ($caller, $input, $key, $fingerprint) {
            $partner = $input['partner'] === null ? null : $this->partner($input['partner']);
            $contract = new Contract([
                'title' => $input['title'],
                'reference' => $input['reference'],
                'partner_id' => $partner?->id,
                'owner_id' => $caller->id,
                'status' => ContractStatus::Draft,
                'renewal_type' => $input['end_date'] === null ? RenewalType::Indefinite : RenewalType::Fixed,
                'start_date' => $input['start_date'],
                'end_date' => $input['end_date'],
                'value_amount' => $input['value']['amount'] ?? null,
                'value_currency' => $input['value']['currency'] ?? null,
                'value_period' => $input['value']['period'] ?? null,
                // The other party is a customer: a draft comes from a sale such as an accepted quotation. The person
                // can change it on the form before activating the draft.
                'value_direction' => ValueDirection::Income,
                'notes' => $input['notes'],
            ]);
            $contract->forceFill([
                'created_by' => $caller->id,
                'source_app' => $input['source']['app'] ?? null,
                'source_title' => $input['source']['title'] ?? null,
                'source_url' => $input['source']['url'] ?? null,
                'idempotency_key' => $key,
                'idempotency_user_id' => $key === null ? null : $caller->id,
                'idempotency_fingerprint' => $key === null ? null : $fingerprint,
            ])->save();

            return $contract->setRelation('partner', $partner);
        });
    }

    /**
     * The partner for the other party: the first partner (by id) with the same business ID, compared without spaces
     * and case; otherwise the first partner with the same name, compared without case and extra spaces, whose business
     * ID is empty or the same; otherwise a new partner with the details. Partners of the example data are never used.
     *
     * @param  array{name: string, business_id: ?string, contact_person: ?string, email: ?string, phone: ?string, address: ?string}  $details
     */
    public function partner(array $details): Partner
    {
        $businessId = self::businessId($details['business_id']);
        $name = self::name($details['name']);
        $partners = Partner::query()->where('demo', false)->orderBy('id')->get(['id', 'name', 'business_id']);

        $match = ($businessId === '' ? null : $partners->first(fn (Partner $p) => self::businessId($p->business_id) === $businessId))
            ?? $partners->first(fn (Partner $p) => self::name($p->name) === $name
                && in_array(self::businessId($p->business_id), ['', $businessId], true));
        if ($match !== null) {
            return Partner::query()->findOrFail($match->id);
        }

        return Partner::query()->create($details);
    }

    private static function businessId(?string $value): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', (string) $value));
    }

    private static function name(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }
}
