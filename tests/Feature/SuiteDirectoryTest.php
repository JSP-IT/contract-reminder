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
 * directory (SUITE_DIRECTORY_URL, normally Quotation Calculator's customers).
 */
class SuiteDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private const QUOTES = 'https://quotes.example.test';

    private FakeOidcProvider $provider;

    /** @var list<Request> */
    private array $directoryRequests = [];

    /** @var array<string, mixed>|null What the other app's directory answers; null for a connection failure. */
    private ?array $answer = null;

    private int $status = 200;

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
            ->assertSee('/partners/create?lookup=north&amp;pick=customer%3A7"', false)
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

        $this->get(route('partners.show', $partner))->assertOk()->assertSee('Copied from')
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
        $search()->assertSee(__('partners.lookup.sign_in'))->assertSee('/auth/oidc/login?next=%2Fpartners%2Fcreate%3Flookup%3Dnorth"', false);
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
            ->assertSee(__('partners.lookup.sign_in'));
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
            ->get(route('partners.create', ['lookup' => 'north']))->assertOk()->assertSee(__('partners.lookup.sign_in'));

        $this->provider->refuseRefresh = true;
        $this->signedIn($editor, expiresIn: 10, refresh: 'refresh-old')->get(route('partners.create', ['lookup' => 'north']))->assertOk()
            ->assertSee(__('partners.lookup.sign_in'));
        $this->signedIn($editor, expiresIn: 10, refresh: null)->get(route('partners.create', ['lookup' => 'north']))->assertOk()
            ->assertSee(__('partners.lookup.sign_in'));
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
        config(['oidc.directory_url' => 'https://quotes.example.test,https://other.example.test']);
        $this->assertContains('SUITE_DIRECTORY_URL takes the address of one app.', Settings::problems());
        config(['oidc.directory_url' => 'quotes.example.test']);
        $this->assertContains('SUITE_DIRECTORY_URL must start with https:// or http://.', Settings::problems());
        config(['oidc.directory_url' => 'http://quotation-calculator:8080']);
        $this->assertNotContains('SUITE_DIRECTORY_URL must start with https:// or http://.', Settings::problems());
        // Without single sign-on there is no person's token to send, so the search is off.
        config(['oidc.issuer' => '']);
        $this->assertFalse(Directory::enabled());
    }
}
