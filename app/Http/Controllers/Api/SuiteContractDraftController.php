<?php

namespace App\Http\Controllers\Api;

use App\Drafts\ContractDrafts;
use App\Enums\ValuePeriod;
use App\Models\Contract;
use App\Oidc\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * POST /api/suite/contract-drafts: another app of Business Suite, such as Quotation Calculator for an accepted
 * quotation, makes a contract draft here as the signed-in person. Editors and administrators only, as on the contract
 * form. The answer gives the draft's id and address, so that the other app can link to it, and the draft links back
 * to its source. See App\Drafts\ContractDrafts.
 *
 * The endpoint follows the JSP-IT interoperability standard 1.0.0: errors are {"error", "message"} with the message in
 * the language of Accept-Language, and an Idempotency-Key makes a retry safe: the same key with the same request gives
 * the draft made earlier (200, Idempotent-Replayed: true), the same key with another request 422.
 */
class SuiteContractDraftController extends SuiteController
{
    public const PATH = '/api/suite/contract-drafts';

    private const KEY = '/^[A-Za-z0-9_.:-]{1,80}$/';

    /** @var list<array{path: string, message: string}> */
    private array $issues = [];

    private string $language = 'en';

    public function store(Request $request, ContractDrafts $drafts): JsonResponse
    {
        $this->language = $this->locale($request);
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $this->refusal($user);
        }
        if (! Gate::forUser($user)->allows('create', Contract::class)) {
            return $this->problem(403, 'forbidden');
        }

        $key = $request->header('Idempotency-Key');
        if ($key !== null && preg_match(self::KEY, $key) !== 1) {
            return $this->problem(400, 'validation', [['path' => 'Idempotency-Key', 'message' => $this->issue('key')]]);
        }
        if (! $request->isJson() || ! ($body = json_decode($request->getContent())) instanceof \stdClass) {
            return $this->problem(400, 'invalid_json');
        }
        $input = $this->input((array) $body);
        if ($input === null) {
            return $this->problem(400, 'validation', $this->issues);
        }
        $fingerprint = self::fingerprint($input);

        if ($key !== null && ($earlier = $drafts->earlier($user, $key)) !== null) {
            return $this->replay($earlier, $input);
        }

        try {
            $contract = $drafts->create($user, $input, $key, $fingerprint);
        } catch (UniqueConstraintViolationException $e) {
            // The same key from the same person at the same time: the other request made the draft.
            $earlier = $key === null ? null : $drafts->earlier($user, $key);
            if ($earlier === null) {
                throw $e;
            }

            return $this->replay($earlier, $input);
        }

        return $this->draft($contract, 201);
    }

    /** @param array<string, mixed> $input */
    private static function fingerprint(array $input): string
    {
        return hash('sha256', 'POST '.self::PATH."\n".json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $input */
    private function replay(Contract $contract, array $input): JsonResponse
    {
        // The draft was made before the other app told the ids of its records: that alone is not another request.
        if ($contract->source_id === null && is_array($input['source'])) {
            unset($input['source']['id']);
        }
        $fingerprints = [self::fingerprint($input)];
        if (is_array($input['partner'])) {
            unset($input['partner']['app'], $input['partner']['id']);
            $fingerprints[] = self::fingerprint($input);
        }
        if (! in_array($contract->idempotency_fingerprint, $fingerprints, true)) {
            return $this->problem(422, 'idempotency_key_reused');
        }

        return $this->draft($contract, 200)->header('Idempotent-Replayed', 'true');
    }

    private function draft(Contract $contract, int $status): JsonResponse
    {
        $partner = $contract->partner;

        return $this->answer(['draft' => [
            'id' => 'contract:'.$contract->id,
            'title' => $contract->title,
            'status' => $contract->status->value,
            'url' => Settings::baseUrl().route('contracts.show', $contract, false),
            'partner' => $partner === null ? null : ['id' => 'partner:'.$partner->id, 'name' => $partner->name],
        ]])->setStatusCode($status);
    }

    /** The answer of person() (401, 403 or 503) in the shape of the interoperability standard. */
    private function refusal(JsonResponse $response): JsonResponse
    {
        $challenge = $response->headers->get('WWW-Authenticate');

        return match ($response->getStatusCode()) {
            401 => $this->problem(401, str_contains((string) $challenge, 'invalid_token') ? 'invalid_token' : 'unauthorized', challenge: $challenge),
            503 => $this->problem(503, 'unavailable'),
            default => $this->problem(403, 'forbidden'),
        };
    }

    /** @param list<array{path: string, message: string}> $issues */
    private function problem(int $status, string $code, array $issues = [], ?string $challenge = null): JsonResponse
    {
        $body = ['error' => $code, 'message' => __('sso.drafts.errors.'.$code, [], $this->language)];
        if ($issues !== []) {
            $body['issues'] = $issues;
        }
        $response = response()->json($body, $status)->header('Cache-Control', 'no-store');

        return $challenge === null ? $response : $response->header('WWW-Authenticate', $challenge);
    }

    /** @param array<string, mixed> $replace */
    private function issue(string $kind, array $replace = []): string
    {
        return __('sso.drafts.issues.'.$kind, $replace, $this->language);
    }

    /**
     * The checked body, or null with the problems in $issues. Unknown fields are ignored. Partner details that the
     * partner page would not accept (an email address or phone number in another form) are left out rather than refused.
     *
     * @param  array<string, mixed>  $body
     * @return array{title: string, reference: ?string, partner: array{name: string, business_id: ?string, contact_person: ?string, email: ?string, phone: ?string, address: ?string, app?: string, id?: string}|null, start_date: string, end_date: ?string, value: array{amount: string, currency: string, period: string}|null, notes: ?string, source: array{app: string, id?: string, title: ?string, url: ?string}|null}|null
     */
    private function input(array $body): ?array
    {
        $this->issues = [];
        $title = $this->text($body, 'title', 200, required: true, oneLine: true);
        $reference = $this->text($body, 'reference', 100, oneLine: true);
        $partner = $this->partner($body['partner'] ?? null);
        $start = $this->dateField($body, 'startDate', required: true);
        $end = $this->dateField($body, 'endDate');
        if ($start !== null && $end !== null && $end < $start) {
            $this->fail('endDate', $this->issue('before_start'));
        }
        $value = $this->value($body['value'] ?? null);
        $notes = $this->text($body, 'notes', 10000);
        $source = $this->source($body['source'] ?? null);

        if ($this->issues !== [] || $title === null || $start === null) {
            return null;
        }

        return [
            'title' => $title,
            'reference' => $reference,
            'partner' => $partner,
            'start_date' => $start,
            'end_date' => $end,
            'value' => $value,
            'notes' => $notes,
            'source' => $source,
        ];
    }

    /** @return array{name: string, business_id: ?string, contact_person: ?string, email: ?string, phone: ?string, address: ?string, app?: string, id?: string}|null The app and id only when they were given. */
    private function partner(mixed $partner): ?array
    {
        if ($partner === null) {
            return null;
        }
        if (! $partner instanceof \stdClass) {
            $this->fail('partner', $this->issue('object'));

            return null;
        }
        $partner = (array) $partner;
        $name = $this->text($partner, 'name', 200, required: true, oneLine: true, path: 'partner.');
        $businessId = $this->text($partner, 'businessId', 50, oneLine: true, path: 'partner.');
        $contact = $this->text($partner, 'contactPerson', 150, oneLine: true, path: 'partner.');
        $email = $this->text($partner, 'email', 255, oneLine: true, path: 'partner.');
        $phone = $this->text($partner, 'phone', 50, oneLine: true, path: 'partner.');
        $address = $this->text($partner, 'address', 500, path: 'partner.');
        $app = $this->appId($partner, 'partner.');
        $id = $this->recordId($partner, 'partner.');
        // The two tell the record together: one without the other is a mistake.
        foreach (['app' => 'id', 'id' => 'app'] as $given => $missing) {
            if (isset($partner[$given]) && ! isset($partner[$missing])) {
                $this->fail('partner.'.$missing, $this->issue('required'));
            }
        }
        if ($name === null) {
            return null;
        }

        return [
            'name' => $name,
            'business_id' => $businessId,
            'contact_person' => $contact,
            'email' => $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null,
            'phone' => $phone !== null && preg_match('/^[0-9 +()\-.\/]*$/', $phone) === 1 ? $phone : null,
            'address' => $address,
            ...($app === null || $id === null ? [] : ['app' => $app, 'id' => $id]),
        ];
    }

    /** @return array{amount: string, currency: string, period: string}|null */
    private function value(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (! $value instanceof \stdClass) {
            $this->fail('value', $this->issue('object'));

            return null;
        }
        $value = (array) $value;
        $amount = $value['amount'] ?? null;
        $currency = $value['currency'] ?? null;
        $period = $value['period'] ?? ValuePeriod::OneTime->value;
        $valid = true;
        if (! is_string($amount) || preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) !== 1) {
            $this->fail('value.amount', $this->issue('amount'));
            $valid = false;
        }
        if (! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $this->fail('value.currency', $this->issue('currency'));
            $valid = false;
        }
        if (! is_string($period) || ValuePeriod::tryFrom($period) === null) {
            $this->fail('value.period', $this->issue('period'));
            $valid = false;
        }

        /** @var array{amount: string, currency: string, period: string}|null */
        return $valid ? ['amount' => $amount, 'currency' => $currency, 'period' => $period] : null;
    }

    /** @return array{app: string, id?: string, title: ?string, url: ?string}|null The id only when it was given. */
    private function source(mixed $source): ?array
    {
        if ($source === null) {
            return null;
        }
        if (! $source instanceof \stdClass) {
            $this->fail('source', $this->issue('object'));

            return null;
        }
        $source = (array) $source;
        if (! isset($source['app'])) {
            $this->fail('source.app', $this->issue('app'));
        }
        $app = $this->appId($source, 'source.');
        $id = $this->recordId($source, 'source.');
        $title = $this->text($source, 'title', 200, oneLine: true, path: 'source.');
        $url = $source['url'] ?? null;
        if ($url !== null && (! is_string($url) || ! self::webAddress($url))) {
            $this->fail('source.url', $this->issue('url'));
            $url = null;
        }

        return $app === null ? null : ['app' => $app, ...($id === null ? [] : ['id' => $id]), 'title' => $title, 'url' => $url];
    }

    /**
     * The app of a reference, or null when missing or (with an issue) not valid.
     *
     * @param  array<string, mixed>  $reference
     */
    private function appId(array $reference, string $path): ?string
    {
        $app = $reference['app'] ?? null;
        if ($app !== null && (! is_string($app) || preg_match('/^[a-z0-9-]{1,40}$/', $app) !== 1)) {
            $this->fail($path.'app', $this->issue('app'));

            return null;
        }

        return $app;
    }

    /**
     * The id of a record in the app of a reference, or null when missing or (with an issue) not valid.
     *
     * @param  array<string, mixed>  $reference
     */
    private function recordId(array $reference, string $path): ?string
    {
        $id = $reference['id'] ?? null;
        if ($id !== null && (! is_string($id) || preg_match(self::KEY, $id) !== 1)) {
            $this->fail($path.'id', $this->issue('key'));

            return null;
        }

        return $id;
    }

    /** An absolute http or https address of at most 500 characters. */
    private static function webAddress(string $url): bool
    {
        return mb_strlen($url) <= 500 && Str::isUrl($url, ['http', 'https']) && preg_match('/[\s<>"]/', $url) !== 1;
    }

    /**
     * A date (YYYY-MM-DD) from 1900 to 2199, or null when missing (and then an issue when required) or not valid.
     *
     * @param  array<string, mixed>  $body
     */
    private function dateField(array $body, string $name, bool $required = false): ?string
    {
        $value = $body[$name] ?? null;
        if ($value === null) {
            if ($required) {
                $this->fail($name, $this->issue('required'));
            }

            return null;
        }
        if (! is_string($value) || self::date($value, 'UTC') === null || $value < '1900-01-01' || $value > '2199-12-31') {
            $this->fail($name, $this->issue('date'));

            return null;
        }

        return $value;
    }

    /**
     * Text of at most $max characters after trimming: null when missing or empty (an issue when required) or not valid.
     * On one line, the white space is collapsed.
     *
     * @param  array<string, mixed>  $body
     */
    private function text(array $body, string $name, int $max, bool $required = false, bool $oneLine = false, string $path = ''): ?string
    {
        $value = $body[$name] ?? null;
        if ($value !== null && (! is_string($value) || ! mb_check_encoding($value, 'UTF-8'))) {
            $this->fail($path.$name, $this->issue('string'));

            return null;
        }
        $value = $value === null ? '' : trim($oneLine ? (string) preg_replace('/\s+/u', ' ', $value) : str_replace("\r\n", "\n", $value));
        if (mb_strlen($value) > $max) {
            $this->fail($path.$name, $this->issue('too_long', ['max' => $max]));

            return null;
        }
        if ($value === '') {
            if ($required) {
                $this->fail($path.$name, $this->issue('required'));
            }

            return null;
        }

        return $value;
    }

    private function fail(string $path, string $message): void
    {
        $this->issues[] = ['path' => $path, 'message' => $message];
    }
}
