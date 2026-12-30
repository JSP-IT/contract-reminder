<?php

namespace App\Http\Controllers\Api;

use App\Cashflow\ContractPayments;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\User;
use App\Oidc\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/cashflow?from=YYYY-MM-DD&to=YYYY-MM-DD: the payments that the contracts' values bring from `from` to
 * `to`, for the forecast of Cashflow Planner in Business Suite. One item per payment, with the same permissions as
 * the contract pages: every role sees the values, and a confidential contract only its owner, its creator and the
 * administrators. See App\Cashflow\ContractPayments for which contracts pay and when. A contract that was made from a
 * record of another app, such as a quotation, tells it in `origin`, so that the same income is not counted twice.
 *
 * The endpoint follows the JSP-IT interoperability standard 1.0.0: errors are {"error", "message"} with the message in
 * the language of Accept-Language.
 */
class SuiteCashflowController extends SuiteController
{
    /** The longest range: `to` at most this many days after `from`. */
    public const MAX_DAYS_APART = 731;

    public const MAX_ITEMS = 2000;

    public function __invoke(Request $request, ContractPayments $payments): JsonResponse
    {
        $locale = $this->locale($request);
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $this->refusal($user, $locale);
        }
        $zone = (string) config('app.timezone');
        $from = self::date($request->query('from'), $zone);
        $to = self::date($request->query('to'), $zone);
        $invalid = $this->problem(400, 'invalid_range', __('sso.cashflow.invalid_range', ['max' => self::MAX_DAYS_APART], $locale));
        if ($from === null || $to === null) {
            return $invalid;
        }
        // Counted in calendar days (in UTC), so that a change to or from summer time does not count.
        $apart = (int) round(CarbonImmutable::parse($from->toDateString(), 'UTC')->diffInDays(CarbonImmutable::parse($to->toDateString(), 'UTC'), false));
        if ($apart < 0 || $apart > self::MAX_DAYS_APART) {
            return $invalid;
        }

        $currency = (string) config('app.currency');
        $rows = [];
        foreach ($this->contracts($user, $currency, $to) as $contract) {
            foreach ($this->items($contract, $payments, $from, $to) as $item) {
                $rows[] = ['sort' => [$item['date'], $item['id']], 'item' => $item];
            }
        }

        return $this->answer(['currency' => $currency, 'items' => self::sorted($rows, self::MAX_ITEMS)]);
    }

    /**
     * The contracts the person may see that have a value in the organisation's currency and a value period, and that
     * have started by the end of the range. Of the drafts, only those made from another suite app are included.
     *
     * @return iterable<Contract>
     */
    private function contracts(User $user, string $currency, CarbonImmutable $to): iterable
    {
        return Contract::query()
            ->visibleTo($user)
            ->where(fn (Builder $query) => $query->where('status', '!=', ContractStatus::Draft->value)->orWhereNotNull('source_app'))
            ->where('value_currency', $currency)
            ->where('value_amount', '>', 0)
            ->whereNotNull('value_period')
            ->where('start_date', '<=', $to->toDateString())
            ->with('partner')
            ->lazyById(200);
    }

    /** @return list<array{id: string, source: string, direction: string, date: string, amount: string, vat: string|null, title: string, counterparty: string, status: string, probability: null, url: string, origin?: array{app: string, source: string}}> */
    private function items(Contract $contract, ContractPayments $payments, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = $payments->dates($contract, $from, $to);
        if ($dates === []) {
            return [];
        }
        $source = 'contract:'.$contract->id;
        $recurring = $contract->value_period?->months() !== null;
        $payment = ContractPayments::payment((string) $contract->value_amount, $contract->value_vat_rate);
        $last = $payments->lastDay($contract);
        $status = match (true) {
            $contract->isDraft() => 'draft',
            $contract->status === ContractStatus::Ended || $contract->isArchived() => 'ended',
            $contract->status === ContractStatus::NoticeGiven || ($last instanceof CarbonImmutable && $last->lessThanOrEqualTo($to)) => 'ending',
            default => 'active',
        };
        $url = Settings::baseUrl().route('contracts.show', $contract, false);

        $origin = $contract->origin();

        return array_map(fn (CarbonImmutable $date) => [
            'id' => $recurring ? $source.':'.$date->toDateString() : $source,
            'source' => $source,
            'direction' => $contract->value_direction->cashflow(),
            'date' => $date->toDateString(),
            'amount' => $payment['amount'],
            'vat' => $payment['vat'],
            'title' => self::clip($contract->title, 160),
            'counterparty' => self::clip((string) $contract->partner?->name, 160),
            'status' => $status,
            'probability' => null,
            'url' => $url,
        ] + ($origin === null ? [] : ['origin' => $origin]), $dates);
    }

    /** The answer of person() (401, 403 or 503) in the shape of the interoperability standard. */
    private function refusal(JsonResponse $response, string $locale): JsonResponse
    {
        $challenge = $response->headers->get('WWW-Authenticate');
        $code = str_contains((string) $challenge, 'invalid_token') ? 'invalid_token' : 'unauthorized';

        return match ($response->getStatusCode()) {
            401 => $this->problem(401, $code, __('sso.drafts.errors.'.$code, [], $locale), $challenge),
            503 => $this->problem(503, 'unavailable', __('sso.drafts.errors.unavailable', [], $locale)),
            default => $this->problem(403, 'forbidden', __('sso.directory.forbidden', [], $locale)),
        };
    }

    private function problem(int $status, string $code, string $message, ?string $challenge = null): JsonResponse
    {
        $response = response()->json(['error' => $code, 'message' => $message], $status)->header('Cache-Control', 'no-store');

        return $challenge === null ? $response : $response->header('WWW-Authenticate', $challenge);
    }
}
