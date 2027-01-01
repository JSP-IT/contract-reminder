<?php

namespace App\Invoices;

use App\Cashflow\ContractPayments;
use App\Directory\Directory;
use App\Enums\ValueDirection;
use App\Models\Contract;
use App\Models\User;
use App\Oidc\SessionTokens;
use App\Oidc\Settings;
use App\Support\Format;
use App\Support\SuiteApps;
use App\Tasks\SuiteTasks;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Invoice drafts of a contract's payments in the app of Business Suite that makes invoices (SUITE_INVOICE_DRAFT_URL,
 * normally Invoicing): which payments are on an invoice already (GET /api/suite/source-invoices) and a draft of the ones
 * that the person chooses (POST /api/suite/invoice-drafts, integration contract 1).
 *
 * Nothing about invoices is kept here. The other app knows what has been invoiced, so a payment whose draft is deleted
 * there or whose invoice is credited in full can be chosen again without a word to this app. Each payment has the same
 * id as in the cash flow (`contract:17:2027-02-01`, or `contract:17` for a one-time value), and the other app refuses
 * a second invoice for it.
 *
 * The calls work as for tasks (App\Tasks\SuiteTasks): from the server with the signed-in person's own access token, 5
 * seconds at most, without following redirects, and the answers are checked and shown as plain text.
 */
final class SuiteInvoices
{
    public const INVOICES_PATH = '/api/suite/source-invoices';

    public const DRAFTS_PATH = '/api/suite/invoice-drafts';

    /** The app that normally makes the invoices; it names the feature before the app has answered. */
    public const DEFAULT_APP = 'invoicing';

    /** The only currency of the invoices. */
    public const CURRENCY = 'EUR';

    /** The payments that are offered: from this many months back … */
    public const MONTHS_BACK = 12;

    /** … to this many months ahead. */
    public const MONTHS_AHEAD = 2;

    /** Some of the chosen payments are on an invoice already. */
    public const INVOICED = 'invoiced';

    /** The other app did not accept the details. */
    public const REJECTED = 'rejected';

    public const STATUSES = ['draft', 'issued', 'partially_paid', 'overdue', 'paid'];

    private const NAME_MAX = 200;

    private const REFERENCE_MAX = 100;

    /** At most this many invoiced payments of one contract, as the contract allows. */
    private const MAX_INVOICED = 2000;

    private const ID = '/^[A-Za-z0-9_.:-]{1,80}$/';

    public function __construct(private readonly SessionTokens $tokens, private readonly ContractPayments $payments) {}

    /** Invoice drafts are available: SUITE_INVOICE_DRAFT_URL is set and single sign-on is on. */
    public static function enabled(): bool
    {
        return Settings::invoicesEnabled();
    }

    /** The name of the app that makes the invoices. */
    public static function appName(): string
    {
        return SuiteApps::name(self::DEFAULT_APP);
    }

    /**
     * Whether the person may make an invoice draft of the contract's payments: they may change the contract, and it
     * brings income in euros. A draft is activated first. An ended contract can still have months to invoice.
     */
    public static function allowed(User $user, Contract $contract): bool
    {
        return self::enabled() && ! $contract->isArchived() && ! $contract->isDraft()
            && $contract->value_direction === ValueDirection::Income && $contract->value_period !== null
            && $contract->value_currency === self::CURRENCY && (float) $contract->value_amount > 0
            && Gate::forUser($user)->allows('update', $contract);
    }

    /**
     * The payments that can be chosen now, the newest first.
     *
     * @return list<InvoicePayment>
     */
    public function payments(Contract $contract): array
    {
        $today = CarbonImmutable::today();
        $dates = $this->payments->dates($contract, $today->subMonthsNoOverflow(self::MONTHS_BACK), $today->addMonthsNoOverflow(self::MONTHS_AHEAD));

        return array_reverse(array_map(fn (CarbonImmutable $date) => new InvoicePayment(
            ContractPayments::id($contract, $date), $date, $this->payments->periodEnd($contract, $date),
        ), $dates));
    }

    /**
     * Asks the other app which of the contract's payments are on an invoice. For a contract that was made from a record
     * of another app, such as a quotation, also the invoices made of that record, so that the same work is not invoiced
     * twice.
     */
    public function offer(Request $request, Contract $contract): InvoiceOffer
    {
        $payments = $this->payments($contract);
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return new InvoiceOffer(SuiteTasks::SIGN_IN, $payments);
        }
        $locale = app()->getLocale();
        $url = Settings::invoicesUrl().self::INVOICES_PATH;
        $origin = $contract->origin();
        $responses = Http::pool(function (Pool $pool) use ($url, $token, $locale, $contract, $origin): array {
            $requests = [SuiteTasks::request($pool->as('contract'), $token, $locale)->get($url, ['app' => self::sourceApp(), 'id' => self::sourceId($contract)])];
            if ($origin !== null) {
                $requests[] = SuiteTasks::request($pool->as('origin'), $token, $locale)->get($url, ['app' => $origin['app'], 'id' => $origin['source']]);
            }

            return $requests;
        });

        $response = $responses['contract'] ?? null;
        $state = SuiteTasks::state($response);
        $invoiced = $state === SuiteTasks::OK && $response instanceof Response ? self::parseInvoiced($response->json()) : null;
        if ($invoiced === null) {
            $state = $state === SuiteTasks::OK ? SuiteTasks::UNREACHABLE : $state;
            if ($state === SuiteTasks::UNREACHABLE) {
                Log::warning('The app that makes invoices did not tell what is invoiced.', ['status' => $response instanceof Response ? $response->status() : null]);
            }

            return new InvoiceOffer($state, $payments);
        }

        // Invoices of payments that are not in the list: older ones, or from before the contract's dates were changed.
        $listed = array_map(fn (InvoicePayment $payment) => $payment->id, $payments);
        $others = self::invoices(array_diff_key($invoiced, array_flip($listed)));
        $second = $responses['origin'] ?? null;
        $made = $second instanceof Response && SuiteTasks::state($second) === SuiteTasks::OK ? self::parseInvoiced($second->json()) : null;

        return new InvoiceOffer(SuiteTasks::OK, $payments, array_map(fn (array $list) => $list[0], $invoiced), $others, self::invoices($made ?? []));
    }

    /**
     * Makes an invoice draft of the chosen payments. Answers the state (OK or why not), the draft when it was made, the
     * invoices that the payments are on already and the problems that the other app found in the details.
     *
     * @param  non-empty-list<InvoicePayment>  $payments
     * @return array{state: string, draft: array{title: string, url: string|null}|null, existing: list<array{id: string, title: string, status: string, url: string|null}>, issues: list<string>}
     */
    public function send(Request $request, Contract $contract, array $payments, string $formKey): array
    {
        $fail = fn (string $state, array $existing = [], array $issues = []) => ['state' => $state, 'draft' => null, 'existing' => $existing, 'issues' => $issues];
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return $fail(SuiteTasks::SIGN_IN);
        }
        $body = self::body($contract, $payments);
        try {
            $response = SuiteTasks::request(Http::withOptions([]), $token, app()->getLocale())
                ->withHeaders(['Idempotency-Key' => self::idempotencyKey($formKey, $body)])
                ->post(Settings::invoicesUrl().self::DRAFTS_PATH, $body);
        } catch (Throwable $e) {
            Log::warning('The app that makes invoices is not reachable.', ['error' => $e::class]);

            return $fail(SuiteTasks::UNREACHABLE);
        }
        $error = $response->json('error');
        if ($response->status() === 409 && $error === 'already_invoiced') {
            return $fail(self::INVOICED, self::invoiceList($response->json('existing')));
        }
        if ($response->status() === 400 && $error === 'validation') {
            return $fail(self::REJECTED, [], self::issues($response->json('issues')));
        }
        $state = SuiteTasks::state($response);
        $draft = $state === SuiteTasks::OK ? self::parseDraft($response->json()) : null;
        if ($draft === null) {
            $state = $state === SuiteTasks::OK ? SuiteTasks::UNREACHABLE : $state;
            if ($state === SuiteTasks::UNREACHABLE) {
                Log::warning('The app that makes invoices did not make the draft.', ['status' => $response->status()]);
            }

            return $fail($state);
        }

        return ['state' => SuiteTasks::OK, 'draft' => $draft, 'existing' => [], 'issues' => []];
    }

    /**
     * The request body of POST /api/suite/invoice-drafts: one row for each payment, in the order of the dates, with
     * the period in the person's language. The value is without VAT, and a rate that is not known is left to be chosen
     * in the other app.
     *
     * @param  non-empty-list<InvoicePayment>  $payments
     * @return array<string, mixed>
     */
    public static function body(Contract $contract, array $payments): array
    {
        usort($payments, fn (InvoicePayment $a, InvoicePayment $b) => $a->date <=> $b->date);
        $partner = $contract->partner;
        $title = trim($contract->title);
        // The customer's record in the register that both apps know, or the partner here: the same customer is then
        // found the next time too.
        $linked = $partner?->source_app !== null && preg_match(self::ID, (string) $partner->source_id) === 1;

        return [
            'source' => [
                'app' => self::sourceApp(),
                'id' => self::sourceId($contract),
                'title' => SuiteTasks::shorten($title, self::NAME_MAX),
                'url' => Settings::baseUrl().route('contracts.show', $contract, false),
            ],
            'customer' => $partner === null ? null : array_filter([
                'app' => $linked ? $partner->source_app : self::sourceApp(),
                'id' => $linked ? $partner->source_id : 'partner:'.$partner->id,
                'name' => SuiteTasks::shorten(trim($partner->name), self::NAME_MAX),
                'businessId' => $partner->business_id,
                'contactPerson' => $partner->contact_person,
                'email' => $partner->email,
                'phone' => $partner->phone,
                'address' => $partner->address,
            ], fn (?string $value) => $value !== null && $value !== ''),
            'title' => SuiteTasks::shorten($title, self::NAME_MAX),
            'reference' => SuiteTasks::shorten(trim((string) $contract->reference), self::REFERENCE_MAX),
            'currency' => self::CURRENCY,
            'pricesIncludeVat' => false,
            'rows' => array_map(fn (InvoicePayment $payment) => [
                'id' => $payment->id,
                'name' => SuiteTasks::shorten($title, self::NAME_MAX),
                'description' => self::period($payment),
                'quantity' => '1',
                'unitPrice' => (string) $contract->value_amount,
                'vatRate' => $contract->value_vat_rate,
            ], $payments),
        ];
    }

    /** The payment's period, such as "1 Feb 2027 – 28 Feb 2027", or the day of a one-time payment. */
    public static function period(InvoicePayment $payment): string
    {
        return $payment->until === null
            ? Format::date($payment->date)
            : __('invoices.period', ['from' => Format::date($payment->date), 'to' => Format::date($payment->until)]);
    }

    /** The record's id in the other apps: the same as `source` in the cash flow. */
    public static function sourceId(Contract $contract): string
    {
        return 'contract:'.$contract->id;
    }

    /**
     * The key of one sending: the form's random key and what is sent. The same form sent twice makes one draft, and a
     * form sent again with other payments is another request.
     *
     * @param  array<string, mixed>  $body
     */
    public static function idempotencyKey(string $formKey, array $body): string
    {
        return 'contract-invoice:'.substr(hash('sha256', $formKey.'|'.json_encode($body, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 48);
    }

    /** This app's id for the other apps: the client id when it is a valid app id. */
    private static function sourceApp(): string
    {
        $id = Settings::clientId();

        return preg_match('/^[a-z0-9-]{1,40}$/', $id) === 1 ? $id : 'contract-reminder';
    }

    /**
     * The invoices of an answer by the id of the row that they have, the newest first, or null when its shape is wrong.
     * Rows of a wrong shape are left out.
     *
     * @return array<string, non-empty-list<array{id: string, title: string, status: string, url: string|null}>>|null
     */
    public static function parseInvoiced(mixed $json): ?array
    {
        if (! is_array($json) || ($json['contract'] ?? null) !== 1 || ! is_array($json['items'] ?? null) || ! array_is_list($json['items'])) {
            return null;
        }
        $rows = [];
        foreach (array_slice($json['items'], 0, self::MAX_INVOICED) as $item) {
            $row = is_array($item) ? ($item['row'] ?? null) : null;
            $given = is_array($item) && is_array($item['invoice'] ?? null) ? $item['invoice'] : [];
            $invoice = self::invoice($given + ['status' => is_array($item) ? ($item['status'] ?? null) : null]);
            if (is_string($row) && preg_match(self::ID, $row) === 1 && $invoice !== null) {
                $rows[$row][] = $invoice;
            }
        }

        return $rows;
    }

    /**
     * Every invoice once.
     *
     * @param  array<string, non-empty-list<array{id: string, title: string, status: string, url: string|null}>>  $rows
     * @return list<array{id: string, title: string, status: string, url: string|null}>
     */
    private static function invoices(array $rows): array
    {
        $invoices = [];
        foreach ($rows as $list) {
            foreach ($list as $invoice) {
                $invoices[$invoice['id']] = $invoice;
            }
        }

        return array_values($invoices);
    }

    /** @return list<array{id: string, title: string, status: string, url: string|null}> */
    private static function invoiceList(mixed $list): array
    {
        $invoices = [];
        foreach (is_array($list) ? array_slice($list, 0, 20) : [] as $item) {
            $invoice = is_array($item) ? self::invoice($item) : null;
            if ($invoice !== null) {
                $invoices[] = $invoice;
            }
        }

        return $invoices;
    }

    /**
     * @param  array<mixed>  $given
     * @return array{id: string, title: string, status: string, url: string|null}|null
     */
    private static function invoice(array $given): ?array
    {
        $id = $given['id'] ?? null;
        $title = SuiteTasks::plain($given['title'] ?? null, 300);
        $status = $given['status'] ?? null;
        if (! is_string($id) || preg_match(self::ID, $id) !== 1 || $title === null || $title === '' || ! in_array($status, self::STATUSES, true)) {
            return null;
        }

        return ['id' => $id, 'title' => $title, 'status' => $status, 'url' => Directory::webAddress($given['url'] ?? null)];
    }

    /** @return array{title: string, url: string|null}|null */
    private static function parseDraft(mixed $json): ?array
    {
        $draft = is_array($json) && ($json['contract'] ?? null) === 1 && is_array($json['draft'] ?? null) ? $json['draft'] : null;
        $title = $draft === null ? null : SuiteTasks::plain($draft['title'] ?? null, 300);

        return $draft === null || $title === null || $title === '' ? null : ['title' => $title, 'url' => Directory::webAddress($draft['url'] ?? null)];
    }

    /** @return list<string> */
    private static function issues(mixed $issues): array
    {
        $texts = [];
        foreach (is_array($issues) ? array_slice($issues, 0, 10) : [] as $issue) {
            $text = is_array($issue) ? SuiteTasks::plain($issue['message'] ?? null, 300) : null;
            if ($text !== null && $text !== '') {
                $texts[] = $text;
            }
        }

        return array_values(array_unique($texts));
    }
}
