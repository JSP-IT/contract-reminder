<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Partner;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\ContractFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/notifications for the bell of the JSP-IT Business Suite dashboard (integration contract 1). */
class SuiteNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private const KINDS = ['notice_reminder', 'decision_reminder', 'expiry_reminder', 'review_reminder'];

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        // 9.00 in the application's time zone, Europe/Helsinki (UTC+2 until the end of March).
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    private function notifications(?string $token, ?string $since = null, ?string $language = null): TestResponse
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        if ($language !== null) {
            $headers['Accept-Language'] = $language;
        }

        return $this->get('/api/suite/notifications'.($since === null ? '' : '?since='.rawurlencode($since)), $headers);
    }

    private function tokenFor(User $user, ?string $role = null): string
    {
        return $this->provider->sign($this->provider->person((string) $user->oidc_subject, $user->email, $role ?? $user->role->value));
    }

    /** @return array<string, array<string, mixed>> */
    private function items(TestResponse $response): array
    {
        return collect($response->assertOk()->json('items'))->keyBy('id')->all();
    }

    /** Contracts added long before the day of the tests. */
    private function contracts(): ContractFactory
    {
        return Contract::factory()->state(['created_at' => '2025-12-01 12:00:00']);
    }

    private function person(string $subject, string $role = 'editor', array $attributes = []): User
    {
        $factory = User::factory();
        $factory = $role === 'admin' ? $factory->admin() : ($role === 'viewer' ? $factory->viewer() : $factory);

        return $factory->create(['oidc_subject' => $subject, 'email' => $subject.'@example.com'] + $attributes);
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->notifications('anything')->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401_and_no_role_or_a_deactivated_user_403(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $claims = $this->provider->person('sub-a', 'a@example.com', 'admin');

        $this->notifications(null, language: 'en')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['error' => 'unauthorized', 'message' => 'Sign in: the request has no access token.']);
        $this->notifications('not.a.token')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"')
            ->assertJsonPath('error', 'invalid_token');
        $this->notifications($this->provider->signWithWrongKey($claims))->assertUnauthorized();
        $this->notifications($this->provider->sign(['aud' => ['suite-portal']] + $claims))->assertUnauthorized();
        $this->notifications($this->provider->sign(['exp' => now()->getTimestamp() - 120] + $claims))->assertUnauthorized();
        $this->assertSame(0, User::query()->count());

        $this->notifications($this->provider->sign($this->provider->person('sub-x', 'x@example.com', 'supervisor')), language: 'en')
            ->assertForbidden()->assertJsonPath('error', 'forbidden')->assertHeader('Cache-Control', 'no-store, private');
        $gone = $this->person('sub-gone', 'viewer', ['is_active' => false]);
        $this->notifications($this->tokenFor($gone))->assertForbidden();
    }

    public function test_an_invalid_since_gets_400(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->tokenFor($this->person('sub-v', 'viewer'));

        foreach (['yesterday', '2026-03-01', '2026-02-30T00:00:00Z', '2026-03-01T24:00:00Z', '2026-03-01T10:00:00', '2026-03-01T10:00:00+2', '2026-03-01 10:00:00Z', '2026-03-01T10:00:00+24:00'] as $since) {
            $this->notifications($token, $since, 'en')->assertStatus(400)->assertHeader('Cache-Control', 'no-store, private')
                ->assertExactJson(['error' => 'validation', 'message' => 'since must be a date and time (RFC 3339), such as 2026-11-12T08:00:00Z.']);
        }
        $this->get('/api/suite/notifications?since[]=2026-03-01T00:00:00Z', ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->assertStatus(400);

        foreach (['2026-03-01T00:00:00Z', '2026-03-01t02:00:00.123+02:00', '2026-03-01T02:00:00-05:30'] as $since) {
            $this->notifications($token, $since)->assertOk();
        }
        // A + that the caller did not encode arrives as a space.
        $this->get('/api/suite/notifications?since=2026-03-01T02:00:00+02:00', ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->assertOk();
    }

    public function test_the_reminders_of_the_persons_own_contracts_are_notifications(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->person('sub-o', 'viewer');
        $other = $this->person('sub-other');
        $partner = Partner::factory()->create(['name' => 'Clean Office Ltd']);
        $mine = $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Cleaning', 'owner_id' => $owner->id, 'partner_id' => $partner->id]);
        $secret = $this->contracts()->confidential()->automatic('2026-06-20', 12, 3)->create(['title' => 'Alarm service', 'owner_id' => $owner->id]); // Notice deadline 2026-03-20.
        $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Someone else\'s', 'owner_id' => $other->id]);
        $this->contracts()->fixedUntil('2026-03-11')->create(['title' => 'Nobody\'s']);
        $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Ended', 'owner_id' => $owner->id, 'status' => 'ended']);
        $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Draft', 'owner_id' => $owner->id, 'status' => 'draft']);
        $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Archived', 'owner_id' => $owner->id, 'archived_at' => '2026-03-01 10:00:00']);
        $this->contracts()->fixedUntil('2026-09-24')->create(['title' => 'Far away', 'owner_id' => $owner->id]);

        $response = $this->notifications($this->tokenFor($owner), language: 'en')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('contract', 1)->assertJsonPath('app', self::CLIENT_ID);
        $this->assertSame([], $response->headers->getCookies(), 'The endpoint is stateless.');

        $this->assertSame([
            [
                // 14 days before the end: the reminder step of 14 days was reached today.
                'id' => 'reminder:'.$mine->id.':expiry:2026-03-24',
                'kind' => 'expiry_reminder',
                'severity' => 'warning',
                'title' => 'Contract ends on 24 Mar 2026: Cleaning',
                'detail' => 'Clean Office Ltd',
                'time' => '2026-03-10T00:00:00+02:00',
                'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$mine->id,
            ],
            [
                // 10 days before the notice deadline: the step of 14 days was reached four days ago.
                'id' => 'reminder:'.$secret->id.':notice:2026-03-20',
                'kind' => 'notice_reminder',
                'severity' => 'warning',
                'title' => 'Notice deadline on 20 Mar 2026: Alarm service',
                'time' => '2026-03-06T00:00:00+02:00',
                'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$secret->id,
            ],
        ], $response->json('items'));

        // The other person gets only the reminder of their own contract.
        $this->assertSame(['reminder:'.$this->contractId('Someone else\'s').':expiry:2026-03-24'], array_keys($this->items($this->notifications($this->tokenFor($other)))));
    }

    public function test_administrators_get_the_reminders_of_contracts_without_an_active_owner_like_the_emails(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $admin = $this->person('sub-a', 'admin');
        $editor = $this->person('sub-e');
        $left = $this->person('sub-left', 'editor', ['is_active' => false]);
        $nobody = $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Nobody\'s']);
        $leftOwner = $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Owner left', 'owner_id' => $left->id]);
        $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Other addresses', 'notify_emails' => 'office@example.com']);
        $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Owned', 'owner_id' => $editor->id]);
        $demo = $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Demo']);
        $demo->forceFill(['demo' => true])->saveQuietly();

        $items = $this->items($this->notifications($this->tokenFor($admin), language: 'fi'));
        $this->assertEqualsCanonicalizing([
            'reminder:'.$nobody->id.':expiry:2026-03-24',
            'reminder:'.$leftOwner->id.':expiry:2026-03-24',
        ], array_keys($items));
        $this->assertSame('Ei aktiivista vastuuhenkilöä: saat muistutuksen ylläpitäjänä', $items['reminder:'.$nobody->id.':expiry:2026-03-24']['detail']);
        $this->assertSame('Sopimus päättyy 24.3.2026: Nobody\'s', $items['reminder:'.$nobody->id.':expiry:2026-03-24']['title']);

        // Others than administrators do not get them.
        $this->assertSame(['reminder:'.$this->contractId('Owned').':expiry:2026-03-24'], array_keys($this->items($this->notifications($this->tokenFor($editor)))));
    }

    private function contractId(string $title): int
    {
        return Contract::query()->where('title', $title)->sole()->id;
    }

    public function test_the_notification_is_there_without_email(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->person('sub-o', 'editor', ['email_reminders' => false]);
        Setting::current()->forceFill(['email_reminders_enabled' => false])->save();
        $failed = $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Email failed', 'owner_id' => $owner->id]);
        ReminderDelivery::query()->create([
            'contract_id' => $failed->id, 'user_id' => $owner->id, 'recipient' => $owner->email, 'deadline_type' => 'expiry',
            'deadline_on' => '2026-03-24', 'offset_days' => 14, 'status' => ReminderDelivery::FAILED, 'attempts' => 3, 'error' => 'Connection refused',
        ]);
        $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'No reminders', 'owner_id' => $owner->id, 'reminder_days' => '']);
        $own = $this->contracts()->fixedUntil('2026-03-13')->create(['title' => 'Own reminder days', 'owner_id' => $owner->id, 'reminder_days' => '3']);

        $items = $this->items($this->notifications($this->tokenFor($owner)));

        $this->assertEqualsCanonicalizing(['reminder:'.$failed->id.':expiry:2026-03-24', 'reminder:'.$own->id.':expiry:2026-03-13'], array_keys($items));
        $this->assertSame('2026-03-10T00:00:00+02:00', $items['reminder:'.$own->id.':expiry:2026-03-13']['time']);
    }

    public function test_the_id_stays_and_the_time_moves_only_when_the_reminder_needs_attention_again(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->person('sub-o');
        $contract = $this->contracts()->fixedUntil('2026-03-24')->create(['title' => 'Cleaning', 'owner_id' => $owner->id]);
        $id = 'reminder:'.$contract->id.':expiry:2026-03-24';
        $at = function (string $day) use ($owner) {
            $this->travelTo(CarbonImmutable::parse($day.' 09:00', 'Europe/Helsinki'));

            return $this->items($this->notifications($this->tokenFor($owner)));
        };

        $this->assertSame(['severity' => 'warning', 'time' => '2026-03-10T00:00:00+02:00'], array_intersect_key($at('2026-03-10')[$id], ['time' => 1, 'severity' => 1]));
        $this->assertSame('2026-03-10T00:00:00+02:00', $at('2026-03-16')[$id]['time'], 'Nothing new until the next step.');
        $this->assertSame('2026-03-17T00:00:00+02:00', $at('2026-03-17')[$id]['time'], 'The step of 7 days.');
        $this->assertSame('2026-03-23T00:00:00+02:00', $at('2026-03-23')[$id]['time'], 'The step of 1 day.');
        $onTheDay = $at('2026-03-24')[$id];
        $this->assertSame(['2026-03-23T00:00:00+02:00', 'danger'], [$onTheDay['time'], $onTheDay['severity']]);

        // The day after, the contract has ended but is not marked as ended: a notification of its own.
        $passed = $at('2026-03-25');
        $this->assertSame(['reminder:'.$contract->id.':expiry:2026-03-24:passed'], array_keys($passed));
        $this->assertSame([
            'id' => 'reminder:'.$contract->id.':expiry:2026-03-24:passed',
            'kind' => 'expiry_reminder',
            'severity' => 'danger',
            'title' => 'Contract ended on 24 Mar 2026 but is not marked as ended: Cleaning',
            'time' => '2026-03-25T00:00:00+02:00',
            'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$contract->id,
        ], $passed['reminder:'.$contract->id.':expiry:2026-03-24:passed']);

        // Marked as ended, it needs nothing more.
        $contract->forceFill(['status' => 'ended'])->save();
        $this->assertSame([], $at('2026-03-26'));
    }

    public function test_a_contract_added_after_a_step_has_the_time_it_was_added(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->person('sub-o');
        $contract = Contract::factory()->fixedUntil('2026-03-20')->create(['owner_id' => $owner->id, 'created_at' => '2026-03-09 15:30:00']);

        $this->assertSame('2026-03-09T15:30:00+02:00', $this->notifications($this->tokenFor($owner))->json('items.0.time'));
        $this->assertSame('reminder:'.$contract->id.':expiry:2026-03-20', $this->notifications($this->tokenFor($owner))->json('items.0.id'));
    }

    public function test_nothing_before_since_or_in_the_future(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->person('sub-o');
        $recent = $this->contracts()->fixedUntil('2026-05-20')->create(['owner_id' => $owner->id]); // Step of 90 days on 2026-02-19.
        $old = $this->contracts()->fixedUntil('2026-04-30')->create(['owner_id' => $owner->id]); // Step of 90 days on 2026-01-30.
        $this->contracts()->fixedUntil('2026-06-09')->create(['owner_id' => $owner->id]); // Step of 90 days tomorrow.
        $token = $this->tokenFor($owner);

        $this->assertSame(['reminder:'.$recent->id.':expiry:2026-05-20'], array_keys($this->items($this->notifications($token))), '30 days back by default.');
        $this->assertSame([], array_keys($this->items($this->notifications($token, '2026-02-19T00:00:01+02:00'))));
        $this->assertSame(['reminder:'.$recent->id.':expiry:2026-05-20'], array_keys($this->items($this->notifications($token, '2026-02-18T22:00:00Z'))));
        $this->assertSame(
            ['reminder:'.$recent->id.':expiry:2026-05-20', 'reminder:'.$old->id.':expiry:2026-04-30'],
            array_keys($this->items($this->notifications($token, '2026-01-01T00:00:00Z'))),
        );
        foreach ($this->notifications($token, '2000-01-01T00:00:00Z')->json('items') as $item) {
            $this->assertLessThanOrEqual(now()->getTimestamp(), strtotime($item['time']));
        }
    }

    public function test_kinds_and_titles_are_translated_and_every_kind_is_listed(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->person('sub-o', 'viewer');
        $this->contracts()->automatic('2026-06-20', 12, 3)->create(['title' => 'Alarm', 'owner_id' => $owner->id, 'review_date' => '2026-03-12']);
        $this->contracts()->create(['title' => 'Lease', 'owner_id' => $owner->id, 'renewal_type' => 'manual', 'end_date' => '2026-06-15', 'notice_period' => 3, 'notice_unit' => 'months']);
        $token = $this->tokenFor($owner);

        $en = $this->notifications($token, language: 'en-GB,en;q=0.8')->assertOk()->json();
        $this->assertSame([
            ['id' => 'notice_reminder', 'label' => 'Notice deadline reminders'],
            ['id' => 'decision_reminder', 'label' => 'Renewal decision reminders'],
            ['id' => 'expiry_reminder', 'label' => 'Contract end reminders'],
            ['id' => 'review_reminder', 'label' => 'Review date reminders'],
        ], $en['kinds']);
        $this->assertSame(['Irtisanomisen määräaikojen muistutukset', 'Uusimispäätösten muistutukset', 'Sopimusten päättymisen muistutukset', 'Tarkistuspäivien muistutukset'],
            array_column($this->notifications($token, language: 'fi')->json('kinds'), 'label'));
        // Other languages get the application's default language.
        $this->assertSame('Irtisanomisen määräaikojen muistutukset', $this->notifications($token, language: 'de')->json('kinds.0.label'));

        $titles = array_column($en['items'], 'title', 'kind');
        // Newest first: the steps were reached on 8, 6 and 5 March.
        $this->assertSame([
            'decision_reminder' => 'Renewal decision due on 15 Mar 2026: Lease',
            'notice_reminder' => 'Notice deadline on 20 Mar 2026: Alarm',
            'review_reminder' => 'Review date on 12 Mar 2026: Alarm',
        ], $titles);
        foreach ($en['items'] as $item) {
            $this->assertContains($item['kind'], array_column($en['kinds'], 'id'));
            $this->assertMatchesRegularExpression('/^[a-z0-9_.:-]{1,80}$/', $item['id']);
        }
        $this->assertSame(self::KINDS, array_column($this->notifications($this->tokenFor($this->person('sub-a', 'admin')))->json('kinds'), 'id'));
    }

    public function test_at_most_100_notifications_newest_first(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->person('sub-o');
        foreach (range(0, 109) as $i) {
            // Ends within the next 90 days, so the step of 90 days was reached on one of the last 20 days.
            $this->contracts()->fixedUntil(now()->addDays(71 + ($i % 19))->toDateString())->create(['owner_id' => $owner->id, 'title' => trim(str_repeat('Long title ', 18))]);
        }

        $items = $this->notifications($this->tokenFor($owner))->assertOk()->json('items');

        $this->assertCount(100, $items);
        $times = array_map(fn (array $i) => strtotime($i['time']), $items);
        $sorted = $times;
        rsort($sorted);
        $this->assertSame($sorted, $times);
        $this->assertSame(100, count(array_unique(array_column($items, 'id'))));
        foreach ($items as $item) {
            $this->assertLessThanOrEqual(160, mb_strlen($item['title']));
        }
    }
}
