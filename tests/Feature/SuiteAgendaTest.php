<?php

namespace Tests\Feature;

use App\Enums\NoticeUnit;
use App\Models\Contract;
use App\Models\User;
use Database\Factories\ContractFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/agenda: the feed's agenda items for a range of days (integration contract 1). */
class SuiteAgendaTest extends TestCase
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
    private function agenda(?string $token, array $query = [], ?string $language = null): TestResponse
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        if ($language !== null) {
            $headers['Accept-Language'] = $language;
        }

        return $this->get('/api/suite/agenda'.($query === [] ? '' : '?'.http_build_query($query)), $headers);
    }

    private function token(string $subject, string $email, string $role): string
    {
        return $this->provider->sign($this->provider->person($subject, $email, $role));
    }

    /** @return list<string> */
    private function ids(TestResponse $response): array
    {
        return array_column($response->assertOk()->json('items'), 'id');
    }

    /** Contracts added before the day of the tests. */
    private function contracts(): ContractFactory
    {
        return Contract::factory()->state(['created_at' => '2026-03-02 12:00:00']);
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->agenda('anything', ['from' => '2026-03-01', 'to' => '2026-03-31'])->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401_and_a_person_without_a_role_403(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $range = ['from' => '2026-03-01', 'to' => '2026-03-31'];

        $this->agenda(null, $range)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')->assertHeader('Cache-Control', 'no-store, private');
        $this->agenda('not.a.token', $range)->assertUnauthorized();
        $this->agenda($this->token('sub-x', 'x@example.com', 'supervisor'), $range)->assertForbidden();

        $this->viewer(['email' => 'gone@example.com', 'is_active' => false]);
        $this->agenda($this->token('sub-gone', 'gone@example.com', 'viewer'), $range)->assertForbidden();
    }

    public function test_a_missing_or_invalid_range_or_time_zone_gets_400(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->token('sub-v', 'v@example.com', 'viewer');

        $invalid = [
            'invalid from' => [['to' => '2026-03-31'], ['from' => '', 'to' => '2026-03-31'], ['from' => '2026-02-30', 'to' => '2026-03-31'], ['from' => '2026-3-1', 'to' => '2026-03-31'], ['from' => ['2026-03-01'], 'to' => '2026-03-31']],
            'invalid to' => [['from' => '2026-03-01'], ['from' => '2026-03-01', 'to' => 'tomorrow'], ['from' => '2026-03-01', 'to' => '2026-03-31T00:00:00']],
            'invalid range' => [['from' => '2026-03-10', 'to' => '2026-03-09'], ['from' => '2026-01-01', 'to' => '2026-04-03']],
            'invalid tz' => [['from' => '2026-03-01', 'to' => '2026-03-31', 'tz' => 'Mars/Olympus'], ['from' => '2026-03-01', 'to' => '2026-03-31', 'tz' => '+02:00'], ['from' => '2026-03-01', 'to' => '2026-03-31', 'tz' => 'europe/helsinki']],
        ];
        foreach ($invalid as $message => $queries) {
            foreach ($queries as $query) {
                $this->agenda($token, $query)->assertStatus(400)->assertJsonPath('message', $message)->assertHeader('Cache-Control', 'no-store, private');
            }
        }

        // 92 days including both ends (over the change to summer time), and a single day, are fine.
        $this->agenda($token, ['from' => '2026-01-01', 'to' => '2026-04-02', 'tz' => 'Europe/Helsinki'])->assertOk()->assertJsonPath('from', '2026-01-01')->assertJsonPath('to', '2026-04-02');
        $this->agenda($token, ['from' => '2026-03-01', 'to' => '2026-05-31'])->assertOk();
        $this->agenda($token, ['from' => '2026-03-01', 'to' => '2026-06-01'])->assertStatus(400);
        $this->agenda($token, ['from' => '2026-03-10', 'to' => '2026-03-10'])->assertOk();
    }

    public function test_the_deadlines_inside_the_range_are_all_day_agenda_items(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $before = $this->contracts()->fixedUntil('2026-03-31')->create(['title' => 'Before']);
        $first = $this->contracts()->fixedUntil('2026-04-01')->create(['title' => 'First day']);
        $notice = $this->contracts()->automatic('2026-07-15', 12, 3)->create(['title' => 'Alarm service']); // Notice deadline 2026-04-15.
        $last = $this->contracts()->fixedUntil('2026-04-30')->create(['title' => 'Last day', 'review_date' => '2026-04-20']);
        $after = $this->contracts()->fixedUntil('2026-05-01')->create(['title' => 'After']);
        $this->contracts()->automatic('2026-04-09', 12, 3)->create(['title' => 'Renews']); // Only a renewal (2026-04-10) in the range.
        $this->contracts()->fixedUntil('2026-04-10')->create(['title' => 'Ended', 'status' => 'ended']);

        $response = $this->agenda($this->token('sub-v', 'v@example.com', 'viewer'), ['from' => '2026-04-01', 'to' => '2026-04-30', 'tz' => 'Europe/Helsinki'], 'en')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('contract', 1)->assertJsonPath('app', self::CLIENT_ID)
            ->assertJsonPath('from', '2026-04-01')->assertJsonPath('to', '2026-04-30');
        $this->assertSame([], $response->headers->getCookies(), 'The endpoint is stateless.');

        $this->assertSame([
            'deadline:'.$first->id.':expiry:2026-04-01',
            'deadline:'.$notice->id.':notice:2026-04-15',
            'deadline:'.$last->id.':review:2026-04-20',
            'deadline:'.$last->id.':expiry:2026-04-30',
        ], $this->ids($response));
        $this->assertSame([
            'id' => 'deadline:'.$notice->id.':notice:2026-04-15',
            'kind' => 'agenda',
            'time' => '2026-04-15T00:00:00+03:00',
            'allDay' => true,
            'title' => 'Notice deadline: Alarm service',
            'tone' => 'danger',
            'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$notice->id,
            'mine' => false,
        ], $response->json('items.1'));
        $this->assertNotContains($before->id, array_map(fn (string $id) => (int) explode(':', $id)[1], $this->ids($response)));
        $this->assertNotContains($after->id, array_map(fn (string $id) => (int) explode(':', $id)[1], $this->ids($response)));

        // The days start at midnight in the requested time zone.
        $times = array_column($this->agenda($this->token('sub-v', 'v@example.com', 'viewer'), ['from' => '2026-04-01', 'to' => '2026-04-01', 'tz' => 'America/New_York'])->json('items'), 'time');
        $this->assertSame(['2026-04-01T00:00:00-04:00'], $times);
    }

    public function test_recurring_deadlines_are_expanded_within_the_range(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        // Renews every month; notice two weeks before the end of each term.
        $monthly = $this->contracts()->automatic('2026-03-31', 1, 14, NoticeUnit::Days)->create(['title' => 'Monthly']);

        $ids = $this->ids($this->agenda($this->token('sub-v', 'v@example.com', 'viewer'), ['from' => '2026-03-01', 'to' => '2026-05-31']));

        $this->assertSame([
            'deadline:'.$monthly->id.':notice:2026-03-17',
            'deadline:'.$monthly->id.':notice:2026-04-16',
            'deadline:'.$monthly->id.':notice:2026-05-17',
        ], $ids);
    }

    public function test_the_agenda_respects_the_persons_permissions_like_the_feed(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->editor(['email' => 'owner@example.com', 'oidc_subject' => 'sub-o']);
        $public = $this->contracts()->fixedUntil('2026-03-20')->create(['title' => 'Public']);
        $secret = $this->contracts()->fixedUntil('2026-03-25')->create(['title' => 'Secret', 'is_confidential' => true, 'owner_id' => $owner->id]);
        $range = ['from' => '2026-03-01', 'to' => '2026-03-31'];

        $this->assertSame(['deadline:'.$public->id.':expiry:2026-03-20'], $this->ids($this->agenda($this->token('sub-v', 'viewer@example.com', 'viewer'), $range)));
        $expected = ['deadline:'.$public->id.':expiry:2026-03-20', 'deadline:'.$secret->id.':expiry:2026-03-25'];
        $this->assertSame($expected, $this->ids($this->agenda($this->token('sub-o', 'owner@example.com', 'editor'), $range)));
        $this->assertSame($expected, $this->ids($this->agenda($this->token('sub-a', 'admin@example.com', 'admin'), $range)));

        $viewer = User::query()->where('oidc_subject', 'sub-v')->sole();
        $this->actingAs($viewer)->get(route('contracts.show', $secret))->assertForbidden();
    }

    public function test_the_items_are_sorted_by_time_then_id_and_equal_to_the_feeds_items(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->editor(['email' => 'owner@example.com', 'oidc_subject' => 'sub-o']);
        $this->contracts()->fixedUntil('2026-03-20')->create(['title' => 'Zeta']);
        $this->contracts()->automatic('2026-06-20', 12, 3)->create(['title' => 'Alpha']); // Notice deadline 2026-03-20.
        $this->contracts()->fixedUntil('2026-03-20')->create(['title' => 'Mine', 'owner_id' => $owner->id, 'review_date' => '2026-03-12']);
        $this->contracts()->fixedUntil('2026-03-11')->create(['title' => 'Earlier']);
        $token = $this->token('sub-o', 'owner@example.com', 'editor');

        $items = $this->agenda($token, ['from' => '2026-03-10', 'to' => '2026-03-31', 'tz' => 'Europe/Helsinki'], 'fi')->assertOk()->json('items');

        $keys = array_map(fn (array $i) => [strtotime($i['time']), $i['id']], $items);
        $sorted = $keys;
        sort($sorted);
        $this->assertSame($sorted, $keys);
        $this->assertCount(5, $items);

        // Every item is the feed's item of its day, with the same id.
        $byDay = collect($items)->groupBy(fn (array $i) => substr($i['time'], 0, 10));
        foreach ($byDay as $day => $agenda) {
            $feed = collect($this->get('/api/suite/feed?date='.$day.'&tz=Europe/Helsinki', ['Authorization' => 'Bearer '.$token, 'Accept-Language' => 'fi'])->assertOk()->json('items'))
                ->where('kind', 'agenda')->keyBy('id');
            $this->assertEqualsCanonicalizing($feed->keys()->all(), $agenda->pluck('id')->all(), $day);
            foreach ($agenda as $item) {
                $this->assertSame($feed[$item['id']], $item);
            }
        }

        // The same ids on every call.
        $this->assertSame(array_column($items, 'id'), $this->ids($this->agenda($token, ['from' => '2026-03-10', 'to' => '2026-03-31', 'tz' => 'Europe/Helsinki'])));
    }

    public function test_the_agenda_has_at_most_500_items(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        // Monthly renewals: three notice deadlines and a review date each in three months, 520 in all.
        $this->contracts()->count(130)->automatic('2026-03-31', 1, 14, NoticeUnit::Days)->create(['review_date' => '2026-04-05']);

        $items = $this->agenda($this->token('sub-a', 'admin@example.com', 'admin'), ['from' => '2026-03-01', 'to' => '2026-05-31'])->assertOk()->json('items');

        $this->assertCount(500, $items);
        $this->assertSame(500, count(array_unique(array_column($items, 'id'))));
        foreach ($items as $item) {
            $this->assertMatchesRegularExpression('/^[a-z0-9_.:-]{1,80}$/', $item['id']);
        }
    }
}
