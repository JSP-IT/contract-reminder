<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Enums\DeadlineType;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Models\Contract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    public function test_notice_before_the_deadline_ends_the_contract_at_the_end_of_the_term(): void
    {
        $contract = Contract::factory()->automatic('2026-12-31')->create();

        $this->actingAs($this->editor())->from(route('contracts.show', $contract))
            ->post(route('contracts.notice', $contract), ['notice_given_on' => '2026-03-10'])
            ->assertRedirect(route('contracts.show', $contract));

        $contract->refresh();
        $this->assertSame(ContractStatus::NoticeGiven, $contract->status);
        $this->assertSame('2026-12-31', $contract->schedule()->endsOn->toDateString());
        $this->assertSame(DeadlineType::Expiry, $contract->next_deadline_type);
        $this->assertSame('2026-12-31', $contract->next_deadline_on->toDateString());
    }

    public function test_late_notice_ends_the_contract_after_the_following_term(): void
    {
        // The notice deadline 2026-09-30 is missed by one day, so the contract runs one more year.
        $contract = Contract::factory()->automatic('2026-12-31')->create();
        $this->travelTo(now()->setDate(2026, 10, 1));

        $this->actingAs($this->editor())->post(route('contracts.notice', $contract), ['notice_given_on' => '2026-10-01'])->assertRedirect();

        $this->assertSame('2027-12-31', $contract->fresh()->schedule()->endsOn->toDateString());
    }

    public function test_notice_on_an_indefinite_contract_runs_the_notice_period(): void
    {
        $contract = Contract::factory()->create([
            'renewal_type' => RenewalType::Indefinite, 'end_date' => null, 'notice_period' => 2, 'notice_unit' => NoticeUnit::Weeks,
        ]);

        $this->actingAs($this->editor())->post(route('contracts.notice', $contract), ['notice_given_on' => '2026-03-10'])->assertRedirect();

        $this->assertSame('2026-03-24', $contract->fresh()->schedule()->endsOn->toDateString());
    }

    public function test_the_notice_date_is_validated(): void
    {
        $contract = Contract::factory()->automatic('2026-12-31')->create(['start_date' => '2025-01-01']);
        $editor = $this->editor();

        $this->actingAs($editor)->post(route('contracts.notice', $contract), ['notice_given_on' => '2023-12-31'])->assertSessionHasErrors('notice_given_on');
        $this->actingAs($editor)->post(route('contracts.notice', $contract), ['notice_given_on' => 'tomorrow'])->assertSessionHasErrors('notice_given_on');
        $this->assertSame(ContractStatus::Active, $contract->fresh()->status);
    }

    public function test_notice_can_be_given_before_the_contract_starts(): void
    {
        $manual = Contract::factory()->create(['renewal_type' => RenewalType::Manual, 'start_date' => '2026-03-17', 'end_date' => '2027-03-16', 'notice_period' => 1, 'notice_unit' => NoticeUnit::Months]);
        $automatic = Contract::factory()->automatic('2027-03-16')->create(['start_date' => '2026-03-17']);
        $indefinite = Contract::factory()->create(['renewal_type' => RenewalType::Indefinite, 'start_date' => '2026-03-17', 'end_date' => null, 'notice_period' => 1, 'notice_unit' => NoticeUnit::Months]);
        $editor = $this->editor();

        foreach ([[$manual, '2027-03-16'], [$automatic, '2027-03-16'], [$indefinite, '2026-04-10']] as [$contract, $endsOn]) {
            // The form suggests today.
            $this->actingAs($editor)->get(route('contracts.show', $contract))->assertSee('value="2026-03-10"', false);
            $this->actingAs($editor)->post(route('contracts.notice', $contract), ['notice_given_on' => '2026-03-10'])->assertSessionHasNoErrors()->assertRedirect();

            $contract->refresh();
            $this->assertSame(ContractStatus::NoticeGiven, $contract->status);
            $this->assertSame('2026-03-10', $contract->notice_given_on->toDateString());
            $this->assertSame($endsOn, $contract->schedule()->endsOn->toDateString());
            $this->assertSame([DeadlineType::Expiry, $endsOn], [$contract->next_deadline_type, $contract->next_deadline_on->toDateString()]);
        }
    }

    public function test_the_notice_date_is_at_most_a_year_before_the_start_or_today(): void
    {
        $started = Contract::factory()->automatic('2026-12-31')->create(['start_date' => '2025-01-01']);
        $farAway = Contract::factory()->automatic('2029-12-31')->create(['start_date' => '2029-01-01']);
        $editor = $this->editor();

        foreach ([[$started, '2023-12-31', '2024-01-01'], [$farAway, '2025-03-09', '2025-03-10']] as [$contract, $tooEarly, $earliest]) {
            $this->actingAs($editor)->post(route('contracts.notice', $contract), ['notice_given_on' => $tooEarly])->assertSessionHasErrors('notice_given_on');
            $this->actingAs($editor)->post(route('contracts.notice', $contract), ['notice_given_on' => $earliest])->assertSessionHasNoErrors();
            $this->assertSame(ContractStatus::NoticeGiven, $contract->fresh()->status);
        }
    }

    public function test_the_messages_write_dates_in_the_language_of_the_person(): void
    {
        $contract = Contract::factory()->create(['renewal_type' => RenewalType::Manual, 'start_date' => '2026-01-08', 'end_date' => '2026-04-30']);
        $form = ['title' => 'X', 'renewal_type' => 'fixed', 'reminders' => 'default', 'start_date' => '2026-01-08', 'end_date' => '2026-01-07'];

        $this->actingAs($this->editor(['locale' => 'fi']));
        $this->post(route('contracts.notice', $contract), ['notice_given_on' => '2024-12-31'])
            ->assertSessionHasErrors(['notice_given_on' => 'Kentän irtisanomispäivä on oltava 8.1.2025 tai sen jälkeen.']);
        $this->post(route('contracts.notice', $contract), ['notice_given_on' => '2027-03-11'])
            ->assertSessionHasErrors(['notice_given_on' => 'Kentän irtisanomispäivä on oltava 10.3.2027 tai sitä ennen.']);
        $this->post(route('contracts.renew', $contract), ['end_date' => '2026-04-30'])
            ->assertSessionHasErrors(['end_date' => 'Kentän päättymispäivä on oltava päivämäärä 30.4.2026 jälkeen.']);
        $this->post(route('contracts.store'), ['start_date' => '1899-12-31'] + $form)
            ->assertSessionHasErrors(['start_date' => 'Kentän alkamispäivä on oltava 1.1.1900 tai sen jälkeen.']);
        // Another field as the limit is told by its name.
        $this->post(route('contracts.store'), $form)
            ->assertSessionHasErrors(['end_date' => 'Kentän päättymispäivä on oltava alkamispäivä tai sen jälkeen.']);

        $this->actingAs($this->editor(['locale' => 'en']))->post(route('contracts.renew', $contract), ['end_date' => '2026-04-30'])
            ->assertSessionHasErrors(['end_date' => 'The end date field must be a date after 30 Apr 2026.']);
    }

    public function test_notice_cannot_be_recorded_twice(): void
    {
        $contract = Contract::factory()->automatic('2026-12-31')->create(['status' => ContractStatus::NoticeGiven, 'notice_given_on' => '2026-03-01']);

        $this->actingAs($this->editor())->post(route('contracts.notice', $contract), ['notice_given_on' => '2026-03-10'])->assertStatus(409);
    }

    public function test_a_manual_contract_is_renewed_to_a_new_end_date(): void
    {
        $contract = Contract::factory()->create(['renewal_type' => RenewalType::Manual, 'end_date' => '2026-04-30', 'notice_period' => 1, 'notice_unit' => NoticeUnit::Months]);
        $this->assertSame(DeadlineType::Decision, $contract->next_deadline_type);

        $this->actingAs($this->editor())->post(route('contracts.renew', $contract), ['end_date' => '2026-04-30'])->assertSessionHasErrors('end_date');
        $this->actingAs($this->editor())->post(route('contracts.renew', $contract), ['end_date' => '2027-04-30'])->assertRedirect();

        $contract->refresh();
        $this->assertSame('2027-04-30', $contract->end_date->toDateString());
        $this->assertSame('2027-03-30', $contract->next_deadline_on->toDateString());
    }

    public function test_automatic_contracts_cannot_be_renewed_by_hand(): void
    {
        $contract = Contract::factory()->automatic('2026-12-31')->create();

        $this->actingAs($this->editor())->post(route('contracts.renew', $contract), ['end_date' => '2027-12-31'])->assertStatus(409);
    }

    public function test_ending_and_reopening_a_contract(): void
    {
        $contract = Contract::factory()->automatic('2026-12-31')->create();
        $editor = $this->editor();

        $this->actingAs($editor)->post(route('contracts.end', $contract))->assertRedirect();
        $contract->refresh();
        $this->assertSame(ContractStatus::Ended, $contract->status);
        $this->assertNull($contract->next_deadline_on);

        $this->actingAs($editor)->post(route('contracts.reopen', $contract))->assertRedirect();
        $contract->refresh();
        $this->assertSame(ContractStatus::Active, $contract->status);
        $this->assertSame('2026-09-30', $contract->next_deadline_on->toDateString());
    }

    public function test_archiving_hides_a_contract_from_deadlines(): void
    {
        $contract = Contract::factory()->fixedUntil('2026-04-01')->create(['title' => 'Old deal']);
        $editor = $this->editor();

        $this->actingAs($editor)->get(route('deadlines'))->assertSee('Old deal');
        $this->actingAs($editor)->post(route('contracts.archive', $contract))->assertRedirect(route('contracts.show', $contract));
        $this->assertTrue($contract->fresh()->isArchived());
        $this->actingAs($editor)->get(route('deadlines'))->assertDontSee('Old deal');

        $this->actingAs($editor)->post(route('contracts.restore', $contract))->assertRedirect();
        $this->assertFalse($contract->fresh()->isArchived());
    }

    public function test_automatic_renewals_roll_forward_when_the_term_has_passed(): void
    {
        $contract = Contract::factory()->automatic('2026-03-31', 12, 1)->create();
        $this->assertSame('2026-03-31', $contract->current_term_end->toDateString());

        $this->travelTo(now()->setDate(2026, 4, 2));
        $this->artisan('reminders:send')->assertSuccessful();

        $contract->refresh();
        $this->assertSame('2027-03-31', $contract->current_term_end->toDateString());
        $this->assertSame('2027-02-28', $contract->notice_deadline->toDateString());
    }
}
