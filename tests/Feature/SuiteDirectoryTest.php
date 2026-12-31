<?php

namespace Tests\Feature;

use App\Directory\Directory;
use App\Directory\DirectoryResult;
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
 * GET /api/suite/directory (the partners for other suite apps) and the partner form's search in another app's
 * directory (SUITE_DIRECTORY_URL, normally the customers of Customer Management and Quotation Calculator).
 */
class SuiteDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private const QUOTES = 'https://quotes.example.test';

    private const CUSTOMERS = 'https://customers.example.test';

    private FakeOidcProvider $provider;

    /** @var list<Request> */
    private array $directoryRequests = [];

    /** @var array<string, mixed>|null What the other app's directory answers; null for a connection failure. */
    private ?array $answer = null;

    private int $status = 200;

    /** What Customer Management answers in the tests with both apps; null for a connection failure. */
    private mixed $managed = null;

    private int $managedStatus = 200;

    private function install(bool $directory = true): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        config(['oidc.directory_url' => $directory ? self::QUOTES : '']);
        $this->answer = self::customers();
        $this->provider->others = function (Request $request) {
            if (! str_starts_with($request->url(), self::QUOTES.Directory::PATH)) {
                return null;
            }
            $this->directoryRequests[] = $request;

            return $this->answer === null ? Http::failedConnection() : Http::response($this->answer, $this->status);
        };
    }

    /** @return array<string, mixed> */
    private static function customers(): array
    {
        return ['contract' => 1, 'app' => 'quotation-calculator', 'name' => 'Quotation Calculator', 'items' => [
            [
                'id' => 'customer:7', 'name' => 'Northwind Facilities Oy', 'businessId' => '1234567-8', 'contactPerson' => 'Aino Example',
                'email' => 'aino@example.com', 'phone' => '+358 40 765 4321', 'address' => "Example Street 1\r\n\r\n00100 Helsinki",
                'url' => self::QUOTES.'/customers?edit=7',
            ],
            [
                'id' => 'customer:9', 'name' => 'Pine Valley Cleaning', 'businessId' => '', 'contactPerson' => '',
                'email' => 'not an address', 'phone' => 'call reception', 'address' => '', 'url' => self::QUOTES.'/customers?edit=9',
            ],
        ]];
    }

    private function tokenFor(User $user, ?string $role = null): string
    {
        return $this->provider->sign($this->provider->person('sub-'.$user->id, $user->email, $role ?? $user->role->value));
    }

    private function directory(?string $token, string $query = '', ?string $language = null): TestResponse
    {
        return $this->getJson('/api/suite/directory'.$query, array_filter([
            'Authorization' => $token === null ? null : 'Bearer '.$token,
            'Accept-Language' => $language,
        ]));
    }

    /** A person signed in with single sign-on, with their tokens in the session. */
    private function signedIn(User $user, int $expiresIn = 300, ?string $refresh = 'refresh-1'): static
    {
        return $this->actingAs($user)->withSession([SessionTokens::SESSION_KEY => [
            'user' => $user->id, 'access' => 'access-1', 'refresh' => $refresh, 'expires' => now()->getTimestamp() + $expiresIn,
        ]]);
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->directory('anything')->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401_and_a_person_without_a_role_gets_403(): void
    {
        $this->install();

        $this->directory(null, language: 'en')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['error' => 'unauthorized', 'message' => 'Sign in: the request has no access token.']);
        $this->directory('not.a.token')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"')
            ->assertJsonPath('error', 'invalid_token');
        $noRole = $this->provider->sign($this->provider->person('sub-x', 'x@example.com', 'supervisor'));
        $this->directory($noRole, language: 'fi')->assertForbidden()
            ->assertExactJson(['error' => 'forbidden', 'message' => 'Sinulla ei ole pääsyä Sopimusmuistuttajaan. Kysy ylläpitäjältä.']);
    }

    public function test_every_role_finds_partners_by_name_business_id_contact_person_or_email(): void
    {
        $this->install();
        $viewer = $this->viewer(['email' => 'viewer@example.com']);
        $landlord = Partner::factory()->create([
            'name' => 'Kiinteistö Oy Esimerkki', 'business_id' => '1234567-8', 'contact_person' => 'Pekka Puhakka', 'email' => 'pekka@example.com',
            'phone' => '+358 40 123 4567', 'address' => "Katu 1\n00100 Helsinki", 'website' => 'https://kiinteisto.example.com', 'notes' => 'Avaimet: aula',
        ]);
        $cloud = Partner::factory()->create(['name' => 'Cloud Ltd', 'business_id' => null, 'contact_person' => null, 'email' => null, 'phone' => null, 'address' => null]);
        $token = $this->tokenFor($viewer);

        $all = $this->directory($token, language: 'en')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->assertSame([1, self::CLIENT_ID, 'Contract Reminder'], [$all['contract'], $all['app'], $all['name']]);
        $this->assertSame([
            ['id' => 'partner:'.$cloud->id, 'name' => 'Cloud Ltd', 'businessId' => '', 'contactPerson' => '', 'email' => '', 'phone' => '', 'address' => '',
                'url' => FakeOidcProvider::BASE_URL.'/partners/'.$cloud->id],
            ['id' => 'partner:'.$landlord->id, 'name' => 'Kiinteistö Oy Esimerkki', 'businessId' => '1234567-8', 'contactPerson' => 'Pekka Puhakka',
                'email' => 'pekka@example.com', 'phone' => '+358 40 123 4567', 'address' => "Katu 1\n00100 Helsinki",
                'url' => FakeOidcProvider::BASE_URL.'/partners/'.$landlord->id],
        ], $all['items'], 'Sorted by name; notes and the website stay in the app.');

        foreach (['?q=KIINTEIST', '?q=1234567', '?q=puhakka', '?q=PEKKA@EXAMPLE', '?q=%20esimerkki%20'] as $query) {
            $this->assertSame(['partner:'.$landlord->id], array_column($this->directory($token, $query)->assertOk()->json('items'), 'id'), $query);
        }
        $this->assertSame([], $this->directory($token, '?q=nothing')->assertOk()->json('items'));
        $this->assertCount(1, $this->directory($token, '?limit=1')->assertOk()->json('items'));
        $this->assertSame('Sopimusmuistuttaja', $this->directory($token, language: 'fi')->json('name'));
    }

    public function test_invalid_parameters_get_400_with_a_message(): void
    {
        $this->install();
        $token = $this->tokenFor($this->editor());

        $this->directory($token, '?q='.str_repeat('a', 101), 'en')->assertStatus(400)
            ->assertExactJson(['error' => 'validation', 'message' => 'q must be at most 100 characters.']);
        foreach (['0', '51', 'abc', '-1', '1.5'] as $limit) {
            $this->directory($token, '?limit='.$limit, 'en')->assertStatus(400)
                ->assertExactJson(['error' => 'validation', 'message' => 'limit must be a whole number from 1 to 50.']);
        }
        $this->directory($token, '?q[]=x')->assertStatus(400)->assertJsonPath('error', 'validation');
    }

    public function test_without_the_directory_setting_the_partner_form_has_no_search(): void
    {
        $this->install(directory: false);
        $editor = $this->editor();

        $this->signedIn($editor)->get(route('partners.create', ['lookup' => 'north']))->assertOk()
            ->assertDontSee('data-directory-lookup', false)->assertDontSee(__('partners.lookup.title'));
        $this->assertSame([], $this->directoryRequests);
        $this->assertFalse(Settings::directoryEnabled());
    }

    public function test_the_partner_form_finds_details_in_another_app_and_keeps_a_link_to_them(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);

        $this->signedIn($editor)->get(route('partners.create'))->assertOk()
            ->assertSee('data-directory-lookup', false)->assertSee(__('partners.lookup.title'))->assertDontSee('data-directory-entry', false);
        $this->assertSame([], $this->directoryRequests, 'Nothing is asked before a search.');

        $page = $this->get(route('partners.create', ['lookup' => '  north  ']))->assertOk();
        $page->assertSee('Northwind Facilities Oy')->assertSee('1234567-8 · Aino Example · aino@example.com · +358 40 765 4321')
            ->assertSee('2 found in Quotation Calculator')
            ->assertSee('/partners/create?lookup=north&amp;from=quotation-calculator&amp;pick=customer%3A7"', false)
            ->assertSee('aria-label="Use these details: Northwind Facilities Oy"', false);
        $this->assertSame(2, substr_count($page->getContent(), 'data-directory-entry'));

        $request = $this->directoryRequests[0];
        $this->assertSame(self::QUOTES.'/api/suite/directory?q=north&limit=20', $request->url());
        $this->assertSame(['Bearer access-1'], $request->header('Authorization'));
        $this->assertSame(['en'], $request->header('Accept-Language'));

        // Taking an entry searches again and fills in the form with the entry of that id.
        $filled = $this->get(route('partners.create', ['lookup' => 'north', 'pick' => 'customer:7']))->assertOk()
            ->assertSee('Details filled in from Quotation Calculator. Check them and save.')
            ->assertSee('value="Northwind Facilities Oy"', false)->assertSee('value="aino@example.com"', false)
            ->assertSee('name="source_app" value="quotation-calculator"', false)
            ->assertSee('name="source_url" value="'.e(self::QUOTES.'/customers?edit=7').'"', false)
            ->assertSee('data-partner-source', false);
        $this->assertStringContainsString("Example Street 1\n00100 Helsinki</textarea>", $filled->getContent(), 'Empty address lines are dropped.');

        $this->post(route('partners.store'), [
            'name' => 'Northwind Facilities Oy', 'business_id' => '1234567-8', 'email' => 'aino@example.com',
            'source_app' => 'quotation-calculator', 'source_title' => 'Northwind Facilities Oy', 'source_url' => self::QUOTES.'/customers?edit=7',
        ])->assertRedirect();
        $partner = Partner::query()->where('name', 'Northwind Facilities Oy')->sole();
        $this->assertSame(['quotation-calculator', 'Northwind Facilities Oy', self::QUOTES.'/customers?edit=7'], [$partner->source_app, $partner->source_title, $partner->source_url]);

        $this->get(route('partners.show', $partner))->assertOk()->assertSee('In another app')
            ->assertSee('href="'.e(self::QUOTES.'/customers?edit=7').'"', false)->assertSee('Quotation Calculator: Northwind Facilities Oy');
        // Editing does not change the link.
        $this->put(route('partners.update', $partner), ['name' => 'Northwind Oy', 'source_app' => 'other', 'source_url' => 'https://evil.example'])->assertRedirect();
        $this->assertSame(['quotation-calculator', self::QUOTES.'/customers?edit=7'], [$partner->refresh()->source_app, $partner->source_url]);
    }

    public function test_details_the_form_would_refuse_are_left_out_and_a_missing_entry_is_told(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);

        $this->signedIn($editor)->get(route('partners.create', ['lookup' => 'pine', 'pick' => 'customer:9']))->assertOk()
            ->assertSee('value="Pine Valley Cleaning"', false)->assertDontSee('not an address')->assertDontSee('call reception');

        $this->get(route('partners.create', ['lookup' => 'pine', 'pick' => 'customer:404']))->assertOk()
            ->assertSee(__('partners.lookup.gone'))->assertSee('Pine Valley Cleaning')->assertDontSee('name="source_app"', false);

        $this->answer = ['contract' => 1, 'app' => 'quotation-calculator', 'name' => 'Quotation Calculator', 'items' => []];
        $this->get(route('partners.create', ['lookup' => 'nobody']))->assertOk()->assertSee('Nothing in Quotation Calculator matches your search.');
    }

    public function test_a_partner_source_must_be_whole_and_valid(): void
    {
        $this->install();
        $editor = $this->editor();

        $this->actingAs($editor)->post(route('partners.store'), ['name' => 'X', 'source_app' => 'Quotation Calculator', 'source_title' => 'X', 'source_url' => 'https://x.example'])
            ->assertSessionHasErrors('source_app');
        $this->post(route('partners.store'), ['name' => 'X', 'source_app' => 'quotation-calculator', 'source_title' => 'X', 'source_url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('source_url');
        $this->post(route('partners.store'), ['name' => 'X', 'source_url' => 'https://x.example'])->assertSessionHasErrors('source_app');
        $this->post(route('partners.store'), ['name' => 'X', 'source_app' => 'quotation-calculator'])->assertSessionHasErrors(['source_title', 'source_url']);
        $this->assertSame(0, Partner::query()->count());

        $this->post(route('partners.store'), ['name' => 'Plain Oy'])->assertRedirect();
        $this->assertNull(Partner::query()->sole()->source_app);
    }

    public function test_failures_of_the_other_app_are_told_and_nothing_is_lost(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);
        $search = fn () => $this->signedIn($editor)->get(route('partners.create', ['lookup' => 'north']))->assertOk()
            ->assertSee('name="name"', false)->assertDontSee('data-directory-entry', false);

        $this->status = 401;
        $search()->assertSee(__('partners.lookup.errors.sign_in'))->assertSee('/auth/oidc/login?next=%2Fpartners%2Fcreate%3Flookup%3Dnorth"', false);
        $this->status = 403;
        $search()->assertSee(__('partners.lookup.errors.forbidden'));
        foreach ([404, 405] as $status) {
            $this->status = $status;
            $search()->assertSee(__('partners.lookup.errors.unsupported'));
        }
        foreach ([500, 503, 302] as $status) {
            $this->status = $status;
            $search()->assertSee(__('partners.lookup.errors.unreachable'))->assertSee(__('partners.lookup.retry'));
        }
        $this->status = 200;
        $this->answer = ['contract' => 2, 'app' => 'quotation-calculator', 'items' => []];
        $search()->assertSee(__('partners.lookup.errors.unreachable'));
        $this->answer = null;
        $search()->assertSee(__('partners.lookup.errors.unreachable'));

        // A password sign-in has no tokens for the other app.
        $this->actingAs($editor)->withSession([SessionTokens::SESSION_KEY => null])->get(route('partners.create', ['lookup' => 'north']))->assertOk()
            ->assertSee(__('partners.lookup.errors.sign_in'));
        $this->assertCount(9, $this->directoryRequests);
    }

    public function test_an_expiring_access_token_is_refreshed_once_and_a_refused_refresh_asks_to_sign_in_again(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);

        $this->signedIn($editor, expiresIn: 10)->get(route('partners.create', ['lookup' => 'north']))->assertOk()->assertSee('Northwind Facilities Oy');
        $this->assertSame(1, $this->provider->refreshes);
        $this->assertSame(['Bearer access-2'], $this->directoryRequests[0]->header('Authorization'));
        $this->assertSame('access-2', session(SessionTokens::SESSION_KEY)['access']);
        $this->assertSame('refresh-2', session(SessionTokens::SESSION_KEY)['refresh']);

        // The next search uses the new token without refreshing again.
        $this->get(route('partners.create', ['lookup' => 'north']))->assertOk();
        $this->assertSame(1, $this->provider->refreshes);
        $this->assertSame(['Bearer access-2'], $this->directoryRequests[1]->header('Authorization'));

        // Another person's tokens are not used.
        $other = $this->editor();
        $this->actingAs($other)->withSession([SessionTokens::SESSION_KEY => ['user' => $editor->id, 'access' => 'access-1', 'refresh' => null, 'expires' => now()->getTimestamp() + 300]])
            ->get(route('partners.create', ['lookup' => 'north']))->assertOk()->assertSee(__('partners.lookup.errors.sign_in'));

        $this->provider->refuseRefresh = true;
        $this->signedIn($editor, expiresIn: 10, refresh: 'refresh-old')->get(route('partners.create', ['lookup' => 'north']))->assertOk()
            ->assertSee(__('partners.lookup.errors.sign_in'));
        $this->signedIn($editor, expiresIn: 10, refresh: null)->get(route('partners.create', ['lookup' => 'north']))->assertOk()
            ->assertSee(__('partners.lookup.errors.sign_in'));
        $this->assertCount(2, $this->directoryRequests);
    }

    public function test_answers_of_the_other_app_are_checked(): void
    {
        app()->setLocale('en');
        $this->assertNull(Directory::parse('not json'));
        $this->assertNull(Directory::parse(['contract' => 1, 'app' => 'Quotation Calculator', 'items' => []]));
        $this->assertNull(Directory::parse(['contract' => '1', 'app' => 'quotation-calculator', 'items' => []]));
        $this->assertNull(Directory::parse(['contract' => 1, 'app' => 'quotation-calculator', 'items' => ['a' => []]]));

        $valid = ['id' => 'customer:1', 'name' => 'Valid Oy', 'url' => 'https://quotes.example.test/customers?edit=1'];
        $result = Directory::parse(['contract' => 1, 'app' => 'quotation-calculator', 'items' => [
            $valid,
            ['id' => 'two words'] + $valid,
            ['name' => ''] + $valid,
            ['name' => str_repeat('n', 201)] + $valid,
            ['url' => 'javascript:alert(1)'] + $valid,
            ['url' => '/customers?edit=1'] + $valid,
            ['url' => 'https://quotes.example.test/'.str_repeat('a', 500)] + $valid,
            'not an object',
            ['id' => 'customer:2', 'name' => "Line\nbreak\u{0007} Oy", 'businessId' => str_repeat('b', 51), 'contactPerson' => ['x'], 'email' => 12] + $valid,
        ]]);
        $this->assertInstanceOf(DirectoryResult::class, $result);
        $this->assertSame('Quotation Calculator', $result->appName, 'Without a name the app id names the app.');
        $this->assertSame(['customer:1', 'customer:2'], array_map(fn ($e) => $e->id, $result->entries));
        $second = $result->entries[1];
        $this->assertSame(['Line break Oy', '', '', ''], [$second->name, $second->businessId, $second->contactPerson, $second->email]);

        $many = Directory::parse(['contract' => 1, 'app' => 'quotation-calculator', 'name' => 'Tarjouslaskuri', 'items' => array_fill(0, 60, $valid)]);
        $this->assertCount(50, $many->entries);
        $this->assertSame('Quotation Calculator', $many->appName, 'A known app is called by its name in the language of the page.');
        $this->assertSame('Our register', Directory::parse(['contract' => 1, 'app' => 'our-register', 'name' => 'Our register', 'items' => []])->appName);
    }

    public function test_settings_that_cannot_work_are_reported(): void
    {
        $problem = 'SUITE_DIRECTORY_URL must be addresses that start with https:// or http://, separated by commas.';
        foreach (['quotes.example.test', 'https://quotes.example.test,other.example.test'] as $invalid) {
            config(['oidc.directory_url' => $invalid]);
            $this->assertContains($problem, Settings::problems(), $invalid);
        }
        config(['oidc.directory_url' => ' http://customers:8080/ ,http://quotation-calculator:8080,, http://customers:8080']);
        $this->assertNotContains($problem, Settings::problems());
        $this->assertSame(['http://customers:8080', 'http://quotation-calculator:8080'], Settings::directoryUrls());
        // Without single sign-on there is no person's token to send, so the search is off.
        config(['oidc.issuer' => '']);
        $this->assertFalse(Directory::enabled());
    }

    /** Customer Management before Quotation Calculator, with what Customer Management answers and its status. */
    private function installBoth(mixed $customers, int $status = 200): void
    {
        [$this->managed, $this->managedStatus, $this->answer] = [$customers, $status, self::customers()];
        if (isset($this->provider)) {
            // The first fake answers all the requests of a test.
            return;
        }
        $this->install();
        config(['oidc.directory_url' => self::CUSTOMERS.', '.self::QUOTES.'/']);
        $quotes = $this->provider->others;
        $this->provider->others = function (Request $request) use ($quotes) {
            if (! str_starts_with($request->url(), self::CUSTOMERS.Directory::PATH)) {
                return $quotes($request);
            }
            $this->directoryRequests[] = $request;

            return $this->managed === null ? Http::failedConnection() : Http::response($this->managed, $this->managedStatus);
        };
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed> An answer of Customer Management with one customer.
     */
    private static function managed(array $more = []): array
    {
        return ['contract' => 1, 'app' => 'customer-management', 'name' => 'Customer Management', 'items' => [$more + [
            'id' => 'customer:7', 'kind' => 'organization', 'customerNumber' => 'A-7', 'name' => 'Northwind Group Oy', 'businessId' => '1234567-8',
            'contactPerson' => 'Aino Example', 'email' => 'aino@example.com', 'phone' => '', 'address' => "Example Street 1\n00100 Helsinki",
            'billingAddress' => '', 'billingEmail' => '', 'paymentTermDays' => 14, 'url' => self::CUSTOMERS.'/customers/7',
        ]]];
    }

    private function copied(): Partner
    {
        $partner = Partner::factory()->create([
            'name' => 'Northwind Group Oy', 'business_id' => '1234567-8', 'contact_person' => 'Aino Example', 'email' => 'aino@example.com',
            'phone' => '040 123', 'address' => "Example Street 1\r\n00100 Helsinki", 'notes' => 'Our own note',
        ]);
        $partner->forceFill(['source_app' => 'customer-management', 'source_id' => 'customer:7', 'source_title' => 'Northwind Group Oy', 'source_url' => self::CUSTOMERS.'/customers/7'])->save();

        return $partner;
    }

    public function test_several_apps_are_searched_and_the_results_are_shown_by_app_in_the_order_of_the_setting(): void
    {
        $this->installBoth(self::managed());
        $editor = $this->editor(['locale' => 'en']);

        $page = $this->signedIn($editor)->get(route('partners.create', ['lookup' => 'north']))->assertOk()
            ->assertSeeInOrder(['1 found in Customer Management', 'Northwind Group Oy', '2 found in Quotation Calculator', 'Northwind Facilities Oy']);
        $this->assertSame(3, substr_count($page->getContent(), 'data-directory-entry'));
        $this->assertCount(2, $this->directoryRequests);
        foreach ($this->directoryRequests as $request) {
            $this->assertSame(['Bearer access-1'], $request->header('Authorization'));
        }

        // Both apps have a customer:7. The chosen app's is taken, and its id is kept.
        $this->get(route('partners.create', ['lookup' => 'north', 'from' => 'customer-management', 'pick' => 'customer:7']))->assertOk()
            ->assertSee('Details filled in from Customer Management.')->assertSee('value="Northwind Group Oy"', false)
            ->assertSee('name="source_id" value="customer:7"', false)->assertSee('name="source_app" value="customer-management"', false);
        $this->get(route('partners.create', ['lookup' => 'north', 'from' => 'quotation-calculator', 'pick' => 'customer:7']))->assertOk()
            ->assertSee('value="Northwind Facilities Oy"', false);
        $this->get(route('partners.create', ['lookup' => 'north', 'from' => 'another-app', 'pick' => 'customer:7']))->assertOk()
            ->assertSee(__('partners.lookup.gone'))->assertDontSee('name="source_app"', false);

        $form = ['name' => 'Northwind Group Oy', 'source_app' => 'customer-management', 'source_title' => 'Northwind Group Oy', 'source_url' => self::CUSTOMERS.'/customers/7'];
        $this->post(route('partners.store'), $form + ['source_id' => 'customer 7'])->assertSessionHasErrors('source_id');
        $this->post(route('partners.store'), ['name' => 'X', 'source_id' => 'customer:7'])->assertSessionHasErrors('source_app');
        $this->post(route('partners.store'), $form + ['source_id' => 'customer:7'])->assertRedirect();
        $partner = Partner::query()->sole();
        $this->assertSame(['customer-management', 'customer:7', self::CUSTOMERS.'/customers/7'], [$partner->source_app, $partner->source_id, $partner->source_url]);
    }

    public function test_an_app_that_fails_does_not_hide_the_other(): void
    {
        $editor = $this->editor(['locale' => 'en']);
        $cases = [
            'no connection' => [null, 200, 'partners.lookup.partial.unreachable'],
            'an error' => [['error' => 'unavailable'], 503, 'partners.lookup.partial.unreachable'],
            'not the contract' => [['hello' => 'world'], 200, 'partners.lookup.partial.unreachable'],
            'too large' => [self::managed(['notes' => str_repeat('x', Directory::MAX_BYTES)]), 200, 'partners.lookup.partial.unreachable'],
            'not signed in' => [['error' => 'invalid_token'], 401, 'partners.lookup.partial.sign_in'],
            // Not having a role in every app, and an app without a directory, are normal.
            'no role' => [['error' => 'forbidden'], 403, null],
            'no directory' => [['error' => 'not_found'], 404, null],
            'an address that is not a web address' => [self::managed(['url' => 'javascript:alert(1)']), 200, null],
        ];
        foreach ($cases as $case => [$answer, $status, $message]) {
            $this->installBoth($answer, $status);
            $page = $this->signedIn($editor)->get(route('partners.create', ['lookup' => 'north']))->assertOk()
                ->assertSee('Northwind Facilities Oy')->assertDontSee('Northwind Group Oy')->assertDontSee('javascript:');
            if ($message === null) {
                $page->assertDontSee('alert-warning', false);
            } else {
                $page->assertSee(__($message));
            }
            $this->assertSame(2, substr_count($page->getContent(), 'data-directory-entry'), $case);
        }

        // Without any answer the reason that the person can do something about is told.
        $this->installBoth(['error' => 'forbidden'], 403);
        $this->answer = null;
        $this->signedIn($editor)->get(route('partners.create', ['lookup' => 'north']))->assertOk()
            ->assertSee(__('partners.lookup.errors.unreachable'))->assertSee('name="name"', false);
    }

    public function test_the_current_details_are_filled_in_for_checking_and_change_nothing_before_saving(): void
    {
        $this->installBoth(self::managed(['email' => 'new@example.com', 'contactPerson' => '']));
        $editor = $this->editor(['locale' => 'en']);
        $partner = $this->copied();

        $this->signedIn($editor)->get(route('partners.show', $partner))->assertOk()->assertSee('Get the current details');
        $this->get(route('partners.edit', $partner))->assertOk()->assertDontSee('data-partner-current', false)->assertDontSee('name="source_app"', false);
        $this->assertSame([], $this->directoryRequests, 'Nothing is asked before the person asks.');

        $this->get(route('partners.edit', ['partner' => $partner, 'current' => 1]))->assertOk()
            ->assertSee('These details are different in Customer Management now and are filled in below: Email.')
            ->assertSee('value="new@example.com"', false)->assertSee('value="Aino Example"', false)->assertSee('value="040 123"', false)->assertSee('Our own note');
        $this->assertSame(self::CUSTOMERS.'/api/suite/directory?ids=customer%3A7', $this->directoryRequests[0]->url());
        $this->assertSame('aino@example.com', $partner->refresh()->email);

        // Not for a person who may not change partners.
        $this->signedIn($this->viewer())->get(route('partners.show', $partner))->assertOk()->assertDontSee('data-partner-current', false);
        $this->get(route('partners.edit', ['partner' => $partner, 'current' => 1]))->assertForbidden();
        $this->assertCount(2, $this->directoryRequests);
    }

    public function test_an_archived_and_a_merged_customer_are_told_and_the_link_moves_only_when_saved(): void
    {
        $this->installBoth(self::managed(['archived' => true]));
        $editor = $this->editor(['locale' => 'en']);
        $partner = $this->copied();
        $page = fn () => $this->signedIn($editor)->get(route('partners.edit', ['partner' => $partner, 'current' => 1]))->assertOk();

        $page()->assertSee('This customer has been archived in Customer Management.')->assertSee('The details are the same in Customer Management.');

        $remaining = ['id' => 'customer:3', 'name' => 'Northwind Oy', 'url' => self::CUSTOMERS.'/customers/3', 'mergedFrom' => ['customer:7']];
        $this->installBoth(self::managed($remaining));
        $page()->assertSee('This customer has been combined with another in Customer Management: Northwind Oy.')->assertDontSee('archived in')
            ->assertSee('name="source_id" value="customer:3"', false);
        $this->assertSame('customer:7', $partner->refresh()->source_id);

        $form = ['name' => 'Northwind Oy', 'source_id' => 'customer:3', 'source_title' => 'Northwind Oy', 'source_url' => self::CUSTOMERS.'/customers/3'];
        $this->put(route('partners.update', $partner), $form + ['source_app' => 'quotation-calculator'])->assertRedirect();
        $this->assertSame('customer:7', $partner->refresh()->source_id, 'The form does not move the partner to another app.');
        $this->put(route('partners.update', $partner), ['source_url' => 'javascript:alert(1)', 'source_app' => 'customer-management'] + $form)->assertSessionHasErrors('source_url');
        $this->put(route('partners.update', $partner), $form + ['source_app' => 'customer-management'])->assertRedirect();
        $this->assertSame(['customer:3', 'Northwind Oy', self::CUSTOMERS.'/customers/3'], [$partner->refresh()->source_id, $partner->source_title, $partner->source_url]);
    }

    public function test_the_current_details_that_are_not_available_are_told_and_the_form_works(): void
    {
        $editor = $this->editor(['locale' => 'en']);
        $partner = $this->copied();
        $other = self::managed();
        $other['items'][] = ['id' => 'customer:8'] + $other['items'][0];
        $cases = [
            'gone' => [['items' => []] + self::managed(), 200],
            // An older app does not know `ids` and gives what a search without a word gives.
            'unsupported' => [$other, 200],
            'unreachable' => [null, 200],
            'forbidden' => [['error' => 'forbidden'], 403],
            'sign_in' => [['error' => 'invalid_token'], 401],
        ];
        foreach ($cases as $state => [$answer, $status]) {
            $this->installBoth($answer, $status);
            $this->signedIn($editor)->get(route('partners.edit', ['partner' => $partner, 'current' => 1]))->assertOk()
                ->assertSee(__('partners.current.errors.'.$state, ['app' => 'Customer Management']))
                ->assertSee('value="aino@example.com"', false)->assertDontSee('name="source_app"', false);
        }

        // A partner copied before the id was kept has nothing to ask with.
        $partner->forceFill(['source_id' => null])->save();
        $this->directoryRequests = [];
        $this->get(route('partners.show', $partner))->assertOk()->assertSee('In another app')->assertDontSee('data-partner-current', false);
        $this->get(route('partners.edit', ['partner' => $partner, 'current' => 1]))->assertOk()->assertDontSee('data-partner-current', false);
        $this->assertSame([], $this->directoryRequests);
    }

    public function test_a_partner_is_linked_to_a_customer_of_another_app_without_changing_its_details(): void
    {
        $this->installBoth(self::managed());
        $partner = Partner::factory()->create(['name' => 'Northwind Old Name', 'business_id' => '1234567-8', 'email' => 'own@example.com', 'phone' => null, 'notes' => 'Our own note']);
        $details = $partner->fresh()?->only($partner->getFillable());

        $this->signedIn($this->editor(['locale' => 'en']))->get(route('partners.show', $partner))->assertOk()
            ->assertSee('href="'.route('partners.link', $partner).'"', false)->assertDontSee('data-partner-unlink', false);
        $this->get(route('partners.link', $partner))->assertOk()->assertSee('value="1234567-8"', false)->assertDontSee('data-directory-entry', false);
        $this->assertSame([], $this->directoryRequests, 'Nothing is asked before a search.');

        $page = $this->get(route('partners.link', ['partner' => $partner, 'lookup' => '1234567-8']))->assertOk()
            ->assertSee('Northwind Group Oy')->assertSee('Northwind Facilities Oy')
            ->assertSee('aria-label="Link to Northwind Group Oy in Customer Management"', false)->assertDontSee('Use these details');
        $this->assertSame(3, substr_count($page->getContent(), 'data-directory-entry'));

        // Both apps have a customer:7. The reference is that of the chosen app's answer, whatever the browser sends beside.
        $this->put(route('partners.link.store', $partner), ['lookup' => '1234567-8', 'from' => 'customer-management', 'pick' => 'customer:7',
            'name' => 'Hacked', 'source_url' => 'https://evil.example'])->assertRedirect(route('partners.show', $partner))
            ->assertSessionHas('status', 'Partner linked to Northwind Group Oy in Customer Management. Its details here did not change.');
        $partner->refresh();
        $this->assertSame($details, $partner->only($partner->getFillable()));
        $link = ['customer-management', 'customer:7', 'Northwind Group Oy', self::CUSTOMERS.'/customers/7'];
        $this->assertSame($link, [$partner->source_app, $partner->source_id, $partner->source_title, $partner->source_url]);
        $this->get(route('partners.show', $partner))->assertOk()->assertSee('Customer Management: Northwind Group Oy')->assertSee('Get the current details')
            ->assertSee('data-partner-unlink', false)->assertDontSee('data-partner-link', false);

        // A link is not replaced by accident.
        $this->get(route('partners.link', $partner))->assertRedirect(route('partners.show', $partner))->assertSessionHas('error', __('partners.link.already', [], 'en'));
        $this->put(route('partners.link.store', $partner), ['lookup' => 'north', 'from' => 'quotation-calculator', 'pick' => 'customer:7'])->assertSessionHas('error');
        $this->assertSame($link, [$partner->refresh()->source_app, $partner->source_id, $partner->source_title, $partner->source_url]);

        // Removing asks nothing from the other apps and keeps the details.
        $asked = count($this->directoryRequests);
        $this->delete(route('partners.link.destroy', $partner))->assertRedirect(route('partners.show', $partner))->assertSessionHas('status', __('partners.link.removed', [], 'en'));
        $partner->refresh();
        $this->assertSame([null, null, null, null], [$partner->source_app, $partner->source_id, $partner->source_title, $partner->source_url]);
        $this->assertSame($details, $partner->only($partner->getFillable()));
        $this->assertCount($asked, $this->directoryRequests);
        $this->get(route('partners.show', $partner))->assertOk()->assertSee('data-partner-link', false)->assertDontSee('data-partner-source', false);
    }

    public function test_linking_needs_the_permission_to_edit_partners_and_the_directory_setting(): void
    {
        $this->installBoth(self::managed());
        $partner = $this->copied();
        $plain = Partner::factory()->create();
        $choice = ['lookup' => 'north', 'from' => 'customer-management', 'pick' => 'customer:7'];

        $this->get(route('partners.link', $plain))->assertRedirect(route('login', ['next' => '/partners/'.$plain->id.'/link']));
        $this->signedIn($this->viewer());
        $this->get(route('partners.show', $partner))->assertOk()->assertDontSee('data-partner-unlink', false);
        $this->get(route('partners.show', $plain))->assertOk()->assertDontSee('data-partner-link', false);
        $this->get(route('partners.link', $plain))->assertForbidden();
        $this->put(route('partners.link.store', $plain), $choice)->assertForbidden();
        $this->delete(route('partners.link.destroy', $partner))->assertForbidden();

        // Without the setting nothing can be linked, but a link can be removed.
        config(['oidc.directory_url' => '']);
        $this->signedIn($this->editor());
        $this->get(route('partners.show', $plain))->assertOk()->assertDontSee('data-partner-link', false);
        $this->get(route('partners.link', $plain))->assertNotFound();
        $this->put(route('partners.link.store', $plain), $choice)->assertNotFound();
        $this->assertNull($plain->refresh()->source_app);
        $this->get(route('partners.show', $partner))->assertOk()->assertSee('data-partner-unlink', false);
        $this->delete(route('partners.link.destroy', $partner))->assertRedirect(route('partners.show', $partner));
        $this->assertNull($partner->refresh()->source_app);
        $this->assertSame([], $this->directoryRequests);
    }

    public function test_a_partner_stays_unlinked_when_the_customer_is_not_found_or_the_other_app_fails(): void
    {
        $this->installBoth(self::managed());
        $partner = Partner::factory()->create(['name' => 'Northwind']);
        $this->signedIn($this->editor(['locale' => 'fi']));
        $page = route('partners.link', ['partner' => $partner, 'lookup' => 'north']);
        $choice = ['lookup' => 'north', 'from' => 'customer-management', 'pick' => 'customer:7'];

        foreach ([['pick' => 'customer:404'], ['pick' => ['customer:7']], ['pick' => null], ['from' => 'another-app'], ['from' => null]] as $wrong) {
            $this->put(route('partners.link.store', $partner), $wrong + $choice)->assertRedirect($page)->assertSessionHas('error', __('partners.link.failed', [], 'fi'));
        }
        $this->installBoth(null);
        $this->put(route('partners.link.store', $partner), $choice)->assertRedirect($page)->assertSessionHas('error');
        $this->get($page)->assertOk()->assertSee('Kumppania ei linkitetty')->assertSee('Yhteen sovellukseen ei juuri nyt saada yhteyttä')->assertSee('Northwind Facilities Oy');
        $this->answer = null;
        $this->get($page)->assertOk()->assertSee('Kumppani ei muuttunut.')->assertSee('Yritä uudelleen')->assertDontSee('täytä tiedot itse');
        $this->installBoth(['error' => 'invalid_token'], 401);
        $this->status = 401;
        $this->get($page)->assertOk()->assertSee('next=%2Fpartners%2F'.$partner->id.'%2Flink%3Flookup%3Dnorth"', false);
        $this->assertNull($partner->refresh()->source_app);

        // A partner that was copied before the id was kept can be linked.
        [$this->status, $this->managed, $this->managedStatus] = [200, self::managed(), 200];
        $partner->forceFill(['source_app' => 'customer-management', 'source_title' => 'Northwind', 'source_url' => self::CUSTOMERS.'/customers/7'])->save();
        $this->get(route('partners.show', $partner))->assertOk()->assertSee('data-partner-link', false)->assertSee('data-partner-unlink', false);
        $this->put(route('partners.link.store', $partner), $choice)->assertSessionHas('status');
        $this->assertSame('customer:7', $partner->refresh()->source_id);
    }
}
