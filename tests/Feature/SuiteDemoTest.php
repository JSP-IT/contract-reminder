<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\DeadlineTask;
use App\Models\Partner;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\TrackedDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET, POST and DELETE /api/suite/demo: the demo data of the Business Suite (integration contract 1). */
class SuiteDemoTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    /** The models that get demo rows. */
    private const MODELS = [User::class, Category::class, Partner::class, Contract::class, ContractDocument::class, ReminderDelivery::class, DeadlineTask::class, TrackedDocument::class, Setting::class];

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        // 9.00 in the application's time zone, Europe/Helsinki.
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    /** @param array<string, string> $query */
    private function demo(string $method, ?string $token, array $query = [], string $language = 'fi'): TestResponse
    {
        $headers = ['Accept' => 'application/json', 'Accept-Language' => $language];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->json($method, '/api/suite/demo'.($query === [] ? '' : '?'.http_build_query($query)), [], $headers);
    }

    private function token(string $subject, string $email, string $role): string
    {
        return $this->provider->sign($this->provider->person($subject, $email, $role));
    }

    private function adminToken(): string
    {
        return $this->token('sub-a', 'admin@example.com', 'admin');
    }

    private function caller(): User
    {
        return User::query()->where('oidc_subject', 'sub-a')->sole();
    }

    /** The number of demo rows in each table. @return array<string, int> */
    private function demoRows(): array
    {
        return collect(self::MODELS)->mapWithKeys(fn (string $model) => [class_basename($model) => $model::query()->where('demo', true)->count()])->all();
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        foreach (['GET', 'POST', 'DELETE'] as $method) {
            $this->demo($method, 'anything')->assertNotFound();
        }
    }

    public function test_viewers_and_editors_may_only_look_and_a_missing_token_gets_401(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        foreach (['GET', 'POST', 'DELETE'] as $method) {
            $this->demo($method, null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
            $this->demo($method, 'not.a.token')->assertUnauthorized();
            $this->demo($method, $this->token('sub-x', 'x@example.com', 'supervisor'))->assertForbidden();
        }
        foreach (['viewer', 'editor'] as $role) {
            $token = $this->token('sub-'.$role, $role.'@example.com', $role);
            $this->demo('GET', $token)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertExactJson(['contract' => 1, 'app' => self::CLIENT_ID, 'demo' => ['present' => false, 'items' => 0]]);
            $this->demo('POST', $token)->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
            $this->demo('DELETE', $token)->assertForbidden();
        }
        $this->assertSame(0, Contract::query()->count());

        // A viewer sees the demo data an administrator added, but cannot remove it.
        $this->demo('POST', $this->adminToken())->assertOk();
        $viewer = $this->token('sub-viewer', 'viewer@example.com', 'viewer');
        $this->demo('GET', $viewer)->assertOk()->assertJsonPath('demo.present', true);
        $this->demo('DELETE', $viewer)->assertForbidden();
        $this->assertSame(22, Contract::query()->count());
    }

    public function test_post_adds_marked_demo_data_and_a_second_post_leaves_one_set(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $started = microtime(true);
        $response = $this->demo('POST', $this->adminToken())->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertLessThan(2.0, microtime(true) - $started, 'Adding the demo data is fast.');

        $rows = $this->demoRows();
        $this->assertSame(['User' => 3, 'Category' => 6, 'Partner' => 17, 'Contract' => 22, 'ContractDocument' => 5, 'ReminderDelivery' => 2, 'DeadlineTask' => 1, 'TrackedDocument' => 1, 'Setting' => 1], $rows);
        $response->assertExactJson(['contract' => 1, 'app' => self::CLIENT_ID, 'demo' => ['present' => true, 'items' => array_sum($rows), 'records' => $this->records()]]);
        $this->assertSame(0, Contract::query()->where('demo', false)->count(), 'Every row the demo adds is marked.');
        $this->assertSame(0, Partner::query()->where('demo', false)->count());

        // One contract is a draft made from a quotation, waiting to be checked: it has no deadlines.
        $draft = Contract::query()->where('status', 'draft')->sole();
        $this->assertSame(['quotation-calculator', null, null], [$draft->source_app, $draft->source_url, $draft->next_deadline_on]);

        // The lease's notice deadline was sent as a task, without a link: the checklist is in another app's example data.
        $task = DeadlineTask::query()->sole();
        $lease = $task->contract;
        $this->assertSame(['notice', $lease->notice_deadline?->toDateString(), 'business-checklists', null, 'open'], [$task->deadline_type->value, $task->deadline_on->toDateString(), $task->app, $task->task_url, $task->task_status]);

        // The draft's liability insurance certificate is tracked in Document Expiry Tracker, also without a link.
        $certificate = TrackedDocument::query()->sole();
        $this->assertSame([$draft->id, 'document-expiry-tracker', null, 'expiring', '2026-03-24'], [$certificate->contract_id, $certificate->app, $certificate->url, $certificate->status, $certificate->expiry_on?->toDateString()]);

        // The caller is linked like at sign-in, is not a demo user and owns a share of the contracts.
        $caller = $this->caller();
        $this->assertFalse($caller->demo);
        $this->assertSame(['admin@example.com'], User::query()->where('demo', false)->pluck('email')->all());
        $this->assertSame(10, Contract::query()->where('owner_id', $caller->id)->count());

        // The other people are fictitious demo users who cannot sign in.
        $people = User::query()->where('demo', true)->orderBy('name')->get();
        $this->assertSame(['Anna Mäkinen', 'Juha Nieminen', 'Maija Virtanen'], $people->pluck('name')->all());
        foreach ($people as $person) {
            $this->assertStringEndsWith('@demo.invalid', $person->email);
            $this->assertNull($person->getRawOriginal('password'));
            $this->assertNull($person->oidc_subject);
            $this->assertFalse($person->email_reminders);
        }

        // A second POST replaces the set.
        $this->demo('POST', $this->adminToken())->assertOk()->assertJsonPath('demo.items', array_sum($rows));
        $this->assertSame($rows, $this->demoRows());
        $this->assertSame(22, Contract::query()->count());
        $this->assertSame(1, User::query()->whereRaw('lower(email) = ?', ['maija.virtanen@demo.invalid'])->count());

        $this->demo('GET', $this->adminToken())->assertOk()->assertJsonPath('demo', ['present' => true, 'items' => array_sum($rows), 'records' => $this->records()]);
    }

    public function test_the_demo_does_not_change_real_data(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $facilities = Category::query()->create(['name' => 'Toimitilat', 'color' => 'rose']);
        $real = Contract::factory()->fixedUntil('2026-06-30')->create(['title' => 'Real contract', 'category_id' => $facilities->id, 'created_at' => '2026-01-05 10:00:00', 'updated_at' => '2026-01-05 10:00:00']);
        Setting::current()->update(['organization_name' => 'Oikea Yritys Oy']);
        $before = [$real->fresh()->toArray(), $facilities->fresh()->toArray()];

        $this->demo('POST', $this->adminToken())->assertOk();

        // The real category of the same name is used, not changed or marked.
        $this->assertSame($before, [$real->fresh()->toArray(), $facilities->fresh()->toArray()]);
        $this->assertSame(5, Category::query()->where('demo', true)->count());
        $this->assertTrue(Contract::query()->where('demo', true)->where('category_id', $facilities->id)->exists());
        $this->assertSame('Oikea Yritys Oy', Setting::current()->organization_name);
        $this->assertFalse(Setting::current()->demo);

        $this->demo('DELETE', $this->adminToken())->assertOk()->assertJsonPath('demo', ['present' => false, 'items' => 0]);
        $this->assertSame($before, [$real->fresh()->toArray(), $facilities->fresh()->toArray()]);
        $this->assertSame('Oikea Yritys Oy', Setting::current()->organization_name);
    }

    public function test_delete_removes_only_the_demo_rows_and_keeps_real_records_that_refer_to_them(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->demo('POST', $this->adminToken())->assertOk();
        $caller = $this->caller();
        $this->assertSame('Esimerkki Oy', Setting::current()->organization_name);

        // Real records added while the demo data was there, referring to demo records.
        $maija = User::query()->where('demo', true)->where('name', 'Maija Virtanen')->sole();
        $partner = Partner::query()->where('demo', true)->firstOrFail();
        $category = Category::query()->where('demo', true)->firstOrFail();
        $real = Contract::factory()->fixedUntil('2026-04-30')->create([
            'title' => 'Real contract', 'owner_id' => $maija->id, 'created_by' => $maija->id,
            'partner_id' => $partner->id, 'category_id' => $category->id,
        ]);
        $delivery = ReminderDelivery::query()->create([
            'contract_id' => $real->id, 'user_id' => $maija->id, 'recipient' => 'someone@example.com', 'deadline_type' => 'expiry',
            'deadline_on' => '2026-04-30', 'offset_days' => 30, 'status' => ReminderDelivery::SENT, 'sent_at' => now(),
        ]);
        $demoContract = Contract::query()->where('demo', true)->firstOrFail();
        $demoContract->documents()->create(['label' => 'Added to a demo contract', 'location' => 'https://docs.example.com/x.pdf']);
        $realPartner = Partner::factory()->create(['name' => 'Real partner']);

        $this->demo('DELETE', $this->adminToken())->assertOk()
            ->assertExactJson(['contract' => 1, 'app' => self::CLIENT_ID, 'demo' => ['present' => false, 'items' => 0]]);

        $this->assertSame(array_fill_keys(array_map('class_basename', self::MODELS), 0), $this->demoRows());
        $this->assertSame([$real->id], Contract::query()->pluck('id')->all());
        $real->refresh();
        $this->assertSame([null, null, null, null], [$real->owner_id, $real->created_by, $real->partner_id, $real->category_id]);
        $this->assertNull($delivery->fresh()->user_id);
        $this->assertSame([$caller->id], User::query()->pluck('id')->all());
        $this->assertSame([$realPartner->id], Partner::query()->pluck('id')->all());
        $this->assertSame(0, Category::query()->count());
        $this->assertSame(0, ContractDocument::query()->count(), 'Documents of a demo contract go with it.');
        $this->assertNull(Setting::current()->organization_name);
        $this->assertFalse(Setting::current()->demo);

        // The application works as before.
        $this->actingAs($caller);
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('contracts.index'))->assertOk()->assertSee('Real contract');
        $this->get(route('contracts.show', $real))->assertOk();
        $this->get(route('partners.index'))->assertOk();
        $this->get(route('deadlines'))->assertOk();
        $this->get(route('calendar'))->assertOk();

        // DELETE without demo data changes nothing.
        $this->demo('DELETE', $this->adminToken())->assertOk()->assertJsonPath('demo.items', 0);
    }

    public function test_after_post_the_summary_and_todays_feed_have_something_for_the_caller(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->adminToken();
        $this->demo('POST', $token, ['tz' => 'Europe/Helsinki'], 'en')->assertOk();
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept-Language' => 'en'];

        $summary = collect($this->get('/api/suite/summary', $headers)->assertOk()->json('items'))->keyBy('id');
        $this->assertSame(
            ['overdue' => [3, 'danger'], 'notice_due' => [3, 'warning'], 'due_soon' => [9, 'warning'], 'active_contracts' => [19, 'neutral']],
            $summary->map(fn (array $i) => [$i['value'], $i['tone']])->all(),
        );

        $feed = collect($this->get('/api/suite/feed', $headers)->assertOk()->assertJsonPath('date', '2026-03-10')->json('items'));
        $agenda = $feed->where('kind', 'agenda');
        $this->assertSame([
            'Notice deadline: Accounting software subscription',
            'Review date: Occupational health care',
            'Contract ends: Fixed-term waste management',
        ], $agenda->pluck('title')->all());
        $this->assertSame(2, $agenda->filter(fn (array $i) => str_contains($i['detail'] ?? '', 'Owner: Test sub-a'))->count(), 'The caller owns two of the day\'s deadlines.');

        $activity = $feed->where('kind', 'activity')->values();
        $this->assertSame(['Contract added: Coffee machine rental', 'Contract added: Cloud backup service', 'Contract added: Club room renovation'], $activity->pluck('title')->all());
        $this->assertSame(['2026-03-10T07:25:00+02:00', '2026-03-10T08:40:00+02:00', '2026-03-10T08:50:00+02:00'], $activity->pluck('time')->all());
        $this->assertSame(['Added by Maija Virtanen', 'Added by Test sub-a', 'Added by Test sub-a'], $activity->pluck('detail')->all());

        // The demo users and the caller show up on the application's own pages too.
        $this->actingAs($this->caller())->get(route('contracts.index'))->assertOk()->assertSee('Maija Virtanen')->assertSee('Test sub-a');
    }

    public function test_the_demo_users_cannot_sign_in_or_be_linked_by_single_sign_on(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->demo('POST', $this->adminToken())->assertOk();
        $maija = User::query()->where('demo', true)->where('name', 'Maija Virtanen')->sole();

        // No password: no password is valid, and one that an administrator sets is refused too.
        $this->post(route('login'), ['email' => $maija->email, 'password' => 'anything at all'])->assertSessionHasErrors('email');
        $maija->forceFill(['password' => 'a password set later'])->save();
        $this->post(route('login'), ['email' => $maija->email, 'password' => 'a password set later'])->assertSessionHasErrors('email');
        $this->assertGuest();

        // A token with the demo user's address, even a verified one, is not linked to the demo user.
        $this->get('/api/suite/summary', ['Authorization' => 'Bearer '.$this->token('sub-m', $maija->email, 'editor')])->assertForbidden();
        $this->assertNull($maija->fresh()->oidc_subject);
        $this->assertSame(0, User::query()->where('oidc_subject', 'sub-m')->count());
    }

    public function test_the_content_is_in_the_requested_language(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $this->demo('POST', $this->adminToken(), [], 'en-GB,en;q=0.8')->assertOk();
        $this->assertTrue(Contract::query()->where('title', 'Office lease')->exists());
        $this->assertTrue(Category::query()->where('name', 'Facilities')->exists());
        $this->assertSame('Example Ltd', Setting::current()->organization_name);
        $this->assertSame('en', User::query()->where('demo', true)->value('locale'));

        $this->demo('POST', $this->adminToken(), [], 'fi')->assertOk();
        $this->assertTrue(Contract::query()->where('title', 'Toimitilan vuokrasopimus')->exists());
        $this->assertFalse(Contract::query()->where('title', 'Office lease')->exists());
        $this->assertSame('Esimerkki Oy', Setting::current()->organization_name);

        // Other languages get the application's default language, Finnish.
        $this->demo('POST', $this->adminToken(), [], 'de-DE')->assertOk();
        $this->assertTrue(Contract::query()->where('title', 'Toimitilan vuokrasopimus')->exists());
    }

    public function test_the_dates_are_relative_to_today_in_the_requested_time_zone(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->adminToken();

        $this->demo('POST', $token, ['tz' => 'Mars/Olympus'])->assertStatus(400)->assertJsonPath('message', 'invalid tz');
        $this->assertSame(0, Contract::query()->count());

        // At 9.00 in Helsinki it is still 9 March in Honolulu.
        $this->demo('POST', $token, ['tz' => 'Pacific/Honolulu'], 'en')->assertOk();
        $this->assertSame('2026-04-08', Contract::query()->where('title', 'Accounting software subscription')->sole()->end_date->toDateString());

        $feed = collect($this->get('/api/suite/feed?date=2026-03-09&tz=Pacific/Honolulu', ['Authorization' => 'Bearer '.$token, 'Accept-Language' => 'en'])->assertOk()->json('items'));
        $this->assertContains('Notice deadline: Accounting software subscription', $feed->pluck('title')->all());
        $this->assertSame(['2026-03-09T19:25:00-10:00', '2026-03-09T20:40:00-10:00', '2026-03-09T20:50:00-10:00'], $feed->where('kind', 'activity')->pluck('time')->values()->all());
    }

    /** @return array<string, string> The pages of the example contracts that other apps refer to. */
    private function records(): array
    {
        $page = fn (array $titles) => FakeOidcProvider::BASE_URL.'/contracts/'.Contract::query()->where('demo', true)->whereIn('title', $titles)->sole()->id;

        return [
            'contract-clubroom' => $page(['Club room renovation', 'Kerhohuoneen remontti']),
            'contract-maintenance' => $page(['Property maintenance agreement', 'Kiinteistön huoltosopimus']),
        ];
    }

    private function putLinks(?string $token, string $body): TestResponse
    {
        $headers = ['Accept' => 'application/json', 'Content-Type' => 'application/json'] + ($token === null ? [] : ['Authorization' => 'Bearer '.$token]);

        return $this->call('PUT', '/api/suite/demo/links', [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    public function test_the_answers_have_the_pages_of_the_records_that_other_apps_refer_to(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        foreach (['fi', 'en'] as $language) {
            $this->demo('POST', $this->adminToken(), [], $language)->assertOk()->assertJsonPath('demo.records', $this->records());
            $this->demo('GET', $this->token('sub-v', 'v@example.com', 'viewer'))->assertOk()->assertJsonPath('demo.records', $this->records());
        }

        // A record that is gone is left out.
        Contract::query()->where('demo', true)->where('reference', 'HS-2025-12')->delete();
        $this->assertSame(['contract-clubroom'], array_keys($this->demo('GET', $this->adminToken())->json('demo.records')));
        $this->demo('DELETE', $this->adminToken())->assertOk()->assertJsonMissingPath('demo.records');
    }

    public function test_the_links_to_other_apps_are_set_on_the_example_rows_only(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->adminToken();
        $this->demo('POST', $token, [], 'en')->assertOk();
        $draft = Contract::query()->where('demo', true)->where('title', 'Club room renovation')->sole();
        $lease = Contract::query()->where('demo', true)->where('title', 'Office lease')->sole();
        // Real rows that look the same, also on an example contract.
        $real = Contract::factory()->create();
        $real->forceFill(['source_app' => 'quotation-calculator', 'source_title' => 'Real', 'source_url' => null])->save();
        $task = DeadlineTask::query()->sole()->replicate()->forceFill(['contract_id' => $real->id, 'demo' => false]);
        $task->save();
        $document = TrackedDocument::query()->sole()->replicate()->forceFill(['contract_id' => $real->id, 'demo' => false]);
        $document->save();
        $long = 'https://documents.example.test/documents/7?'.str_repeat('x', 2000 - 43);
        $this->assertSame(2000, strlen($long));
        $body = (string) json_encode(['links' => [
            'quotation-clubroom' => 'https://quotes.example.test/quotes/5', 'document-clubroom-insurance' => $long,
            'task-contract-deadline' => 'http://checklists.localhost:8080/checklists/3', 'handover-evening' => 'https://handover.example.test/1',
        ]]);

        $before = $this->demo('GET', $token)->json();
        foreach ([1, 2] as $time) {
            $this->putLinks($token, $body)->assertOk()->assertExactJson($before);
        }

        $this->assertSame('https://quotes.example.test/quotes/5', $draft->refresh()->source_url);
        $this->assertSame(['app' => 'quotation-calculator', 'source' => 'quote:5'], $draft->origin());
        $this->assertSame($long, $draft->trackedDocuments()->sole()->url);
        $this->assertSame('http://checklists.localhost:8080/checklists/3', $lease->deadlineTasks()->sole()->task_url);
        $this->assertSame([null, null, null], [$real->refresh()->source_url, $task->refresh()->task_url, $document->refresh()->url]);

        // The pages show the links and still ask nothing about the example records.
        config(['oidc.task_urls' => 'https://checklists.example.test', 'oidc.documents_url' => 'https://documents.example.test']);
        $asked = count($this->provider->requestedUrls);
        $this->actingAs($this->caller())->withSession(['oidc_tokens' => ['user' => $this->caller()->id, 'access' => 'a', 'refresh' => null, 'expires' => now()->addHour()->getTimestamp()]]);
        $this->get(route('contracts.show', $draft))->assertOk()->assertSee('href="https://quotes.example.test/quotes/5"', false)->assertSee('href="'.$long.'"', false);
        $this->get(route('contracts.show', $lease))->assertOk()->assertSee('href="http://checklists.localhost:8080/checklists/3"', false);
        $this->assertCount($asked, $this->provider->requestedUrls);

        // The forecast tells which quotation the draft takes the place of, and an address without a number tells nothing.
        $forecast = fn () => collect($this->getJson('/api/suite/cashflow?'.http_build_query(['from' => now()->toDateString(), 'to' => now()->addDays(90)->toDateString()]), ['Authorization' => 'Bearer '.$token])
            ->assertOk()->json('items'))->where('source', 'contract:'.$draft->id)->values();
        $this->assertSame([['app' => 'quotation-calculator', 'source' => 'quote:5']], $forecast()->pluck('origin')->all());
        $this->putLinks($token, '{"links": {"quotation-clubroom": "https://quotes.example.test/quotes?id=5"}}')->assertOk();
        $this->assertCount(1, $forecast());
        $this->assertArrayNotHasKey('origin', $forecast()->first());

        // A fresh set has no links until they are brought again.
        $this->demo('POST', $token, [], 'en')->assertOk();
        $this->assertSame(0, Contract::query()->where('demo', true)->whereNotNull('source_url')->count());
        $this->assertSame(0, DeadlineTask::query()->whereNotNull('task_url')->count() + TrackedDocument::query()->whereNotNull('url')->count());
    }

    public function test_customer_management_finds_the_example_contracts_by_the_business_id_of_its_example_customer(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->adminToken();
        foreach (['en' => ['Club room renovation', 'Property maintenance agreement'], 'fi' => ['Kerhohuoneen remontti', 'Kiinteistön huoltosopimus']] as $language => $titles) {
            $this->demo('POST', $token, [], $language)->assertOk();
            $found = $this->getJson('/api/suite/customer-records?customer=customer:1&businessId=0000001-9', ['Authorization' => 'Bearer '.$token])->assertOk()->json('items');
            $this->assertSame($titles, array_column($found, 'title'));
        }
    }

    public function test_links_need_the_admin_role_and_the_right_shape(): void
    {
        $this->putLinks('anything', '{"links": {}}')->assertNotFound();
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->adminToken();
        $this->demo('POST', $token)->assertOk();

        $this->putLinks(null, '{"links": {}}')->assertUnauthorized();
        foreach (['viewer', 'editor'] as $role) {
            $this->putLinks($this->token('sub-'.$role, $role.'@example.com', $role), '{"links": {}}')->assertForbidden();
        }
        foreach (['', '[]', '{}', '{"links": []}', '{"links": ["https://a.example"]}', '{"links": "https://a.example"}', '{"links": {"quotation-clubroom": null}}', '{"links": {"quotation-clubroom": 5}}',
            '{"links": {"quotation-clubroom": "/contracts/1"}}', '{"links": {"quotation-clubroom": "javascript:alert(1)"}}', '{"links": {"quotation-clubroom": "ftp://a.example/x"}}', '{"links": {"unknown": "nothing"}}',
            (string) json_encode(['links' => ['quotation-clubroom' => 'https://a.example/'.str_repeat('x', 1983)]]),
            (string) json_encode(['links' => array_combine(array_map(fn (int $i) => 'key-'.$i, range(1, 101)), array_fill(0, 101, 'https://a.example/'))]),
        ] as $body) {
            $this->putLinks($token, $body)->assertStatus(400)->assertJsonPath('message', 'invalid links');
        }
        $this->assertSame(0, Contract::query()->whereNotNull('source_url')->count());
        $this->putLinks($token, '{"links": {}}')->assertOk();

        // Without example data there is nothing to link.
        $this->demo('DELETE', $token)->assertOk();
        $this->putLinks($token, '{"links": {"quotation-clubroom": "https://quotes.example.test/5"}}')->assertOk()->assertJsonPath('demo.present', false);
    }
}
