<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/customer-records: the contracts of a customer, for the customer's page in Customer Management. */
class SuiteCustomerRecordsTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    /** @param array<string, mixed> $query */
    private function records(?string $token, array $query = ['customer' => 'customer:12'], ?string $language = 'en'): TestResponse
    {
        return $this->getJson('/api/suite/customer-records?'.http_build_query($query), array_filter([
            'Authorization' => $token === null ? null : 'Bearer '.$token,
            'Accept-Language' => $language,
        ]));
    }

    private function tokenFor(User $user): string
    {
        return $this->provider->sign($this->provider->person('sub-'.$user->id, $user->email, $user->role->value));
    }

    private function partner(string $name, ?string $businessId = null, ?string $app = null, ?string $id = null): Partner
    {
        $partner = Partner::factory()->create(['name' => $name, 'business_id' => $businessId]);
        $partner->forceFill(['source_app' => $app, 'source_id' => $id])->save();

        return $partner;
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->records('anything')->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401_and_a_person_without_a_role_403(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $this->records(null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['error' => 'unauthorized', 'message' => 'Sign in: the request has no access token.']);
        $this->records('not.a.token')->assertUnauthorized()->assertJsonPath('error', 'invalid_token');
        $noRole = $this->provider->sign($this->provider->person('sub-x', 'x@example.com', 'supervisor'));
        $this->records($noRole, language: 'fi')->assertForbidden()
            ->assertExactJson(['error' => 'forbidden', 'message' => 'Sinulla ei ole pääsyä Sopimusmuistuttajaan. Kysy ylläpitäjältä.']);
    }

    public function test_invalid_parameters_get_400_with_a_message(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->tokenFor($this->viewer());

        foreach ([[], ['customer' => ''], ['customer' => 'two words'], ['customer' => str_repeat('1', 81)], ['customer' => ['customer:12']]] as $query) {
            $this->records($token, $query)->assertStatus(400)
                ->assertExactJson(['error' => 'validation', 'message' => 'customer must be an id: 1 to 80 letters, digits or the characters _ . : -']);
        }
        $this->records($token, ['customer' => 'customer:12', 'businessId' => str_repeat('1', 51)])->assertStatus(400)
            ->assertExactJson(['error' => 'validation', 'message' => 'businessId must be at most 50 characters.']);
        $many = implode(',', array_map(fn (int $i) => 'timesheet/customer:'.$i, range(1, 51)));
        foreach (['customer:3', 'contract-reminder/', '/partner:3', 'Contract/partner:3', 'contract-reminder/partner 3', 'contract-reminder/partner:3/4', 'contract-reminder/partner:3,', $many, ['contract-reminder/partner:3']] as $refs) {
            $this->records($token, ['customer' => 'customer:12', 'refs' => $refs])->assertStatus(400)
                ->assertExactJson(['error' => 'validation', 'message' => 'refs must be at most 50 records as app/id, separated by commas.']);
        }
        foreach (['0', '51', 'abc', '1.5'] as $limit) {
            $this->records($token, ['customer' => 'customer:12', 'limit' => $limit])->assertStatus(400)
                ->assertExactJson(['error' => 'validation', 'message' => 'limit must be a whole number from 1 to 50.']);
        }
    }

    public function test_the_contracts_of_the_partners_that_are_the_customer_are_given_newest_first(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->tokenFor($this->viewer());
        $referred = $this->partner('Northwind Oy', app: 'customer-management', id: 'customer:12');
        $sameId = $this->partner('Northwind Facilities', 'fi 12345678');
        $sameName = $this->partner('Northwind Oy', '7654321-0');
        $otherApp = $this->partner('Northwind Oy', app: 'quotation-calculator', id: 'customer:12');
        $first = Contract::factory()->fixedUntil('2027-12-31')->create(['title' => 'Maintenance', 'partner_id' => $referred->id, 'start_date' => '2025-01-01']);
        $draft = Contract::factory()->fixedUntil('2027-12-31')->create(['title' => 'Renovation', 'partner_id' => $sameId->id, 'start_date' => '2026-04-01', 'status' => 'draft']);
        $old = Contract::factory()->fixedUntil('2025-06-30')->create(['title' => 'Old lease', 'partner_id' => $referred->id, 'start_date' => '2024-01-01', 'archived_at' => '2025-07-01 12:00:00', 'value_amount' => '999.00', 'value_currency' => 'EUR', 'value_period' => 'monthly']);
        foreach ([$sameName, $otherApp] as $partner) {
            Contract::factory()->create(['partner_id' => $partner->id]);
        }
        Contract::factory()->create(['partner_id' => null]);

        $answer = $this->records($token, ['customer' => 'customer:12', 'businessId' => 'FI12345678'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $answer->assertExactJson(['contract' => 1, 'app' => self::CLIENT_ID, 'name' => 'Contract Reminder', 'total' => 3, 'items' => [
            ['id' => 'contract:'.$draft->id, 'kind' => 'contract', 'title' => 'Renovation', 'status' => 'draft', 'statusText' => 'Draft', 'date' => '2026-04-01', 'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$draft->id],
            ['id' => 'contract:'.$first->id, 'kind' => 'contract', 'title' => 'Maintenance', 'status' => 'active', 'statusText' => 'Active', 'date' => '2025-01-01', 'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$first->id],
            ['id' => 'contract:'.$old->id, 'kind' => 'contract', 'title' => 'Old lease', 'status' => 'archived', 'statusText' => 'Archived', 'date' => '2024-01-01', 'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$old->id],
        ]]);

        // Without a business ID, or with only spaces, those of the reference only.
        foreach ([[], ['businessId' => '  ']] as $more) {
            $this->records($token, ['customer' => 'customer:12'] + $more)->assertOk()->assertJsonPath('total', 2);
        }
        $this->records($token, ['customer' => 'customer:12', 'limit' => 1], 'fi')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('total', 2)->assertJsonPath('name', 'Sopimusmuistuttaja')->assertJsonPath('items.0.statusText', 'Voimassa');
        $this->records($token, ['customer' => 'customer:13'])->assertOk()->assertJsonPath('total', 0)->assertJsonPath('items', []);
    }

    public function test_the_other_records_of_the_customer_find_its_partners_too(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->tokenFor($this->viewer());
        $contract = fn (Partner $partner) => 'contract:'.Contract::factory()->create(['partner_id' => $partner->id, 'start_date' => '2026-01-01'])->id;
        $brought = $this->partner('Northwind Oy');
        $own = $contract($brought);
        $copied = $contract($this->partner('Northwind Oy', app: 'quotation-calculator', id: 'customer:3'));
        $merged = $contract($this->partner('Northwind Oy', app: 'customer-management', id: 'customer:8'));
        $linked = $this->partner('Northwind Oy', '1234567-8', 'customer-management', 'customer:12');
        $both = $contract($linked);
        $contract($this->partner('Northwind Oy'));
        $ids = function (string $refs, array $more = []) use ($token) {
            $answer = $this->records($token, ['customer' => 'customer:12', 'refs' => $refs] + $more)->assertOk();
            $this->assertSame($answer->json('total'), count($answer->json('items')));

            return array_column($answer->json('items'), 'id');
        };

        $this->assertSame([$both], $ids(''));
        // The partner here that was brought to Customer Management, and a partner linked to the same record of another app.
        $this->assertSame([$both, $own], $ids('contract-reminder/partner:'.$brought->id));
        $this->assertSame([$both, $copied], $ids('quotation-calculator/customer:3'));
        // The customer that was merged into this one.
        $this->assertSame([$both, $merged], $ids('customer-management/customer:8'));
        // A partner that is found in every way is there once.
        $this->assertSame([$both], $ids('contract-reminder/partner:'.$linked->id.',customer-management/customer:12', ['businessId' => '1234567-8']));
        // The same id in another app is another record.
        $this->assertSame([$both], $ids('quotation-calculator/partner:'.$brought->id.',timesheet/customer:3,contract-reminder/partner:9999'));
        $this->assertSame([$both], $ids(implode(',', array_map(fn (int $i) => 'timesheet/customer:'.$i, range(1, 50)))));
    }

    public function test_nobody_learns_of_a_confidential_contract_that_they_may_not_see(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $partner = $this->partner('Northwind Oy', app: 'customer-management', id: 'customer:12');
        [$owner, $creator, $other, $admin] = [$this->editor(), $this->editor(), $this->editor(), $this->admin()];
        Contract::factory()->confidential()->create(['partner_id' => $partner->id, 'owner_id' => $owner->id, 'created_by' => $creator->id]);

        foreach ([$owner, $creator, $admin] as $person) {
            $this->records($this->tokenFor($person))->assertOk()->assertJsonPath('total', 1)->assertJsonCount(1, 'items');
        }
        foreach ([[], ['refs' => 'contract-reminder/partner:'.$partner->id]] as $more) {
            $this->records($this->tokenFor($other), ['customer' => 'customer:12'] + $more)->assertOk()->assertJsonPath('total', 0)->assertJsonPath('items', []);
        }
    }
}
