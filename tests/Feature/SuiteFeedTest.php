<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\User;
use Database\Factories\ContractFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/feed for the "Today" feed of the JSP-IT Business Suite dashboard (integration contract 1). */
class SuiteFeedTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        // 9.00 in the application's time zone, Europe/Helsinki.
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    /** @param array<string, mixed> $query */
    private function feed(?string $token, array $query = [], ?string $language = null): TestResponse
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        if ($language !== null) {
            $headers['Accept-Language'] = $language;
        }

        return $this->get('/api/suite/feed'.($query === [] ? '' : '?'.http_build_query($query)), $headers);
    }

    private function token(string $subject, string $email, string $role): string
    {
        return $this->provider->sign($this->provider->person($subject, $email, $role));
    }

    /** @return array<string, array<string, mixed>> */
    private function items(TestResponse $response): array
    {
        return collect($response->assertOk()->json('items'))->keyBy('id')->all();
    }

    /** Contracts added before the day of the tests, so that they are not today's activity. */
    private function contracts(): ContractFactory
    {
        return Contract::factory()->state(['created_at' => '2026-03-02 12:00:00']);
    }

    /** A contract added at the given time in the application's time zone. */
    private function contract(string $createdAt, array $attributes = []): Contract
    {
        return Contract::factory()->create(['created_at' => $createdAt] + $attributes);
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->feed('anything')->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $admin = $this->provider->person('sub-admin', 'admin@example.com', 'admin');

        $this->feed(null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')->assertHeader('Cache-Control', 'no-store, private');
        $this->feed('not.a.token')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
        $this->feed($this->provider->signWithWrongKey($admin))->assertUnauthorized();
        $this->feed($this->provider->sign(['aud' => ['suite-portal']] + $admin))->assertUnauthorized();
        $this->feed($this->provider->sign(['exp' => now()->getTimestamp() - 120] + $admin))->assertUnauthorized();
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_person_without_a_role_or_a_deactivated_user_gets_403(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $this->feed($this->token('sub-x', 'x@example.com', 'supervisor'))->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');

        $this->viewer(['email' => 'gone@example.com', 'is_active' => false]);
        $this->feed($this->token('sub-gone', 'gone@example.com', 'viewer'))->assertForbidden();
    }

    public function test_an_invalid_date_or_time_zone_gets_400(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->token('sub-v', 'v@example.com', 'viewer');

        foreach (['2026-02-30', '2026-3-10', 'today', '10.03.2026', '2026-03-10T00:00:00'] as $date) {
            $this->feed($token, ['date' => $date])->assertStatus(400)->assertJsonPath('message', 'invalid date')->assertHeader('Cache-Control', 'no-store, private');
        }
        foreach (['Mars/Olympus', '+02:00', 'EET2', 'europe/helsinki'] as $zone) {
            $this->feed($token, ['date' => '2026-03-10', 'tz' => $zone])->assertStatus(400)->assertJsonPath('message', 'invalid tz');
        }
        $this->feed($token, ['date' => ['2026-03-10']])->assertStatus(400);
        $this->feed($token, ['date' => '2026-03-10', 'tz' => 'Europe/Helsinki'])->assertOk();
    }

    public function test_the_deadlines_of_the_day_are_all_day_agenda_items(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->editor(['email' => 'owner@example.com', 'oidc_subject' => 'sub-o']);
        $expiry = $this->contracts()->fixedUntil('2026-03-20')->create(['title' => 'Cleaning']);
        $notice = $this->contracts()->automatic('2026-06-20', 12, 3)->create(['title' => 'Alarm service']); // Notice deadline 2026-03-20.
        $mine = $this->contracts()->fixedUntil('2026-03-20')->create(['title' => 'Window washing', 'owner_id' => $owner->id]);
        $this->contracts()->fixedUntil('2026-03-21')->create(['title' => 'Next day']);
        $this->contracts()->automatic('2026-03-19', 12, 3)->create(['title' => 'Renews on the day']); // Renewal 2026-03-20.
        $this->contracts()->fixedUntil('2026-03-20')->create(['title' => 'Ended', 'status' => 'ended']);

        $response = $this->feed($this->token('sub-o', 'owner@example.com', 'editor'), ['date' => '2026-03-20', 'tz' => 'Europe/Helsinki'], 'en')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('contract', 1)->assertJsonPath('app', self::CLIENT_ID)->assertJsonPath('date', '2026-03-20');
        $this->assertSame([], $response->headers->getCookies(), 'The endpoint is stateless.');

        // The person's own contract first, then the notice deadline before the end of a contract.
        $this->assertSame([
            [
                'id' => 'deadline:'.$mine->id.':expiry:2026-03-20',
                'kind' => 'agenda',
                'time' => '2026-03-20T00:00:00+02:00',
                'allDay' => true,
                'title' => 'Contract ends: Window washing',
                'detail' => 'Owner: Test sub-o',
                'tone' => 'warning',
                'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$mine->id,
                'mine' => true,
            ],
            [
                'id' => 'deadline:'.$notice->id.':notice:2026-03-20',
                'kind' => 'agenda',
                'time' => '2026-03-20T00:00:00+02:00',
                'allDay' => true,
                'title' => 'Notice deadline: Alarm service',
                'tone' => 'danger',
                'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$notice->id,
                'mine' => false,
            ],
            [
                'id' => 'deadline:'.$expiry->id.':expiry:2026-03-20',
                'kind' => 'agenda',
                'time' => '2026-03-20T00:00:00+02:00',
                'allDay' => true,
                'title' => 'Contract ends: Cleaning',
                'tone' => 'warning',
                'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$expiry->id,
                'mine' => false,
            ],
        ], $response->json('items'));

        // The day starts at midnight in the requested time zone.
        $times = collect($this->feed($this->token('sub-o', 'owner@example.com', 'editor'), ['date' => '2026-03-20', 'tz' => 'America/New_York'])->json('items'))->pluck('time')->unique()->all();
        $this->assertSame(['2026-03-20T00:00:00-04:00'], $times);

        // Nothing on another day.
        $this->assertSame([], $this->feed($this->token('sub-o', 'owner@example.com', 'editor'), ['date' => '2026-03-19'])->json('items'));
    }

    public function test_without_a_date_the_feed_is_for_today_in_the_applications_time_zone(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $today = $this->contracts()->fixedUntil('2026-03-10')->create(['title' => 'Ends today']);

        $response = $this->feed($this->token('sub-v', 'v@example.com', 'viewer'))->assertOk()->assertJsonPath('date', '2026-03-10');

        $this->assertSame(['deadline:'.$today->id.':expiry:2026-03-10'], array_keys($this->items($response)));
        $this->assertSame('2026-03-10T00:00:00+02:00', $response->json('items.0.time'));
    }

    public function test_the_feed_respects_the_persons_permissions(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->editor(['email' => 'owner@example.com', 'oidc_subject' => 'sub-o']);
        $public = $this->contracts()->fixedUntil('2026-03-10')->create(['title' => 'Public']);
        $secret = $this->contract('2026-03-10 08:00:00', ['title' => 'Secret', 'end_date' => '2026-03-10', 'is_confidential' => true, 'owner_id' => $owner->id, 'created_by' => $owner->id]);
        $ids = fn (string $sub, string $email, string $role) => array_keys($this->items($this->feed($this->token($sub, $email, $role))));

        $this->assertSame(['deadline:'.$public->id.':expiry:2026-03-10'], $ids('sub-v', 'viewer@example.com', 'viewer'));
        $this->assertSame(['deadline:'.$secret->id.':expiry:2026-03-10', 'deadline:'.$public->id.':expiry:2026-03-10', 'contract:'.$secret->id.':added'], $ids('sub-o', 'owner@example.com', 'editor'));
        $this->assertEqualsCanonicalizing(['deadline:'.$public->id.':expiry:2026-03-10', 'deadline:'.$secret->id.':expiry:2026-03-10', 'contract:'.$secret->id.':added'], $ids('sub-a', 'admin@example.com', 'admin'));

        // The viewer cannot open the confidential contract in the application either.
        $viewer = User::query()->where('oidc_subject', 'sub-v')->sole();
        $this->actingAs($viewer)->get(route('contracts.show', $secret))->assertForbidden();
    }

    public function test_contracts_added_during_the_day_up_to_now_are_activity(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $creator = $this->editor(['name' => 'Carl Creator']);
        $early = $this->contract('2026-03-10 01:30:00', ['title' => 'Early', 'created_by' => $creator->id]); // 2026-03-09 23:30 UTC.
        $morning = $this->contract('2026-03-10 08:15:00', ['title' => 'Morning']);
        $yesterday = $this->contract('2026-03-09 23:59:59', ['title' => 'Yesterday']);
        $this->contract('2026-03-10 10:00:00', ['title' => 'Later today']); // After now.
        $token = $this->token('sub-v', 'v@example.com', 'viewer');

        $items = $this->items($this->feed($token, ['date' => '2026-03-10', 'tz' => 'Europe/Helsinki'], 'fi'));
        $this->assertSame(['contract:'.$early->id.':added', 'contract:'.$morning->id.':added'], array_keys($items));
        $this->assertSame([
            'id' => 'contract:'.$early->id.':added',
            'kind' => 'activity',
            'time' => '2026-03-10T01:30:00+02:00',
            'allDay' => false,
            'title' => 'Sopimus lisätty: Early',
            'detail' => 'Lisäsi Carl Creator',
            'tone' => 'neutral',
            'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$early->id,
            'mine' => false,
        ], $items['contract:'.$early->id.':added']);
        $this->assertArrayNotHasKey('detail', $items['contract:'.$morning->id.':added']);

        // In UTC the early contract was added the day before.
        $utc = $this->items($this->feed($token, ['date' => '2026-03-10', 'tz' => 'UTC']));
        $this->assertSame(['contract:'.$morning->id.':added'], array_keys($utc));
        $this->assertSame('2026-03-10T06:15:00+00:00', $utc['contract:'.$morning->id.':added']['time']);
        $this->assertSame(['contract:'.$yesterday->id.':added', 'contract:'.$early->id.':added'], array_keys($this->items($this->feed($token, ['date' => '2026-03-09', 'tz' => 'UTC']))));

        // A day in the future has no activity yet.
        $this->assertSame([], $this->feed($token, ['date' => '2026-03-11'])->json('items'));
    }

    public function test_the_titles_are_translated(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->contracts()->automatic('2026-06-10', 12, 3)->create(['title' => 'Alarm service']); // Notice deadline 2026-03-10.
        $token = $this->token('sub-v', 'v@example.com', 'viewer');

        $this->assertSame('Irtisanomisen määräaika: Alarm service', $this->feed($token, [], 'fi')->json('items.0.title'));
        $this->assertSame('Notice deadline: Alarm service', $this->feed($token, [], 'en-GB,en;q=0.8')->json('items.0.title'));
        // Other languages get the application's default language.
        $this->assertSame('Irtisanomisen määräaika: Alarm service', $this->feed($token, [], 'de-DE')->json('items.0.title'));
    }

    public function test_the_feed_has_at_most_50_items_sorted_by_time_with_absolute_urls(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->contracts()->count(30)->fixedUntil('2026-03-10')->create();
        foreach (range(1, 30) as $minute) {
            $this->contract(sprintf('2026-03-10 08:%02d:00', 59 - $minute), ['title' => str_repeat('Long title ', 18)]);
        }

        $items = $this->feed($this->token('sub-a', 'admin@example.com', 'admin'))->assertOk()->json('items');

        $this->assertCount(50, $items);
        $times = array_map(fn (array $i) => strtotime($i['time']), $items);
        $sorted = $times;
        sort($sorted);
        $this->assertSame($sorted, $times);
        $this->assertSame(50, count(array_unique(array_column($items, 'id'))));
        foreach ($items as $item) {
            $this->assertMatchesRegularExpression('/^[a-z0-9_.:-]{1,80}$/', $item['id']);
            $this->assertLessThanOrEqual(160, mb_strlen($item['title']));
            $this->assertStringStartsWith(FakeOidcProvider::BASE_URL.'/contracts/', $item['url']);
            $path = (string) parse_url($item['url'], PHP_URL_PATH);
            $this->assertTrue(Route::getRoutes()->match(request()->create($path))->named('contracts.show'), $item['url']);
        }
        // 30 deadlines (the 30 added contracts end in six months) and the 20 earliest of the contracts added today.
        $this->assertSame(30, count(array_filter($items, fn (array $i) => $i['kind'] === 'agenda')));
        $this->assertSame('2026-03-10T08:29:00+02:00', $items[30]['time']);
    }
}
