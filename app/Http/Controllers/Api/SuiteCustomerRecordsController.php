<?php

namespace App\Http\Controllers\Api;

use App\Models\Contract;
use App\Models\Partner;
use App\Oidc\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/customer-records?customer=&businessId=&refs=&limit=: the contracts of a customer, for the customer's page
 * in Customer Management. The customer's partners here are those that are linked to that customer, those with the same
 * business ID, and those told in `refs`, the other records that Customer Management knows to be the same customer: a
 * partner here, or one that is linked to that record of another app. A name alone is never enough. Read only, with the same permissions as the contract pages: a confidential
 * contract is given, and counted in `total`, only for its owner, its creator and the administrators.
 *
 * The endpoint follows the JSP-IT interoperability standard 1.0.0: errors are {"error", "message"} with the message in
 * the language of Accept-Language.
 */
class SuiteCustomerRecordsController extends SuiteController
{
    /** The app that owns the customers, and so the ids in `customer`. */
    public const CUSTOMERS = 'customer-management';

    public const DEFAULT_LIMIT = 20;

    public const MAX_LIMIT = 50;

    public const MAX_BUSINESS_ID = 50;

    public const MAX_REFS = 50;

    public function __invoke(Request $request): JsonResponse
    {
        $locale = $this->locale($request);
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $this->refusal($user, $locale);
        }

        $customer = $request->query('customer');
        if (! is_string($customer) || preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $customer) !== 1) {
            return $this->problem(400, 'validation', __('sso.customer_records.customer', [], $locale));
        }
        $businessId = $request->query('businessId') ?? '';
        if (! is_string($businessId) || ! mb_check_encoding($businessId, 'UTF-8') || mb_strlen($businessId) > self::MAX_BUSINESS_ID) {
            return $this->problem(400, 'validation', __('sso.customer_records.business_id', ['max' => self::MAX_BUSINESS_ID], $locale));
        }
        $refs = self::refs($request->query('refs') ?? '');
        if ($refs === null) {
            return $this->problem(400, 'validation', __('sso.customer_records.refs', ['max' => self::MAX_REFS], $locale));
        }
        $limit = $request->query('limit', (string) self::DEFAULT_LIMIT);
        if (! is_string($limit) || preg_match('/^\d{1,3}$/', $limit) !== 1 || (int) $limit < 1 || (int) $limit > self::MAX_LIMIT) {
            return $this->problem(400, 'validation', __('sso.directory.limit', ['max' => self::MAX_LIMIT], $locale));
        }

        $contracts = Contract::query()->visibleTo($user)->whereIntegerInRaw('partner_id', self::partners($customer, $businessId, $refs));
        $total = (clone $contracts)->count();
        $items = $contracts->orderByDesc('start_date')->orderByDesc('id')->limit((int) $limit)->get()
            ->map(fn (Contract $contract) => [
                'id' => 'contract:'.$contract->id,
                'kind' => 'contract',
                'title' => self::clip($contract->title, 200),
                'status' => $contract->isArchived() ? 'archived' : $contract->status->value,
                'statusText' => $contract->isArchived() ? __('contracts.archived', [], $locale) : __('enums.status.'.$contract->status->value, [], $locale),
                'date' => $contract->start_date->toDateString(),
                'url' => Settings::baseUrl().route('contracts.show', $contract, false),
            ])
            ->all();

        return $this->answer(['name' => __('app.name', [], $locale), 'total' => $total, 'items' => $items]);
    }

    /** @return list<string>|null The records of other apps as app/id, or null when the value is not valid. */
    private static function refs(mixed $value): ?array
    {
        if ($value === '') {
            return [];
        }
        $refs = is_string($value) ? array_values(array_unique(explode(',', $value))) : [];
        $valid = array_filter($refs, fn (string $ref) => preg_match('~^[a-z0-9-]{1,40}/[A-Za-z0-9_.:-]{1,80}$~D', $ref) === 1);

        return $refs === [] || count($refs) > self::MAX_REFS || count($valid) !== count($refs) ? null : $refs;
    }

    /**
     * @param  list<string>  $refs
     * @return list<int> The ids of the partners that are the customer.
     */
    private static function partners(string $customer, string $businessId, array $refs): array
    {
        $businessId = Partner::businessIdKey($businessId);
        $records = [self::CUSTOMERS.'/'.$customer, ...$refs];

        return Partner::query()->get(['id', 'business_id', 'source_app', 'source_id'])
            ->filter(fn (Partner $p) => in_array(Settings::clientId().'/partner:'.$p->id, $records, true)
                || in_array($p->source_app.'/'.$p->source_id, $records, true)
                || ($businessId !== '' && Partner::businessIdKey($p->business_id) === $businessId))
            ->map(fn (Partner $p) => $p->id)->values()->all();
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
