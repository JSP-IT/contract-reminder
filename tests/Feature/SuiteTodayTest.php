<?php

namespace Tests\Feature;

use App\Enums\DeadlineType;
use App\Enums\NoticeUnit;
use App\Enums\UserRole;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/**
 * The dashboard's Today shows the same as this app: its overdue deadlines come from the agenda (GET /api/suite/agenda with
 * scope=all) and the day from the feed, and both have to agree with the numbers of the summary, the app's own dashboard
 * and the deadline list.
 */
class SuiteTodayTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-03-10';

    private FakeOidcProvider $provider;

    private User $person;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
        $this->provider = FakeOidcProvider::install('contract-reminder');
    }

    /** @return array<string, array{UserRole}> */
    public static function roles(): array
    {
        return array_combine(array_column(UserRole::cases(), 'value'), array_map(fn (UserRole $role) => [$role], UserRole::cases()));
    }

    /** The person of the test and a colleague, with deadlines of every kind before, on and after today. */
    private function contracts(UserRole $role): void
    {
        $this->person = User::factory()->create(['role' => $role, 'email' => 'person@example.com', 'oidc_subject' => 'sub-person', 'name' => 'Same Name']);
        // The same name: the owner is compared by the user, never by the name.
        $this->colleague = $this->editor(['name' => 'Same Name']);
        $mine = ['owner_id' => $this->person->id];
        $other = ['owner_id' => $this->colleague->id, 'created_by' => $this->colleague->id];
        $new = fn () => Contract::factory()->state(['created_at' => '2025-06-02 12:00:00']);

        // Passed and waiting.
        $new()->fixedUntil('2026-02-27')->create(['title' => 'Ended, not marked'] + $mine);
        $new()->automatic('2026-06-05', 12, 3)->create(['title' => 'Missed notice'] + $other); // 2026-03-05.
        $new()->create(['title' => 'Missed review', 'review_date' => '2026-03-09', 'end_date' => '2026-12-31'] + $other);
        $new()->create(['title' => 'Missed decision', 'renewal_type' => 'manual', 'end_date' => '2026-04-30', 'notice_period' => 2, 'notice_unit' => NoticeUnit::Months]);
        // Today.
        $new()->fixedUntil(self::TODAY)->create(['title' => 'Ends today'] + $mine);
        $new()->automatic('2026-06-10', 12, 3)->create(['title' => 'Notice today'] + $other);
        // Later.
        $new()->fixedUntil('2026-03-14')->create(['title' => 'Ends soon'] + $other);
        // Over: the terms have been renewed every month, and the notice deadlines of the past ones need nothing.
        $new()->automatic('2025-12-31', 1, 14, NoticeUnit::Days)->create(['title' => 'Monthly'] + $mine);
        // Never there.
        $new()->fixedUntil('2026-03-01')->create(['title' => 'Marked ended', 'status' => 'ended'] + $mine);
        $new()->fixedUntil('2026-03-01')->create(['title' => 'Draft', 'status' => 'draft'] + $mine);
        $new()->fixedUntil('2026-03-01')->create(['title' => 'Archived', 'archived_at' => now()] + $mine);
        // Only for an administrator, its owner and the one who added it.
        $new()->confidential()->fixedUntil('2026-03-02')->create(['title' => 'Secret'] + $other);
        $new()->confidential()->fixedUntil(self::TODAY)->create(['title' => 'Secret today'] + $other);
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        $claims = $this->provider->person('sub-person', 'person@example.com', $this->person->role->value);

        return ['Accept' => 'application/json', 'Accept-Language' => 'en', 'Authorization' => 'Bearer '.$this->provider->sign($claims)];
    }

    /**
     * The agenda as Today asks for it: 84 days back and 7 ahead.
     *
     * @return Collection<string, array<string, mixed>>
     */
    private function agenda(string $scope = '&scope=all'): Collection
    {
        return collect($this->get('/api/suite/agenda?from=2025-12-16&to=2026-03-17&tz=Europe/Helsinki'.$scope, $this->headers())->assertOk()->json('items'))->keyBy('id');
    }

    /**
     * The open items before today, as the dashboard picks them.
     *
     * @return Collection<string, array<string, mixed>>
     */
    private function waiting(): Collection
    {
        return $this->agenda()->filter(fn (array $i) => $i['time'] < today()->toDateString() && in_array($i['tone'], ['warning', 'danger'], true));
    }

    private function number(string $id): int
    {
        return collect($this->get('/api/suite/summary', $this->headers())->assertOk()->json('items'))->keyBy('id')[$id]['value'];
    }

    #[DataProvider('roles')]
    public function test_the_passed_deadlines_of_the_agenda_are_the_overdue_ones_of_the_app(UserRole $role): void
    {
        $this->contracts($role);

        $waiting = $this->waiting();

        $expected = ['Contract ends: Ended, not marked', 'Notice deadline: Missed notice', 'Review date: Missed review', 'Renewal decision due: Missed decision'];
        if ($role === UserRole::Admin) {
            $expected[] = 'Contract ends: Secret';
        }
        $this->assertEqualsCanonicalizing($expected, $waiting->pluck('title')->all());
        $this->assertSame(['danger'], $waiting->pluck('tone')->unique()->values()->all());
        $this->assertCount($this->number('overdue'), $waiting);
        // The app's own dashboard and list for the same person.
        $this->actingAs($this->person)->get(route('dashboard'))->assertOk()->assertViewHas('counts', fn (array $counts) => $counts['overdue'] === $waiting->count());
        $this->get(route('deadlines', ['range' => 30]))->assertOk()->assertViewHas('items', fn (Collection $items) => $items->filter(fn ($i) => $i->deadline->date->lessThan(today()))->count() === $waiting->count());
    }

    #[DataProvider('roles')]
    public function test_the_days_deadlines_are_the_same_in_the_agenda_the_feed_and_the_app(UserRole $role): void
    {
        $this->contracts($role);

        $agenda = $this->agenda()->filter(fn (array $i) => str_starts_with($i['time'], self::TODAY));
        $feed = collect($this->get('/api/suite/feed?date='.self::TODAY.'&tz=Europe/Helsinki', $this->headers())->assertOk()->json('items'))->where('kind', 'agenda')->keyBy('id');

        $this->assertCount($role === UserRole::Admin ? 3 : 2, $agenda);
        $this->assertEquals($agenda->sortKeys()->all(), $feed->sortKeys()->all());
        $this->assertNotContains('neutral', $agenda->pluck('tone')->all());
        $this->actingAs($this->person)->get(route('deadlines', ['range' => 30]))->assertViewHas('items', fn (Collection $items) => $items
            ->filter(fn ($i) => $i->deadline->date->equalTo(today()) && $i->deadline->type !== DeadlineType::Renewal)->count() === $agenda->count());
    }

    #[DataProvider('roles')]
    public function test_only_the_owners_items_are_mine(UserRole $role): void
    {
        $this->contracts($role);

        $mine = $this->agenda()->where('mine', true)->pluck('title')->unique()->values()->all();

        $this->assertEqualsCanonicalizing(['Contract ends: Ended, not marked', 'Contract ends: Ends today', 'Notice deadline: Monthly'], $mine);
        foreach ($this->agenda() as $item) {
            $this->assertIsBool($item['mine']);
        }
        // The same as "only mine" in the app's deadline list.
        $this->actingAs($this->person)->get(route('deadlines', ['range' => 30, 'owner' => 'me']))
            ->assertViewHas('items', fn (Collection $items) => $items->filter(fn ($i) => $i->deadline->date->lessThan(today()))->count() === $this->waiting()->where('mine', true)->count());
    }

    #[DataProvider('roles')]
    public function test_a_confidential_contract_of_another_person_is_only_for_an_administrator(UserRole $role): void
    {
        $this->contracts($role);

        foreach (['&scope=all', '', '&scope=everything', '&scope[]=all'] as $scope) {
            $titles = $this->agenda($scope)->pluck('title')->all();
            $this->assertSame($role === UserRole::Admin, in_array('Contract ends: Secret', $titles, true), $scope);
        }
        // The app shows every visible contract to everyone, so the scope changes nothing here.
        $this->assertSame($this->agenda('')->all(), $this->agenda()->all());
    }

    public function test_a_handled_deadline_no_longer_waits(): void
    {
        $this->contracts(UserRole::Editor);
        $this->assertCount(4, $this->waiting());

        Contract::query()->where('title', 'Ended, not marked')->sole()->update(['status' => 'ended']);
        Contract::query()->where('title', 'Missed review')->sole()->update(['review_date' => null]);
        Contract::query()->where('title', 'Missed notice')->sole()->update(['status' => 'notice_given', 'notice_given_on' => '2026-03-04']);

        $this->assertSame(['Renewal decision due: Missed decision'], $this->waiting()->pluck('title')->values()->all());
        $this->assertSame(1, $this->number('overdue'));
    }

    public function test_the_notice_deadlines_of_renewed_terms_are_over(): void
    {
        $this->contracts(UserRole::Editor);

        $monthly = $this->agenda()->where('title', 'Notice deadline: Monthly');

        // The terms of December, January and February have been renewed; the notice for March is still to come.
        $this->assertSame(['2025-12-17', '2026-01-17', '2026-02-14'], $monthly->where('tone', 'neutral')->map(fn (array $i) => substr($i['time'], 0, 10))->values()->all());
        $this->assertSame(['2026-03-17'], $monthly->where('tone', 'danger')->map(fn (array $i) => substr($i['time'], 0, 10))->values()->all());
    }

    public function test_the_next_day_an_open_deadline_becomes_overdue_everywhere(): void
    {
        $this->contracts(UserRole::Viewer);
        $this->travelTo(now()->addDay());

        $this->assertCount(6, $this->waiting());
        $this->assertSame(6, $this->number('overdue'));
    }

    public function test_the_persons_own_items_are_kept_when_there_are_too_many(): void
    {
        $this->contracts(UserRole::Editor);
        Contract::factory()->count(60)->fixedUntil(self::TODAY)->create(['title' => 'Another', 'created_at' => '2025-06-02 12:00:00']);
        $added = Contract::factory()->create(['title' => 'Added by me', 'created_by' => $this->person->id, 'created_at' => '2026-03-10 08:00:00']);

        $feed = collect($this->get('/api/suite/feed', $this->headers())->assertOk()->json('items'));

        $this->assertCount(50, $feed);
        $this->assertSame('contract:'.$added->id.':added', $feed->last()['id']);
        $this->assertTrue($feed->last()['mine']);
        $this->assertSame('Contract ends: Ends today', $feed->first()['title']);
    }
}
