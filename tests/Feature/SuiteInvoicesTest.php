<?php

namespace Tests\Feature;

use App\Cashflow\ContractPayments;
use App\Enums\ContractStatus;
use App\Enums\ValueDirection;
use App\Enums\ValuePeriod;
use App\Invoices\InvoicePayment;
use App\Invoices\SuiteInvoices;
use App\Models\Contract;
use App\Models\Partner;
use App\Models\User;
use App\Oidc\SessionTokens;
use App\Oidc\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/**
 * An invoice draft of the payments of a contract in the suite app that makes invoices (SUITE_INVOICE_DRAFT_URL),
 * normally Invoicing, which also tells which payments are on an invoice already.
 */
class SuiteInvoicesTest extends TestCase
{
    use RefreshDatabase;

    private const INVOICES = 'https://invoices.example.test';

    private const KEY = 'abcdefghij0123456789';

    private FakeOidcProvider $provider;

    /** @var list<array{kind: string, request: Request}> */
    private array $requests = [];

    /** @var array<string, array{0: int, 1: mixed}|null> What the app answers, by kind; null for a connection failure. */
    private array $answers = [];

    /** @var array<string, list<array{row: string, status: string, number: int}>> What is invoiced there, by the record's id. */
    private array $invoiced = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    private function install(bool $invoices = true): void
    {
        $this->provider = FakeOidcProvider::install('contract-reminder');
        config(['oidc.invoices_url' => $invoices ? self::INVOICES : '']);
        $this->answers = [
            'invoiced' => [200, function (Request $r): array {
                parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);

                return ['contract' => 1, 'app' => 'invoicing', 'name' => 'Invoicing', 'more' => false, 'items' => array_map(fn (array $i) => [
                    'row' => $i['row'], 'status' => $i['status'], 'invoice' => $this->invoice($i['number']),
                ], $this->invoiced[$query['app'].'/'.$query['id']] ?? [])];
            }],
            'create' => [201, fn (Request $r) => ['contract' => 1, 'app' => 'invoicing', 'draft' => ['status' => 'draft'] + $this->invoice(31)]],
        ];
        $this->provider->others = function (Request $request) {
            if (! str_starts_with($request->url(), self::INVOICES.'/')) {
                return null;
            }
            $kind = match ((string) parse_url($request->url(), PHP_URL_PATH)) {
                SuiteInvoices::INVOICES_PATH => 'invoiced',
                SuiteInvoices::DRAFTS_PATH => 'create',
                default => 'other',
            };
            $this->requests[] = ['kind' => $kind, 'request' => $request];
            $answer = $this->answers[$kind] ?? null;
            if ($answer === null) {
                return Http::failedConnection();
            }

            return Http::response($answer[1] instanceof \Closure ? $answer[1]($request) : $answer[1], $answer[0]);
        };
    }

    /** @return array{id: string, title: string, url: string} */
    private function invoice(int $number): array
    {
        return ['id' => 'invoice:'.$number, 'title' => '10'.$number.' Maintenance', 'url' => self::INVOICES.'/invoices/'.$number];
    }

    /** @return list<Request> */
    private function sent(string $kind): array
    {
        return array_values(array_map(fn (array $r) => $r['request'], array_filter($this->requests, fn (array $r) => $r['kind'] === $kind)));
    }

    private function signedIn(User $user): static
    {
        return $this->actingAs($user)->withSession([SessionTokens::SESSION_KEY => [
            'user' => $user->id, 'access' => 'access-1', 'refresh' => 'refresh-1', 'expires' => now()->getTimestamp() + 300,
        ]]);
    }

    /** A maintenance contract of 400 euros a month from 1 December 2025, sold to a customer. */
    private function sold(array $attributes = []): Contract
    {
        return Contract::factory()->create($attributes + [
            'title' => 'Maintenance', 'reference' => 'H-12', 'start_date' => '2025-12-01', 'end_date' => '2026-11-30',
            'value_amount' => '400.00', 'value_currency' => 'EUR', 'value_period' => ValuePeriod::Monthly,
            'value_direction' => ValueDirection::Income, 'value_vat_rate' => '25.50',
            'partner_id' => fn () => Partner::factory()->create(['name' => 'Asunto Oy Koivurinne', 'business_id' => '1234567-8', 'contact_person' => null,
                'email' => 'office@koivurinne.example', 'phone' => null, 'address' => "Koivukuja 3\n00100 Helsinki"])->id,
        ]);
    }

    private function form(Contract $contract): TestResponse
    {
        return $this->get(route('contracts.show', ['contract' => $contract, 'invoice' => 'choose']));
    }

    private function send(Contract $contract, mixed $payments, string $key = self::KEY): TestResponse
    {
        return $this->post(route('contracts.invoice-drafts.store', $contract), ['payments' => $payments, 'key' => $key]);
    }

    /** @return list<string> */
    private function ids(Contract $contract): array
    {
        return array_map(fn (InvoicePayment $p) => $p->id, app(SuiteInvoices::class)->payments($contract));
    }

    public function test_the_setting_takes_one_address_and_needs_single_sign_on(): void
    {
        $this->install(invoices: false);
        $editor = $this->editor();
        $contract = $this->sold();
        $this->signedIn($editor)->get(route('contracts.show', $contract))->assertOk()->assertDontSee('data-invoice-payments', false);
        $this->send($contract, ['contract:'.$contract->id.':2026-03-01'])->assertNotFound();

        foreach (['http://a.test,http://b.test' => 'SUITE_INVOICE_DRAFT_URL takes the address of one app.', 'invoices' => 'SUITE_INVOICE_DRAFT_URL must start with https:// or http://.'] as $url => $problem) {
            config(['oidc.invoices_url' => $url]);
            $this->assertContains($problem, Settings::problems());
        }
        config(['oidc.invoices_url' => self::INVOICES]);
        $this->assertTrue(Settings::invoicesEnabled());
        config(['oidc.issuer' => '']);
        $this->assertFalse(Settings::invoicesEnabled());
        $this->assertSame([], $this->requests);
    }

    public function test_only_income_in_euros_that_the_person_may_change_is_offered(): void
    {
        $this->install();
        $editor = $this->editor();
        $contract = $this->sold();
        $id = 'contract:'.$contract->id.':2026-03-01';
        $this->signedIn($editor)->get(route('contracts.show', $contract))->assertOk()->assertSee('data-choose-payments', false);
        $this->assertSame([], $this->requests, 'Nothing is asked before the payments are opened.');

        foreach ([
            ['value_direction' => ValueDirection::Cost], ['value_currency' => 'SEK'], ['value_period' => null], ['value_amount' => '0.00'],
            ['status' => ContractStatus::Draft], ['archived_at' => now()],
        ] as $change) {
            $before = $contract->getAttributes();
            $contract->forceFill($change)->save();
            $this->form($contract)->assertOk()->assertDontSee('data-invoice-payments', false);
            $this->send($contract, [$id])->assertForbidden();
            $contract->setRawAttributes($before)->save();
            Contract::query()->whereKey($contract->id)->update(array_diff_key($before, ['id' => 1]));
            $contract = $contract->fresh();
        }
        $this->signedIn($this->viewer())->get(route('contracts.show', ['contract' => $contract, 'invoice' => 'choose']))->assertOk()->assertDontSee('data-invoice-payments', false);
        $this->send($contract, [$id])->assertForbidden();
        $this->assertSame([], $this->requests);

        // Without a partner the invoice would have no customer.
        $contract->update(['partner_id' => null]);
        $this->signedIn($editor)->form($contract)->assertOk()->assertSee(__('invoices.no_partner', [], 'en'))->assertDontSee('name="payments[]"', false);
        $this->send($contract, [$id])->assertRedirect();
        $this->assertSame([], $this->requests);
    }

    public function test_the_payments_are_the_ones_of_the_cash_flow_with_their_periods(): void
    {
        $months = $this->sold();
        $prefix = 'contract:'.$months->id.':';
        // From a year back to two months ahead, the newest first.
        $this->assertSame([$prefix.'2026-05-01', $prefix.'2026-04-01', $prefix.'2026-03-01', $prefix.'2026-02-01', $prefix.'2026-01-01', $prefix.'2025-12-01'], $this->ids($months));
        $payments = app(SuiteInvoices::class)->payments($months);
        $this->assertSame('2026-02-28', $payments[3]->until?->toDateString());

        // The last day of a month stays the last day of the next ones, and the last period ends with the contract.
        $long = $this->sold(['start_date' => '2026-01-31', 'end_date' => '2026-04-10']);
        $this->assertSame(
            [['2026-03-31', '2026-04-10'], ['2026-02-28', '2026-03-30'], ['2026-01-31', '2026-02-27']],
            array_map(fn (InvoicePayment $p) => [$p->date->toDateString(), $p->until?->toDateString()], app(SuiteInvoices::class)->payments($long)),
        );
        $year = $this->sold(['start_date' => '2025-04-15', 'end_date' => '2028-04-14', 'value_period' => ValuePeriod::Annual]);
        $this->assertSame([['2026-04-15', '2027-04-14'], ['2025-04-15', '2026-04-14']], array_map(fn (InvoicePayment $p) => [$p->date->toDateString(), $p->until?->toDateString()], app(SuiteInvoices::class)->payments($year)));
        $once = $this->sold(['value_period' => ValuePeriod::OneTime]);
        $this->assertSame(['contract:'.$once->id], $this->ids($once));
        $this->assertNull(app(SuiteInvoices::class)->payments($once)[0]->until);
        // An ended contract still has its months to invoice, and a payment of over a year ago is not offered.
        $ended = $this->sold(['start_date' => '2024-12-01', 'end_date' => '2026-01-31', 'status' => ContractStatus::Ended]);
        $this->assertCount(10, $this->ids($ended));
        $this->assertSame('contract:'.$ended->id.':2026-01-01', $this->ids($ended)[0]);
        $this->assertSame($prefix.'2026-02-01', ContractPayments::id($months, $payments[3]->date));
    }

    public function test_the_form_shows_which_payments_are_on_an_invoice(): void
    {
        $this->install();
        $contract = $this->sold();
        $prefix = 'contract:'.$contract->id.':';
        $this->invoiced['contract-reminder/contract:'.$contract->id] = [
            ['row' => $prefix.'2026-02-01', 'status' => 'draft', 'number' => 30],
            ['row' => $prefix.'2026-01-01', 'status' => 'overdue', 'number' => 29],
            // Sent again on purpose: the newest invoice is shown.
            ['row' => $prefix.'2026-01-01', 'status' => 'paid', 'number' => 28],
            // From before the contract's dates were changed.
            ['row' => $prefix.'2026-01-15', 'status' => 'paid', 'number' => 27],
        ];

        $page = $this->signedIn($this->editor(['locale' => 'en']))->form($contract)->assertOk()
            ->assertSee('value="'.$prefix.'2026-03-01"', false)->assertDontSee('value="'.$prefix.'2026-02-01"', false)->assertDontSee('value="'.$prefix.'2026-01-01"', false)
            ->assertSee('1 Mar 2026 – 31 Mar 2026')->assertSee('href="'.self::INVOICES.'/invoices/30"', false)->assertSee('(draft)')->assertSee('(overdue)')
            ->assertSee('€502.00 with VAT')->assertDontSee('1028 Maintenance')->assertSee('Invoices for other payments')->assertSee('1027 Maintenance');
        $page->assertDontSee(__('invoices.confidential', ['app' => 'Invoicing']))->assertDontSee('data-origin-invoices', false);

        $asked = $this->sent('invoiced');
        $this->assertCount(1, $asked);
        $this->assertSame(self::INVOICES.'/api/suite/source-invoices?app=contract-reminder&id='.rawurlencode('contract:'.$contract->id), $asked[0]->url());
        $this->assertSame(['Bearer access-1'], $asked[0]->header('Authorization'));

        $contract->update(['is_confidential' => true, 'value_vat_rate' => null]);
        $this->signedIn($this->admin(['locale' => 'fi']))->form($contract)->assertOk()->assertSee('Maksujen laskuttaminen')->assertSee('Sopimus on luottamuksellinen')
            ->assertSee('(luonnos)')->assertSee('arvonlisäverokantaa')->assertDontSee('veroineen');
    }

    public function test_the_chosen_payments_become_rows_of_one_draft(): void
    {
        $this->install();
        $contract = $this->sold();
        $prefix = 'contract:'.$contract->id.':';
        $this->signedIn($this->editor(['locale' => 'en']));
        $this->followingRedirects()->send($contract, [$prefix.'2026-02-01', $prefix.'2026-01-01'])->assertOk()
            ->assertSee('An invoice draft was made in Invoicing: 1031 Maintenance.')->assertSee('href="'.self::INVOICES.'/invoices/31"', false);

        $request = $this->sent('create')[0];
        $this->assertSame([
            'source' => ['app' => 'contract-reminder', 'id' => 'contract:'.$contract->id, 'title' => 'Maintenance', 'url' => Settings::baseUrl().'/contracts/'.$contract->id],
            'customer' => ['app' => 'contract-reminder', 'id' => 'partner:'.$contract->partner_id, 'name' => 'Asunto Oy Koivurinne', 'businessId' => '1234567-8',
                'email' => 'office@koivurinne.example', 'address' => "Koivukuja 3\n00100 Helsinki"],
            'title' => 'Maintenance', 'reference' => 'H-12', 'currency' => 'EUR', 'pricesIncludeVat' => false,
            'rows' => [
                ['id' => $prefix.'2026-01-01', 'name' => 'Maintenance', 'description' => '1 Jan 2026 – 31 Jan 2026', 'quantity' => '1', 'unitPrice' => '400.00', 'vatRate' => '25.50'],
                ['id' => $prefix.'2026-02-01', 'name' => 'Maintenance', 'description' => '1 Feb 2026 – 28 Feb 2026', 'quantity' => '1', 'unitPrice' => '400.00', 'vatRate' => '25.50'],
            ],
        ], $request->data());
        $key = $request->header('Idempotency-Key')[0];
        $this->assertMatchesRegularExpression('/^contract-invoice:[0-9a-f]{48}$/', $key);

        // The same form sent twice has the same key, and with other payments another.
        $this->send($contract, [$prefix.'2026-01-01', $prefix.'2026-02-01'])->assertRedirect();
        $this->send($contract, [$prefix.'2026-01-01'])->assertRedirect();
        $keys = array_map(fn (Request $r) => $r->header('Idempotency-Key')[0], $this->sent('create'));
        $this->assertSame($key, $keys[1]);
        $this->assertNotSame($key, $keys[2]);

        // A partner that is linked to the customer register is that customer, and a one-time value has no period.
        $contract->partner?->forceFill(['source_app' => 'customer-management', 'source_id' => 'customer:12'])->save();
        $contract->update(['value_period' => ValuePeriod::OneTime, 'value_vat_rate' => null]);
        $this->send($contract, ['contract:'.$contract->id])->assertRedirect();
        $last = $this->sent('create')[3];
        $this->assertSame(['customer-management', 'customer:12'], [$last['customer']['app'], $last['customer']['id']]);
        $this->assertSame([['contract:'.$contract->id, '1 Dec 2025', null]], array_map(fn (array $r) => [$r['id'], $r['description'], $r['vatRate']], $last['rows']));
    }

    public function test_a_payment_on_an_invoice_is_not_invoiced_again_but_the_invoice_is_shown(): void
    {
        $this->install();
        $contract = $this->sold();
        $id = 'contract:'.$contract->id.':2026-02-01';
        $this->answers['create'] = [409, ['error' => 'already_invoiced', 'message' => 'Invoiced.', 'rows' => [$id], 'existing' => [['status' => 'issued'] + $this->invoice(30), ['status' => 'odd'] + $this->invoice(2)]]];

        $this->signedIn($this->editor(['locale' => 'en']))->followingRedirects()->send($contract, [$id])->assertOk()
            ->assertSee('data-invoice-failure="invoiced"', false)->assertSee('is already on an invoice in Invoicing')
            ->assertSee('href="'.self::INVOICES.'/invoices/30"', false)->assertSee('(issued)')->assertDontSee('102 Maintenance');
    }

    public function test_every_failure_tells_what_happened_and_keeps_the_choice(): void
    {
        $this->install();
        $contract = $this->sold();
        $id = 'contract:'.$contract->id.':2026-02-01';
        $this->signedIn($this->editor(['locale' => 'en']));
        $ok = $this->answers['create'];
        foreach ([
            'You may not make invoices in Invoicing.' => [403, ['error' => 'forbidden']],
            'cannot tell which payments have been invoiced' => [404, ['error' => 'not_found']],
            'The sum is too large.' => [400, ['error' => 'validation', 'issues' => [['path' => 'rows[0].unitPrice', 'message' => 'The sum is too large.']]]],
            'did not answer, so it is not known whether the draft was made' => [500, 'oops'],
            'Invoicing did not answer' => null,
            'Sending again does not make a second one' => [201, ['contract' => 2]],
            'Your sign-in for other apps has ended' => [401, ['error' => 'unauthorized']],
        ] as $text => $answer) {
            $this->answers['create'] = $answer;
            $this->followingRedirects()->send($contract, [$id])->assertOk()->assertSee($text)
                ->assertSee('name="payments[]" value="'.$id.'" checked', false)->assertSee('value="'.self::KEY.'"', false)->assertDontSee('data-invoice-draft', false);
        }
        $this->answers['create'] = $ok;
        $count = count($this->sent('create'));
        foreach (['choose' => [[], null, 'contract:1'], 'gone' => [['contract:'.$contract->id.':2026-02-02'], [$id, 'x'], ['contract:999:2026-02-01']]] as $state => $inputs) {
            foreach ($inputs as $input) {
                $this->send($contract, $input)->assertRedirect()->assertSessionHas('invoice_failure.state', $state);
            }
        }
        $this->send($contract, [['nested']])->assertRedirect()->assertSessionHas('invoice_failure.state', 'choose');
        $this->assertCount($count, $this->sent('create'), 'Nothing is sent without a choice that is offered.');
    }

    public function test_nothing_can_be_chosen_when_it_is_not_known_what_is_invoiced(): void
    {
        $this->install();
        $contract = $this->sold();
        $this->signedIn($this->editor(['locale' => 'en']));
        foreach ([
            'You have no access to Invoicing' => [403, ['error' => 'forbidden']],
            'This version of Invoicing' => [404, ['error' => 'not_found']],
            'Invoicing is not reachable right now' => null,
            'so it is not known which payments' => [200, ['contract' => 1, 'items' => 'odd']],
            'Your sign-in for other apps has ended' => [401, ['error' => 'unauthorized']],
        ] as $text => $answer) {
            $this->answers['invoiced'] = $answer;
            $this->form($contract)->assertOk()->assertSee($text)->assertDontSee('name="payments[]"', false);
        }
        // A session of a password sign-in has no token for the other app.
        $count = count($this->requests);
        $this->flushSession();
        $this->actingAs($this->editor())->form($contract)->assertOk()->assertSee('data-invoice-payments', false)->assertDontSee('name="payments[]"', false);
        $this->assertCount($count, $this->requests);
    }

    public function test_invoices_of_the_quotation_that_the_contract_was_made_from_are_shown(): void
    {
        $this->install();
        $contract = $this->sold();
        $contract->forceFill(['source_app' => 'quotation-calculator', 'source_id' => 'quote:42', 'source_title' => 'Q-2026-0042'])->save();
        $this->signedIn($this->editor(['locale' => 'en']));
        $this->form($contract)->assertOk()->assertDontSee('data-origin-invoices', false);

        $this->invoiced['quotation-calculator/quote:42'] = [
            ['row' => 'row:1', 'status' => 'issued', 'number' => 20], ['row' => 'row:2', 'status' => 'issued', 'number' => 20],
        ];
        $page = $this->form($contract)->assertOk()->assertSee('data-origin-invoices', false)->assertSee('Quotation Calculator: Q-2026-0042')->assertSee('name="payments[]"', false);
        $this->assertSame(1, substr_count((string) $page->getContent(), '/invoices/20"'));
    }
}
