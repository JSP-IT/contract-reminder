<?php

namespace Tests\Feature;

use App\Cashflow\ContractPayments;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Models\Contract;
use App\Models\Partner;
use App\Oidc\Settings;
use Database\Factories\ContractFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/cashflow: the payments of the contracts' values, for the forecast of Cashflow Planner. */
class SuiteCashflowTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private const YEAR = ['from' => '2026-01-01', 'to' => '2026-12-31'];

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        // 9.00 in the application's time zone, Europe/Helsinki.
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    /** @param array<string, mixed> $query */
    private function cashflow(?string $token, array $query = self::YEAR, ?string $language = null): TestResponse
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        if ($language !== null) {
            $headers['Accept-Language'] = $language;
        }

        return $this->get('/api/suite/cashflow'.($query === [] ? '' : '?'.http_build_query($query)), $headers);
    }

    private function token(string $role = 'viewer', string $subject = 'sub-v', string $email = 'viewer@example.com'): string
    {
        return $this->provider->sign($this->provider->person($subject, $email, $role));
    }

    /** @return array<string, array<string, mixed>> The items by id. */
    private function items(TestResponse $response): array
    {
        return collect($response->assertOk()->json('items'))->keyBy('id')->all();
    }

    /**
     * The payment dates of a contract in the answer.
     *
     * @return list<string>
     */
    private function dates(TestResponse $response, Contract $contract): array
    {
        return collect($response->assertOk()->json('items'))->where('source', 'contract:'.$contract->id)->pluck('date')->values()->all();
    }

    /** A contract with a monthly value of 100.00 EUR, the VAT not known. */
    private function monthly(): ContractFactory
    {
        return Contract::factory()->state(['value_amount' => '100.00', 'value_currency' => 'EUR', 'value_period' => 'monthly']);
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->cashflow('anything')->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401_and_a_person_without_a_role_403(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $this->cashflow(null, language: 'en')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['error' => 'unauthorized', 'message' => 'Sign in: the request has no access token.']);
        $this->cashflow('not.a.token')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"')
            ->assertJsonPath('error', 'invalid_token');
        $this->cashflow($this->token('supervisor', 'sub-x', 'x@example.com'), language: 'fi')->assertForbidden()
            ->assertExactJson(['error' => 'forbidden', 'message' => 'Sinulla ei ole pääsyä Sopimusmuistuttajaan. Kysy ylläpitäjältä.']);

        $this->viewer(['email' => 'gone@example.com', 'is_active' => false]);
        $this->cashflow($this->token('viewer', 'sub-gone', 'gone@example.com'))->assertForbidden()->assertJsonPath('error', 'forbidden');
    }

    public function test_a_missing_or_invalid_range_gets_400_invalid_range(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->token();

        $invalid = [
            [], ['to' => '2026-12-31'], ['from' => '2026-01-01'], ['from' => '', 'to' => '2026-12-31'], ['from' => '2026-02-30', 'to' => '2026-12-31'],
            ['from' => '2026-1-1', 'to' => '2026-12-31'], ['from' => ['2026-01-01'], 'to' => '2026-12-31'], ['from' => '2026-01-01', 'to' => '2026-12-31T00:00:00'],
            ['from' => '2026-03-10', 'to' => '2026-03-09'], ['from' => '2027-01-01', 'to' => '2029-01-02'],
        ];
        foreach ($invalid as $query) {
            $this->cashflow($token, $query, 'en')->assertStatus(400)->assertHeader('Cache-Control', 'no-store, private')->assertExactJson([
                'error' => 'invalid_range', 'message' => 'from and to must be days (YYYY-MM-DD), with to not before from and at most 731 days after it.',
            ]);
        }
        $this->cashflow($token, ['from' => '2026-01-01', 'to' => '2025-12-31'], 'fi')->assertStatus(400)->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'from ja to pitää olla päiviä'));

        // to 731 days after from (over a leap year), and a single day, are fine.
        $this->cashflow($token, ['from' => '2027-01-01', 'to' => '2029-01-01'])->assertOk();
        $this->cashflow($token, ['from' => '2026-03-10', 'to' => '2026-03-10'])->assertOk()->assertJsonPath('items', []);
    }

    public function test_the_payments_are_expanded_per_value_period(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $landlord = Partner::factory()->create(['name' => 'Example Properties Oy']);
        $lease = Contract::factory()->fixedUntil('2027-12-31')->create([
            'title' => 'Office lease', 'partner_id' => $landlord->id, 'start_date' => '2025-01-31',
            'value_amount' => '1000.00', 'value_currency' => 'EUR', 'value_period' => 'monthly', 'value_vat_rate' => '25.5',
        ]);
        $maintenance = Contract::factory()->fixedUntil('2027-12-31')->create([
            'title' => 'Property maintenance', 'start_date' => '2025-11-15', 'value_direction' => 'income',
            'value_amount' => '1450.00', 'value_currency' => 'EUR', 'value_period' => 'quarterly',
        ]);
        $software = Contract::factory()->automatic('2025-05-31', 12, 3)->create([
            'title' => 'Accounting software', 'start_date' => '2024-06-01',
            'value_amount' => '1180.00', 'value_currency' => 'EUR', 'value_period' => 'annual', 'value_vat_rate' => '24',
        ]);
        $project = Contract::factory()->fixedUntil('2026-04-30')->create([
            'title' => 'Renovation', 'start_date' => '2026-04-01', 'value_direction' => 'income',
            'value_amount' => '48000.00', 'value_currency' => 'EUR', 'value_period' => 'one_time', 'value_vat_rate' => '0',
        ]);
        // Left out: a one-time value before the range, no value, no value period, a zero value, another currency and a draft not made from another app.
        Contract::factory()->fixedUntil('2026-06-30')->create(['start_date' => '2025-12-31', 'value_amount' => '500.00', 'value_currency' => 'EUR', 'value_period' => 'one_time']);
        Contract::factory()->fixedUntil('2026-12-31')->create(['start_date' => '2025-01-01']);
        Contract::factory()->fixedUntil('2026-12-31')->create(['start_date' => '2025-01-01', 'value_amount' => '100.00', 'value_currency' => 'EUR']);
        $this->monthly()->fixedUntil('2026-12-31')->create(['start_date' => '2025-01-01', 'value_amount' => '0.00']);
        $this->monthly()->fixedUntil('2026-12-31')->create(['start_date' => '2025-01-01', 'value_currency' => 'SEK']);
        $this->monthly()->fixedUntil('2026-12-31')->create(['start_date' => '2025-01-01', 'status' => 'draft']);

        $response = $this->cashflow($this->token(), self::YEAR, 'en')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('contract', 1)->assertJsonPath('app', self::CLIENT_ID)->assertJsonPath('currency', 'EUR');
        $this->assertSame([], $response->headers->getCookies(), 'The endpoint is stateless.');
        $this->assertSame(['contract', 'app', 'currency', 'items'], array_keys($response->json()));

        // Monthly on the start's day of the month, or the last day of a shorter month.
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31', '2026-06-30', '2026-07-31', '2026-08-31', '2026-09-30', '2026-10-31', '2026-11-30', '2026-12-31'],
            $this->dates($response, $lease));
        $this->assertSame(['2026-02-15', '2026-05-15', '2026-08-15', '2026-11-15'], $this->dates($response, $maintenance));
        $this->assertSame(['2026-06-01'], $this->dates($response, $software));
        $this->assertSame(['2026-04-01'], $this->dates($response, $project));
        $this->assertCount(18, $response->json('items'));

        $items = $this->items($response);
        $this->assertSame([
            'id' => 'contract:'.$lease->id.':2026-02-28',
            'source' => 'contract:'.$lease->id,
            'direction' => 'out',
            'date' => '2026-02-28',
            'amount' => '1255.00',
            'vat' => '255.00',
            'title' => 'Office lease',
            'counterparty' => 'Example Properties Oy',
            'status' => 'active',
            'probability' => null,
            'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$lease->id,
        ], $items['contract:'.$lease->id.':2026-02-28']);
        $quarter = $items['contract:'.$maintenance->id.':2026-05-15'];
        $this->assertSame(['in', '1450.00', null, ''], [$quarter['direction'], $quarter['amount'], $quarter['vat'], $quarter['counterparty']]);
        $this->assertSame(['1463.20', '283.20', 'active'], [$items['contract:'.$software->id.':2026-06-01']['amount'], $items['contract:'.$software->id.':2026-06-01']['vat'], $items['contract:'.$software->id.':2026-06-01']['status']]);
        // A one-time payment's id is the contract's; it ends inside the range.
        $this->assertSame(['in', '48000.00', '0.00', 'ending'], [$items['contract:'.$project->id]['direction'], $items['contract:'.$project->id]['amount'], $items['contract:'.$project->id]['vat'], $items['contract:'.$project->id]['status']]);
    }

    public function test_a_contract_that_ends_has_no_payments_after_its_end(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $fixed = $this->monthly()->fixedUntil('2026-05-15')->create(['start_date' => '2025-01-01']);
        $manual = $this->monthly()->create(['renewal_type' => RenewalType::Manual, 'start_date' => '2025-09-20', 'end_date' => '2026-08-31']);
        // Notice before the notice deadline (30 March) ends the term on 30 June; notice after it ends the next term.
        $noticeInTime = $this->monthly()->automatic('2026-06-30', 12, 3)->create(['start_date' => '2025-07-01', 'status' => 'notice_given', 'notice_given_on' => '2026-02-01']);
        $noticeLate = $this->monthly()->automatic('2026-06-30', 12, 3)->create(['start_date' => '2025-07-01', 'status' => 'notice_given', 'notice_given_on' => '2026-04-15']);
        // Valid until further notice: notice on 1 March with two months' notice ends it on 1 May.
        $indefinite = $this->monthly()->create([
            'renewal_type' => RenewalType::Indefinite, 'start_date' => '2024-01-10', 'end_date' => null,
            'notice_period' => 2, 'notice_unit' => NoticeUnit::Months, 'status' => 'notice_given', 'notice_given_on' => '2026-03-01',
        ]);
        // Archived on 20 March: nothing after it.
        $archived = $this->monthly()->create(['renewal_type' => RenewalType::Indefinite, 'start_date' => '2024-01-05', 'end_date' => null, 'archived_at' => '2026-03-20 12:00:00']);
        // Marked as ended: stops at its end date; one whose last day is not known brings nothing.
        $ended = $this->monthly()->fixedUntil('2026-02-15')->create(['start_date' => '2025-01-01', 'status' => 'ended']);
        $endedOpen = $this->monthly()->create(['renewal_type' => RenewalType::Indefinite, 'start_date' => '2024-01-01', 'end_date' => null, 'status' => 'ended']);
        $endedAfterNotice = $this->monthly()->automatic('2026-06-30', 12, 3)->create(['start_date' => '2025-07-01', 'status' => 'ended', 'notice_given_on' => '2026-02-01']);

        $response = $this->cashflow($this->token());
        $items = $this->items($response);

        $this->assertSame(['2026-01-01', '2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01'], $this->dates($response, $fixed));
        $this->assertSame('ending', $items['contract:'.$fixed->id.':2026-01-01']['status'], 'It ends inside the range.');
        $this->assertSame(['2026-01-20', '2026-02-20', '2026-03-20', '2026-04-20', '2026-05-20', '2026-06-20', '2026-07-20', '2026-08-20'], $this->dates($response, $manual));
        $this->assertSame(['2026-01-01', '2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01', '2026-06-01'], $this->dates($response, $noticeInTime));
        $this->assertCount(12, $this->dates($response, $noticeLate));
        $this->assertSame('ending', $items['contract:'.$noticeLate->id.':2026-12-01']['status'], 'Notice has been given.');
        $this->assertSame(['2026-01-10', '2026-02-10', '2026-03-10', '2026-04-10'], $this->dates($response, $indefinite));
        $this->assertSame(['2026-01-05', '2026-02-05', '2026-03-05'], $this->dates($response, $archived));
        $this->assertSame('ended', $items['contract:'.$archived->id.':2026-03-05']['status']);
        $this->assertSame(['2026-01-01', '2026-02-01'], $this->dates($response, $ended));
        $this->assertSame('ended', $items['contract:'.$ended->id.':2026-02-01']['status']);
        $this->assertSame([], $this->dates($response, $endedOpen));
        $this->assertSame(['2026-01-01', '2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01', '2026-06-01'], $this->dates($response, $endedAfterNotice));
    }

    public function test_a_contract_whose_notice_period_passes_before_its_start_has_no_payments(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $terms = [
            'renewal_type' => RenewalType::Indefinite, 'start_date' => '2026-03-17', 'end_date' => null,
            'notice_period' => 3, 'notice_unit' => NoticeUnit::Days, 'status' => 'notice_given', 'notice_given_on' => '2026-03-10',
        ];
        $monthly = $this->monthly()->create($terms);
        $once = $this->monthly()->create(['value_period' => 'one_time'] + $terms);

        foreach ([self::YEAR, ['from' => '2026-03-20', 'to' => '2026-12-31']] as $range) {
            $response = $this->cashflow($this->token(), $range);
            $this->assertSame([], $this->dates($response, $monthly));
            $this->assertSame([], $this->dates($response, $once));
        }
    }

    public function test_a_contract_without_an_end_continues_to_the_end_of_the_range(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        // Renews every month with two weeks' notice; the first term ended long ago.
        $renewing = $this->monthly()->automatic('2025-02-28', 1, 14, NoticeUnit::Days)->create(['start_date' => '2025-02-01']);
        $indefinite = $this->monthly()->create(['renewal_type' => RenewalType::Indefinite, 'start_date' => '2025-06-15', 'end_date' => null, 'notice_period' => 1, 'notice_unit' => NoticeUnit::Months]);
        $range = ['from' => '2026-01-01', 'to' => '2027-12-31'];

        $response = $this->cashflow($this->token(), $range);

        $dates = $this->dates($response, $renewing);
        $this->assertCount(24, $dates);
        $this->assertSame(['2026-01-01', '2027-12-01'], [$dates[0], $dates[23]]);
        $indefiniteDates = $this->dates($response, $indefinite);
        $this->assertSame(['2026-01-15', '2027-12-15'], [$indefiniteDates[0], $indefiniteDates[23]]);
        $this->assertSame(['active'], collect($response->json('items'))->pluck('status')->unique()->values()->all());
    }

    public function test_confidential_contracts_are_only_for_the_people_who_may_see_them_and_every_role_sees_values(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->editor(['email' => 'owner@example.com', 'oidc_subject' => 'sub-o']);
        $creator = $this->viewer(['email' => 'creator@example.com', 'oidc_subject' => 'sub-c']);
        $public = $this->monthly()->fixedUntil('2026-03-31')->create(['title' => 'Public', 'start_date' => '2026-01-01']);
        $secret = $this->monthly()->fixedUntil('2026-02-28')->confidential()->create(['title' => 'Secret', 'start_date' => '2026-02-01', 'owner_id' => $owner->id, 'created_by' => $creator->id]);
        $range = ['from' => '2026-01-01', 'to' => '2026-03-31'];
        $ids = fn (string $token) => array_keys($this->items($this->cashflow($token, $range)));

        $publicIds = ['contract:'.$public->id.':2026-01-01', 'contract:'.$public->id.':2026-02-01', 'contract:'.$public->id.':2026-03-01'];
        $all = ['contract:'.$public->id.':2026-01-01', 'contract:'.$public->id.':2026-02-01', 'contract:'.$secret->id.':2026-02-01', 'contract:'.$public->id.':2026-03-01'];
        $this->assertSame($publicIds, $ids($this->token('viewer')));
        $this->assertSame($publicIds, $ids($this->token('editor', 'sub-e', 'editor@example.com')));
        $this->assertSame($all, $ids($this->token('editor', 'sub-o', 'owner@example.com')));
        $this->assertSame($all, $ids($this->token('viewer', 'sub-c', 'creator@example.com')));
        $this->assertSame($all, $ids($this->token('admin', 'sub-a', 'admin@example.com')));
        $this->assertStringNotContainsString('Secret', $this->cashflow($this->token('viewer'), $range)->getContent());
    }

    public function test_ids_are_stable_unique_and_sorted_and_at_most_2000_of_the_nearest_are_given(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->token('admin', 'sub-a', 'admin@example.com');
        $this->monthly()->count(3)->fixedUntil('2027-12-31')->create(['start_date' => '2025-01-15']);
        $this->monthly()->fixedUntil('2027-12-31')->create(['start_date' => '2025-01-01', 'value_period' => 'quarterly']);

        // The same payment has the same id in every answer that has it.
        $year = $this->items($this->cashflow($token));
        $half = $this->items($this->cashflow($token, ['from' => '2026-06-01', 'to' => '2027-05-31']));
        $common = array_intersect_key($year, $half);
        $this->assertCount(7 * 3 + 2, $common);
        $this->assertSame($common, array_intersect_key($half, $year));
        $this->assertSame($year, $this->items($this->cashflow($token)));

        // 90 more contracts with 24 monthly payments each: 2160 + 80 in all.
        $this->monthly()->count(90)->fixedUntil('2028-12-31')->create(['start_date' => '2025-01-10']);
        $items = $this->cashflow($token, ['from' => '2026-01-01', 'to' => '2027-12-31'])->assertOk()->json('items');

        $this->assertCount(2000, $items);
        $ids = array_column($items, 'id');
        $this->assertSame($ids, array_values(array_unique($ids)));
        foreach ($items as $item) {
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_.:-]{1,80}$/', $item['id']);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_.:-]{1,80}$/', $item['source']);
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $item['amount']);
        }
        $keys = array_map(fn (array $i) => [$i['date'], $i['id']], $items);
        $sorted = $keys;
        sort($sorted);
        $this->assertSame($sorted, $keys, 'Sorted by date, then by id.');
        $this->assertSame('2026-01-01', $items[0]['date']);
        $this->assertLessThan('2027-12-01', $items[1999]['date'], 'The nearest payments are kept.');
    }

    public function test_the_currency_is_the_organisations_own(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        config(['app.currency' => 'SEK']);
        $kronor = $this->monthly()->fixedUntil('2026-12-31')->create(['start_date' => '2026-01-01', 'value_currency' => 'SEK']);
        $this->monthly()->fixedUntil('2026-12-31')->create(['start_date' => '2026-01-01']);

        $response = $this->cashflow($this->token())->assertJsonPath('currency', 'SEK');
        $this->assertSame(['contract:'.$kronor->id], collect($response->json('items'))->pluck('source')->unique()->values()->all());
        $this->actingAs($this->editor())->get(route('contracts.create'))->assertOk()->assertSee('name="value_currency" value="SEK"', false);

        $this->assertNotContains('APP_CURRENCY must be an ISO 4217 currency code, such as EUR.', Settings::problems());
        config(['app.currency' => 'euro']);
        $this->assertContains('APP_CURRENCY must be an ISO 4217 currency code, such as EUR.', Settings::problems());
    }

    public function test_the_vat_is_added_to_the_value_and_rounded_to_cents(): void
    {
        $this->assertSame(['amount' => '37.52', 'vat' => '7.62'], ContractPayments::payment('29.90', '25.50'));
        $this->assertSame(['amount' => '0.63', 'vat' => '0.13'], ContractPayments::payment('0.50', '25.5'));
        $this->assertSame(['amount' => '1000.00', 'vat' => '0.00'], ContractPayments::payment('1000', '0'));
        $this->assertSame(['amount' => '1000.00', 'vat' => null], ContractPayments::payment('1000', null));
        $this->assertSame(['amount' => '1999999999999.98', 'vat' => '999999999999.99'], ContractPayments::payment('999999999999.99', '100'));
    }

    public function test_the_demo_data_has_costs_and_income(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->token('admin', 'sub-a', 'admin@example.com');
        $this->json('POST', '/api/suite/demo', [], ['Authorization' => 'Bearer '.$token, 'Accept-Language' => 'en'])->assertOk();

        $items = collect($this->cashflow($token, ['from' => '2026-03-10', 'to' => '2027-03-09'], 'en')->assertOk()->json('items'));

        $income = $items->where('direction', 'in')->where('title', 'Property maintenance agreement');
        $this->assertSame(['2026-06-01', '2026-09-01', '2026-12-01', '2027-03-01'], $income->pluck('date')->values()->all());
        $this->assertSame(['1819.75', '369.75', 'Koivurinne Housing Company'], [$income->first()['amount'], $income->first()['vat'], $income->first()['counterparty']]);
        $this->assertGreaterThan(50, $items->where('direction', 'out')->count());
        $this->assertNull($items->firstWhere('title', 'Phone and mobile subscriptions')['vat'], 'The VAT of one contract is not known.');

        // The draft made from an accepted quotation in Quotation Calculator: the only other income, as a draft.
        $this->assertSame(['Club room renovation', 'Property maintenance agreement'], $items->where('direction', 'in')->pluck('title')->unique()->sort()->values()->all());
        $draft = $items->firstWhere('title', 'Club room renovation');
        $this->assertSame(['2026-03-24', '4510.80', null, 'draft', 'Koivurinne Housing Company'], [$draft['date'], $draft['amount'], $draft['vat'], $draft['status'], $draft['counterparty']]);
    }

    public function test_a_draft_made_from_another_app_is_included_as_a_draft_and_keeps_its_ids_when_activated(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $editor = $this->editor(['email' => 'editor@example.com', 'oidc_subject' => 'sub-e']);
        $token = $this->token('editor', 'sub-e', 'editor@example.com');
        $range = ['from' => '2026-03-01', 'to' => '2026-08-31'];

        // Made through the contract draft endpoint, as Quotation Calculator does for an accepted quotation.
        $body = [
            'title' => 'Stairwell painting', 'partner' => ['name' => 'Example Housing Company'],
            'startDate' => '2026-04-01', 'endDate' => '2026-06-30',
            'value' => ['amount' => '900.00', 'currency' => 'EUR', 'period' => 'monthly'],
            'source' => ['app' => 'quotation-calculator', 'title' => 'Q-2026-0042 Stairwell painting', 'url' => 'https://quotes.example.com/quotes/42'],
        ];
        $this->postJson('/api/suite/contract-drafts', $body, ['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => 'quote-42'])->assertCreated();
        $made = Contract::query()->where('title', 'Stairwell painting')->firstOrFail();
        // Left out: a draft whose app is not known, and an archived draft.
        $this->monthly()->fixedUntil('2026-12-31')->create(['start_date' => '2026-03-01', 'status' => 'draft']);
        $this->monthly()->fixedUntil('2026-12-31')->create(['start_date' => '2026-03-01', 'status' => 'draft', 'source_app' => 'quotation-calculator', 'archived_at' => '2026-03-05 12:00:00']);
        // A draft without an end date pays on to the end of the range.
        $open = $this->monthly()->create(['renewal_type' => RenewalType::Indefinite, 'start_date' => '2026-07-15', 'end_date' => null, 'status' => 'draft', 'source_app' => 'quotation-calculator']);

        $draft = $this->cashflow($token, $range, 'en');
        $items = $this->items($draft);
        $this->assertSame(['contract:'.$made->id.':2026-04-01', 'contract:'.$made->id.':2026-05-01', 'contract:'.$made->id.':2026-06-01', 'contract:'.$open->id.':2026-07-15', 'contract:'.$open->id.':2026-08-15'], array_keys($items));
        $this->assertSame([
            'id' => 'contract:'.$made->id.':2026-05-01',
            'source' => 'contract:'.$made->id,
            'direction' => 'in',
            'date' => '2026-05-01',
            'amount' => '900.00',
            'vat' => null,
            'title' => 'Stairwell painting',
            'counterparty' => 'Example Housing Company',
            'status' => 'draft',
            'probability' => null,
            'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$made->id,
        ], $items['contract:'.$made->id.':2026-05-01']);
        $this->assertSame(['draft'], collect($items)->pluck('status')->unique()->values()->all());

        // Activated: the same payments with the same ids, now in force.
        $this->actingAs($editor)->post(route('contracts.activate', $made))->assertRedirect();
        $activated = $this->items($this->cashflow($token, $range, 'en'));
        $this->assertSame(array_keys($items), array_keys($activated));
        $this->assertSame('ending', $activated['contract:'.$made->id.':2026-05-01']['status'], 'It ends inside the range.');
        $this->assertSame(array_diff_key($items['contract:'.$made->id.':2026-05-01'], ['status' => 0]), array_diff_key($activated['contract:'.$made->id.':2026-05-01'], ['status' => 0]));
    }

    public function test_a_contract_made_from_a_record_of_another_app_tells_it_by_id(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $make = function (array $source): Contract {
            $contract = $this->monthly()->fixedUntil('2026-04-30')->create(['start_date' => '2026-03-01']);
            $contract->forceFill($source)->save();

            return $contract;
        };
        $quote = ['source_app' => 'quotation-calculator', 'source_title' => 'Q-2026-0042', 'source_url' => 'https://quotes.example.com/quotes/42'];
        $withId = $make($quote + ['source_id' => 'quote:42']);
        $withKey = $make($quote + ['idempotency_key' => 'quotation-calculator:quote:43:contract']);
        $unknown = $make($quote + ['idempotency_key' => 'some-key']);
        $otherKey = $make($quote + ['idempotency_key' => 'other-app:quote:44:contract']);
        $own = $make([]);

        $items = collect($this->cashflow($this->token())->assertOk()->json('items'));
        $origins = fn (Contract $contract) => $items->where('source', 'contract:'.$contract->id)->map(fn (array $item) => $item['origin'] ?? 'none')->unique()->values()->all();

        $this->assertCount(10, $items);
        $this->assertSame([['app' => 'quotation-calculator', 'source' => 'quote:42']], $origins($withId), 'Every payment of the contract has it.');
        $this->assertSame([['app' => 'quotation-calculator', 'source' => 'quote:43']], $origins($withKey));
        foreach ([$unknown, $otherKey, $own] as $contract) {
            $this->assertSame(['none'], $origins($contract), 'It is not guessed from a title or an address.');
        }
    }
}
