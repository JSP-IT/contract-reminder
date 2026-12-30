<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Enums\RenewalType;
use App\Enums\ValueDirection;
use App\Enums\ValuePeriod;
use App\Models\Contract;
use App\Models\Partner;
use App\Models\User;
use App\Reminders\ReminderSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** POST /api/suite/contract-drafts: contract drafts made from other apps of Business Suite. */
class SuiteContractDraftTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private const SOURCE = ['app' => 'quotation-calculator', 'title' => 'Q-2026-0042 Office renovation', 'url' => 'https://quotes.example.test/quotes/42'];

    private const KEY = 'quotation-calculator:quote:42:contract';

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00'));
    }

    private function install(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
    }

    private function tokenFor(User $user, ?string $role = null): string
    {
        return $this->provider->sign($this->provider->person('sub-'.$user->id, $user->email, $role ?? $user->role->value));
    }

    /** @param array<string, mixed> $body */
    private function send(?string $token, array $body, ?string $key = null, ?string $language = null): TestResponse
    {
        return $this->postJson('/api/suite/contract-drafts', $body, array_filter([
            'Accept' => 'application/json',
            'Authorization' => $token === null ? null : 'Bearer '.$token,
            'Accept-Language' => $language,
            'Idempotency-Key' => $key,
        ]));
    }

    /** @return array<string, mixed> */
    private function body(array $fields = []): array
    {
        return $fields + [
            'title' => 'Office renovation',
            'reference' => 'Q-2026-0042',
            'partner' => [
                'name' => 'Example Customer Ltd',
                'businessId' => '1234567-8',
                'contactPerson' => 'Maija Virtanen',
                'email' => 'maija@example.com',
                'phone' => '+358 40 123 4567',
                'address' => "Example Street 1\n00100 Helsinki",
            ],
            'startDate' => '2027-01-04',
            'endDate' => '2027-03-31',
            'value' => ['amount' => '12500.00', 'currency' => 'EUR', 'period' => 'one_time'],
            'notes' => 'Accepted on 10.12.2026.',
            'source' => self::SOURCE,
        ];
    }

    private function draftOf(TestResponse $response): Contract
    {
        $id = (string) $response->json('draft.id');
        $this->assertMatchesRegularExpression('/^contract:\d+$/', $id);

        return Contract::query()->with('partner')->findOrFail((int) substr($id, 9));
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->send('anything', $this->body())->assertNotFound();
        $this->assertSame(0, Contract::query()->count());
    }

    public function test_a_missing_or_invalid_token_gets_401_and_a_person_without_a_role_or_deactivated_gets_403(): void
    {
        $this->install();

        $this->send(null, $this->body(), language: 'en')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['error' => 'unauthorized', 'message' => 'Sign in: the request has no access token.']);
        $this->send('not.a.token', $this->body())->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"')
            ->assertJsonPath('error', 'invalid_token');
        $expired = $this->provider->sign(['exp' => now()->getTimestamp() - 120] + $this->provider->person('sub-a', 'a@example.com', 'admin'));
        $this->send($expired, $this->body())->assertUnauthorized();

        $noRole = $this->provider->sign($this->provider->person('sub-x', 'x@example.com', 'supervisor'));
        $this->send($noRole, $this->body())->assertForbidden()->assertJsonPath('error', 'forbidden');

        $gone = $this->editor(['email' => 'gone@example.com', 'is_active' => false]);
        $this->send($this->tokenFor($gone), $this->body())->assertForbidden();

        $this->assertSame(0, Contract::query()->count());
    }

    public function test_a_viewer_cannot_make_drafts(): void
    {
        $this->install();
        $viewer = $this->viewer(['email' => 'ville@example.com']);

        $this->send($this->tokenFor($viewer), $this->body(), self::KEY, 'fi')->assertForbidden()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['error' => 'forbidden', 'message' => 'Sinulla ei ole oikeutta lisätä sopimuksia Sopimusmuistuttajaan. Kysy ylläpitäjältä.']);
        $this->assertSame(0, Contract::query()->count());
        $this->assertSame(0, Partner::query()->count());
    }

    public function test_an_editor_makes_a_draft_with_a_new_partner_and_a_link_back(): void
    {
        $this->install();
        Mail::fake();
        $editor = $this->editor(['email' => 'eeva@example.com']);

        $response = $this->send($this->tokenFor($editor), $this->body(), self::KEY)->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('Idempotent-Replayed');
        $contract = $this->draftOf($response);
        $partner = Partner::query()->sole();
        $response->assertExactJson([
            'contract' => 1,
            'app' => self::CLIENT_ID,
            'draft' => [
                'id' => 'contract:'.$contract->id,
                'title' => 'Office renovation',
                'status' => 'draft',
                'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$contract->id,
                'partner' => ['id' => 'partner:'.$partner->id, 'name' => 'Example Customer Ltd'],
            ],
        ]);

        $this->assertSame(ContractStatus::Draft, $contract->status);
        $this->assertSame(RenewalType::Fixed, $contract->renewal_type);
        $this->assertSame(['2027-01-04', '2027-03-31'], [$contract->start_date->toDateString(), $contract->end_date?->toDateString()]);
        $this->assertSame(['12500.00', 'EUR', ValuePeriod::OneTime, ValueDirection::Income, null], [$contract->value_amount, $contract->value_currency, $contract->value_period, $contract->value_direction, $contract->value_vat_rate]);
        $this->assertSame(['Q-2026-0042', 'Accepted on 10.12.2026.'], [$contract->reference, $contract->notes]);
        $this->assertSame([$editor->id, $editor->id], [$contract->owner_id, $contract->created_by]);
        $this->assertSame(['quotation-calculator', 'Q-2026-0042 Office renovation', 'https://quotes.example.test/quotes/42'],
            [$contract->source_app, $contract->source_title, $contract->source_url]);
        $this->assertSame([self::KEY, $editor->id], [$contract->idempotency_key, $contract->idempotency_user_id]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $contract->idempotency_fingerprint);
        $this->assertFalse($contract->demo);
        $this->assertSame(
            ['Example Customer Ltd', '1234567-8', 'Maija Virtanen', 'maija@example.com', '+358 40 123 4567', "Example Street 1\n00100 Helsinki"],
            [$partner->name, $partner->business_id, $partner->contact_person, $partner->email, $partner->phone, $partner->address],
        );

        // A draft has no deadlines and sends nothing: not on the dashboard, not in the reminders.
        $this->assertNull($contract->next_deadline_on);
        $this->assertSame([], $contract->schedule()->deadlines);
        $this->travelTo(CarbonImmutable::parse('2027-03-30 09:00:00'));
        app(ReminderSender::class)->run(CarbonImmutable::today());
        Mail::assertNothingSent();
    }

    public function test_a_draft_without_an_end_date_or_value_is_indefinite(): void
    {
        $this->install();
        $editor = $this->editor();

        $contract = $this->draftOf($this->send($this->tokenFor($editor), [
            'title' => '  Cleaning   contract ',
            'startDate' => '2027-01-01',
            'endDate' => null,
            'unknownField' => 'is ignored',
        ])->assertCreated()->assertJsonPath('draft.partner', null));

        $this->assertSame('Cleaning contract', $contract->title);
        $this->assertSame(RenewalType::Indefinite, $contract->renewal_type);
        $this->assertNull($contract->end_date);
        $this->assertNull($contract->partner_id);
        $this->assertNull($contract->value_amount);
        $this->assertNull($contract->source_app);
        $this->assertNull($contract->idempotency_key);
        $this->assertNull($contract->idempotency_fingerprint);
    }

    public function test_an_existing_partner_is_reused_by_business_id_or_name_and_never_changed(): void
    {
        $this->install();
        $token = $this->tokenFor($this->editor());
        $byId = Partner::factory()->create(['name' => 'Customer Old Name Oy', 'business_id' => '1234567-8', 'email' => 'old@example.com']);
        $byName = Partner::factory()->create(['name' => 'Kahvila Pikkukuppi', 'business_id' => null]);
        $otherId = Partner::factory()->create(['name' => 'Same Name Ltd', 'business_id' => '7654321-0']);
        $demo = Partner::factory()->create(['name' => 'Example Partner Ltd']);
        $demo->forceFill(['demo' => true])->save();

        // The business ID wins, compared without spaces and case.
        $first = $this->draftOf($this->send($token, $this->body(['partner' => ['name' => 'Example Customer Ltd', 'businessId' => ' 1234567-8 ']]))->assertCreated());
        $this->assertSame($byId->id, $first->partner_id);
        $this->assertSame(['Customer Old Name Oy', 'old@example.com'], [$byId->fresh()?->name, $byId->fresh()?->email]);

        // The name, compared without case and extra spaces, when the partner has no business ID.
        $second = $this->draftOf($this->send($token, $this->body(['partner' => ['name' => 'KAHVILA  pikkukuppi', 'businessId' => '2222222-2']]))->assertCreated());
        $this->assertSame($byName->id, $second->partner_id);

        // A partner with another business ID is another company, and example data is never used.
        $third = $this->draftOf($this->send($token, $this->body(['partner' => ['name' => 'Same Name Ltd', 'businessId' => '1111111-1']]))->assertCreated());
        $this->assertNotSame($otherId->id, $third->partner_id);
        $fourth = $this->draftOf($this->send($token, $this->body(['partner' => ['name' => 'Example Partner Ltd']]))->assertCreated());
        $this->assertNotSame($demo->id, $fourth->partner_id);
        $this->assertFalse($fourth->partner?->demo);

        $this->assertSame(6, Partner::query()->count());
    }

    public function test_a_partner_with_the_reference_is_used_first_and_a_new_partner_keeps_it(): void
    {
        $this->install();
        $token = $this->tokenFor($this->editor());
        $reference = ['app' => 'customer-management', 'id' => 'customer:12'];
        $details = ['name' => 'Example Customer Ltd', 'businessId' => '1234567-8'];
        $partnerOf = fn (array $partner): ?Partner => $this->draftOf($this->send($token, $this->body(['partner' => $partner]))->assertCreated())->partner;
        $sourceOf = fn (?Partner $p): array => [$p?->source_app, $p?->source_id, $p?->source_title, $p?->source_url];

        // Found by the business ID or the name: the partner is used as it is and gets no link.
        $byId = Partner::factory()->create(['name' => 'Customer Old Name Oy', 'business_id' => '1234567-8']);
        $byName = Partner::factory()->create(['name' => 'Kahvila Pikkukuppi', 'business_id' => null]);
        $before = [$byId->fresh()?->getAttributes(), $byName->fresh()?->getAttributes()];
        $this->travel(5)->seconds();
        $this->assertSame($byId->id, $partnerOf($details + $reference)?->id);
        $this->assertSame($byName->id, $partnerOf(['name' => 'Kahvila Pikkukuppi'] + $reference)?->id);
        $this->assertSame($before, [$byId->fresh()?->getAttributes(), $byName->fresh()?->getAttributes()]);

        // The partner with the reference wins, also when the business ID and the name are those of others.
        $linked = Partner::factory()->create(['name' => 'Linked Oy', 'business_id' => '7654321-0']);
        $linked->forceFill(['source_app' => 'customer-management', 'source_id' => 'customer:12', 'source_title' => 'Linked Oy', 'source_url' => 'https://customers.example.test/customers/12'])->save();
        $attributes = $linked->fresh()?->getAttributes();
        $this->travel(5)->seconds();
        $this->assertSame($linked->id, $partnerOf($details + $reference)?->id);
        $this->assertSame($attributes, $linked->fresh()?->getAttributes());

        // The same id in another app is another customer, and example data is not used.
        $this->assertSame($byId->id, $partnerOf($details + ['app' => 'quotation-calculator', 'id' => 'customer:12'])?->id);
        $demo = Partner::factory()->create(['name' => 'Demo Oy']);
        $demo->forceFill(['demo' => true, 'source_app' => 'customer-management', 'source_id' => 'customer:99'])->save();
        $new = $partnerOf(['name' => 'Brand New Oy', 'app' => 'customer-management', 'id' => 'customer:99']);
        $this->assertNotSame($demo->id, $new?->id);
        $this->assertSame(['customer-management', 'customer:99', 'Brand New Oy', null], $sourceOf($new));

        // Next time the new partner is found by the reference alone.
        $this->assertSame($new?->id, $partnerOf(['name' => 'Renamed Oy', 'businessId' => '3333333-3', 'app' => 'customer-management', 'id' => 'customer:99'])?->id);
        $this->assertSame([null, null, null, null], $sourceOf($partnerOf(['name' => 'Without Reference Oy', 'app' => null, 'id' => null])));

        // The new partner's page works without an address in the other app.
        $this->actingAs($this->viewer())->get(route('partners.show', $new))->assertOk()->assertSee('data-partner-source', false)->assertSee('Brand New Oy');
    }

    public function test_a_namesake_linked_to_another_customer_is_not_used(): void
    {
        $this->install();
        $token = $this->tokenFor($this->editor());
        $namesake = Partner::factory()->create(['name' => 'Matti Example', 'business_id' => null]);
        $namesake->forceFill(['source_app' => 'customer-management', 'source_id' => 'customer:9'])->save();
        $partnerOf = fn (array $reference): ?Partner => $this->draftOf($this->send($token, $this->body(['partner' => ['name' => 'Matti Example'] + $reference]))->assertCreated())->partner;

        $new = $partnerOf(['app' => 'customer-management', 'id' => 'customer:12']);
        $this->assertNotSame($namesake->id, $new?->id);
        $this->assertSame('customer:12', $new?->source_id);
        // A customer of another app, or one without a reference, may be the same.
        $this->assertSame($namesake->id, $partnerOf(['app' => 'quotation-calculator', 'id' => 'customer:12'])?->id);
        $this->assertSame($namesake->id, $partnerOf([])?->id);
    }

    public function test_a_reference_to_a_partner_here_is_that_partner(): void
    {
        $this->install();
        $token = $this->tokenFor($this->editor());
        $own = Partner::factory()->create(['name' => 'Our Partner Oy', 'business_id' => null]);

        // The other app copied its customer from this app's directory.
        $draft = $this->draftOf($this->send($token, $this->body(['partner' => ['name' => 'Other Name Oy', 'app' => self::CLIENT_ID, 'id' => 'partner:'.$own->id]]))->assertCreated());
        $this->assertSame($own->id, $draft->partner_id);
        // One that is not here any more gives a new partner, which is not linked to this app itself.
        $draft = $this->draftOf($this->send($token, $this->body(['partner' => ['name' => 'Gone Oy', 'app' => self::CLIENT_ID, 'id' => 'partner:9999']]))->assertCreated());
        $this->assertSame(['Gone Oy', null, null], [$draft->partner?->name, $draft->partner?->source_app, $draft->partner?->source_id]);
    }

    public function test_a_retry_that_only_adds_the_reference_of_the_partner_finds_the_draft(): void
    {
        $this->install();
        $token = $this->tokenFor($this->editor());
        $partner = $this->body()['partner'];
        $with = fn (string $id, array $more = []): array => $this->body($more + ['partner' => $partner + ['app' => 'customer-management', 'id' => $id]]);

        // A request of a version that did not tell the reference, then the same with it, with and without the source's id.
        $first = $this->send($token, $this->body(), self::KEY)->assertCreated()->json('draft.id');
        $sourceId = ['source' => self::SOURCE + ['id' => 'quote:42']];
        foreach ([$with('customer:12'), $this->body($sourceId), $with('customer:12', $sourceId)] as $body) {
            $this->send($token, $body, self::KEY)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('draft.id', $first);
        }
        $this->send($token, $with('customer:12', ['title' => 'Another']), self::KEY)->assertStatus(422);
        $this->assertNull(Partner::query()->sole()->source_id, 'A retry changes nothing.');

        // A request made with the reference: another customer is another request.
        $this->send($token, $with('customer:12', $sourceId), 'another-key')->assertCreated();
        $this->send($token, $with('customer:12', $sourceId), 'another-key')->assertOk();
        $this->send($token, $with('customer:13', $sourceId), 'another-key')->assertStatus(422)->assertJsonPath('error', 'idempotency_key_reused');
        $this->assertSame([2, 1], [Contract::query()->count(), Partner::query()->count()]);
    }

    public function test_partner_details_that_the_partner_page_would_refuse_are_left_out(): void
    {
        $this->install();
        $contract = $this->draftOf($this->send($this->tokenFor($this->editor()), $this->body([
            'partner' => ['name' => 'Odd Details Ltd', 'email' => 'not an address', 'phone' => 'call Maija'],
        ]))->assertCreated());

        $this->assertSame(['Odd Details Ltd', null, null], [$contract->partner?->name, $contract->partner?->email, $contract->partner?->phone]);
    }

    public function test_the_same_key_gives_the_same_draft_and_another_request_with_it_is_refused(): void
    {
        $this->install();
        $editor = $this->editor();
        $token = $this->tokenFor($editor);

        $first = $this->send($token, $this->body(), self::KEY)->assertCreated();
        $again = $this->send($token, $this->body(), self::KEY)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json('draft'), $again->json('draft'));
        $this->assertSame(1, Contract::query()->count());
        $this->assertSame(1, Partner::query()->count());

        // The same key with other details: 422, and nothing is made.
        $this->send($token, $this->body(['startDate' => '2027-02-01']), self::KEY, 'en')->assertStatus(422)
            ->assertExactJson(['error' => 'idempotency_key_reused', 'message' => 'The Idempotency-Key was already used with another request. A contract draft was made from the first one.']);
        $this->assertSame(1, Contract::query()->count());

        // Keys belong to the person: another person's key makes their own draft.
        $other = $this->editor(['email' => 'other@example.com']);
        $this->send($this->tokenFor($other), $this->body(), self::KEY)->assertCreated();
        $this->assertSame(2, Contract::query()->count());

        // A changed draft is still the one: the answer gives its current state, and an activated one says so.
        $draft = $this->draftOf($first);
        $draft->update(['status' => ContractStatus::Active, 'title' => 'Office renovation, phase 1']);
        $this->send($token, $this->body(), self::KEY)->assertOk()
            ->assertJsonPath('draft.status', 'active')->assertJsonPath('draft.title', 'Office renovation, phase 1');

        // Once deleted, the same key makes a new draft.
        $draft->delete();
        $this->send($token, $this->body(), self::KEY)->assertCreated();
    }

    public function test_invalid_input_is_refused_with_the_fields_and_nothing_is_made(): void
    {
        $this->install();
        $token = $this->tokenFor($this->editor());

        $this->send($token, $this->body(), 'bad key!', 'en')->assertStatus(400)
            ->assertJsonPath('error', 'validation')->assertJsonPath('issues.0.path', 'Idempotency-Key');
        $this->send($token, $this->body(), str_repeat('k', 81))->assertStatus(400);

        $this->call('POST', '/api/suite/contract-drafts', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], '[1, 2]')->assertStatus(400)->assertJsonPath('error', 'invalid_json');
        $this->call('POST', '/api/suite/contract-drafts', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'text/plain', 'HTTP_ACCEPT' => 'application/json',
        ], json_encode($this->body()))->assertStatus(400)->assertJsonPath('error', 'invalid_json');

        $cases = [
            'title' => [['title' => null], ['title' => '   '], ['title' => str_repeat('t', 201)], ['title' => 42]],
            'reference' => [['reference' => str_repeat('r', 101)]],
            'startDate' => [['startDate' => null], ['startDate' => '2027-02-30'], ['startDate' => '04.01.2027'], ['startDate' => '1899-12-31']],
            'endDate' => [['endDate' => '2026-12-31'], ['endDate' => '2200-01-01']],
            'partner' => [['partner' => 'Example Customer Ltd']],
            'partner.name' => [['partner' => ['businessId' => '1234567-8']], ['partner' => ['name' => str_repeat('n', 201)]]],
            'partner.businessId' => [['partner' => ['name' => 'X', 'businessId' => str_repeat('1', 51)]]],
            'partner.app' => [['partner' => ['name' => 'X', 'id' => 'customer:12']], ['partner' => ['name' => 'X', 'app' => 'Customer Management', 'id' => 'customer:12']],
                ['partner' => ['name' => 'X', 'app' => 42, 'id' => 'customer:12']], ['partner' => ['name' => 'X', 'app' => null, 'id' => 'customer:12']]],
            'partner.id' => [['partner' => ['name' => 'X', 'app' => 'customer-management']], ['partner' => ['name' => 'X', 'app' => 'customer-management', 'id' => 'customer 12']],
                ['partner' => ['name' => 'X', 'app' => 'customer-management', 'id' => str_repeat('1', 81)]], ['partner' => ['name' => 'X', 'app' => 'customer-management', 'id' => 12]]],
            'value' => [['value' => '12500.00']],
            'value.amount' => [['value' => ['amount' => 12500, 'currency' => 'EUR']], ['value' => ['amount' => '12500,00', 'currency' => 'EUR']],
                ['value' => ['amount' => '1.005', 'currency' => 'EUR']], ['value' => ['amount' => '-1.00', 'currency' => 'EUR']], ['value' => ['amount' => '1e3', 'currency' => 'EUR']]],
            'value.currency' => [['value' => ['amount' => '1.00', 'currency' => 'eur']], ['value' => ['amount' => '1.00']]],
            'value.period' => [['value' => ['amount' => '1.00', 'currency' => 'EUR', 'period' => 'weekly']]],
            'notes' => [['notes' => str_repeat('n', 10001)]],
            'source.app' => [['source' => ['app' => 'Quotation Calculator']], ['source' => ['title' => 'Q-1']]],
            'source.id' => [['source' => ['app' => 'quotation-calculator', 'id' => 'quote 42']], ['source' => ['app' => 'quotation-calculator', 'id' => 42]]],
            'source.url' => [['source' => ['app' => 'quotation-calculator', 'url' => 'javascript:alert(1)']], ['source' => ['app' => 'quotation-calculator', 'url' => '/quotes/42']]],
        ];
        foreach ($cases as $path => $bodies) {
            foreach ($bodies as $fields) {
                $response = $this->send($token, $this->body($fields), self::KEY, 'fi')->assertStatus(400)->assertJsonPath('error', 'validation')
                    ->assertJsonPath('message', 'Sopimusluonnoksesta puuttuu tietoja tai niissä on virheitä.');
                $this->assertContains($path, array_column((array) $response->json('issues'), 'path'), json_encode($fields) ?: '');
            }
        }

        // Every problem is reported at once.
        $response = $this->send($token, ['title' => '', 'startDate' => 'soon', 'source' => ['app' => 'X']])->assertStatus(400);
        $this->assertSame(['title', 'startDate', 'source.app'], array_column((array) $response->json('issues'), 'path'));

        $this->assertSame(0, Contract::query()->count());
        $this->assertSame(0, Partner::query()->count());
        // A refused request does not use up the key.
        $this->send($token, $this->body(), self::KEY)->assertCreated();
    }

    public function test_the_id_of_the_source_is_kept_and_a_retry_after_an_update_of_the_other_app_finds_the_draft(): void
    {
        $this->install();
        $token = $this->tokenFor($this->editor(['email' => 'editor@example.com']));
        $withId = ['source' => self::SOURCE + ['id' => 'quote:42']];

        // A draft of a version that did not tell the id, and the same request with it.
        $first = $this->send($token, $this->body(), self::KEY)->assertCreated()->json('draft.id');
        $this->assertNull(Contract::query()->sole()->source_id);
        $this->send($token, $this->body($withId), self::KEY)->assertOk()->assertJsonPath('draft.id', $first);
        $this->send($token, $this->body(['title' => 'Another'] + $withId), self::KEY)->assertStatus(422);

        $this->send($token, $this->body($withId), 'another-key')->assertCreated();
        $contract = Contract::query()->latest('id')->firstOrFail();
        $this->assertSame('quote:42', $contract->source_id);
        $this->assertSame(['app' => 'quotation-calculator', 'source' => 'quote:42'], $contract->origin());
        $this->send($token, $this->body(['source' => self::SOURCE + ['id' => 'quote:43']]), 'another-key')->assertStatus(422);
        $this->assertSame(2, Contract::query()->count());
    }

    public function test_the_draft_shows_its_source_and_is_activated_on_its_page(): void
    {
        $this->install();
        $editor = $this->editor(['email' => 'eeva@example.com', 'locale' => 'en']);
        $contract = $this->draftOf($this->send($this->tokenFor($editor), $this->body(), self::KEY)->assertCreated());

        $this->actingAs($editor)->get(route('contracts.show', $contract))->assertOk()
            ->assertSee('This contract is a draft')
            ->assertSee('From Quotation Calculator: Q-2026-0042 Office renovation')
            ->assertSee('href="https://quotes.example.test/quotes/42"', false)
            ->assertSee('A draft has no deadlines.')
            ->assertSee(route('contracts.activate', $contract), false)
            ->assertDontSee(route('contracts.end', $contract), false)
            ->assertDontSee(route('contracts.reopen', $contract), false);

        // Drafts are among the open contracts, can be listed on their own and are counted on the dashboard, but not as active.
        $this->actingAs($editor)->get(route('contracts.index'))->assertOk()->assertSee('Office renovation');
        $this->actingAs($editor)->get(route('contracts.index', ['status' => 'draft']))->assertOk()->assertSee('Office renovation');
        $this->actingAs($editor)->get(route('contracts.index', ['status' => 'active']))->assertOk()->assertDontSee('Office renovation');
        $this->actingAs($editor)->get(route('dashboard'))->assertOk()->assertSee('1 contract draft is waiting to be checked and activated.');

        // Ending or reopening a draft makes no sense; activating it does.
        $this->actingAs($editor)->post(route('contracts.end', $contract))->assertStatus(409);
        $this->actingAs($editor)->post(route('contracts.reopen', $contract))->assertStatus(409);
        $this->actingAs($this->viewer())->post(route('contracts.activate', $contract))->assertForbidden();
        $this->actingAs($editor)->post(route('contracts.activate', $contract))->assertRedirect()
            ->assertSessionHas('status', 'Contract activated. Its deadlines and reminders are now in use.');
        $contract->refresh();
        $this->assertSame(ContractStatus::Active, $contract->status);
        $this->assertSame('2027-03-31', $contract->next_deadline_on?->toDateString());
        $this->actingAs($editor)->post(route('contracts.activate', $contract))->assertStatus(409);
        $this->actingAs($editor)->get(route('dashboard'))->assertOk()->assertDontSee('waiting to be checked');

        // Editing the draft keeps the source.
        $this->assertSame('quotation-calculator', $contract->source_app);
    }

    public function test_a_contract_without_a_source_shows_none(): void
    {
        $editor = $this->editor();
        $contract = Contract::factory()->create(['created_by' => $editor->id]);

        $this->actingAs($editor)->get(route('contracts.show', $contract))->assertOk()
            ->assertDontSee('data-contract-source', false)->assertDontSee('data-draft-notice', false);
    }
}
