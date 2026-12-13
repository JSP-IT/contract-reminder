<?php

namespace Tests\Feature;

use App\Enums\DeadlineType;
use App\Enums\RenewalType;
use App\Enums\ValueDirection;
use App\Enums\ValuePeriod;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    /** @return array<string, mixed> */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Office lease',
            'reference' => 'L-1',
            'renewal_type' => 'automatic',
            'start_date' => '2025-01-01',
            'end_date' => '2026-12-31',
            'renewal_period_months' => '12',
            'notice_period' => '3',
            'notice_unit' => 'months',
            'reminders' => 'default',
            'value_amount' => '1 250,50',
            'value_currency' => 'eur',
            'value_period' => 'monthly',
        ], $overrides);
    }

    public function test_an_editor_creates_a_contract_and_its_deadlines_are_calculated(): void
    {
        $editor = $this->editor();
        $partner = Partner::factory()->create();
        $category = Category::factory()->create();

        $response = $this->actingAs($editor)->post(route('contracts.store'), $this->validInput([
            'partner_id' => $partner->id,
            'category_id' => $category->id,
            'owner_id' => $editor->id,
            'notify_emails' => 'finance@example.com, ceo@example.com',
            'documents' => [
                ['label' => 'Signed contract', 'location' => 'https://docs.example.com/lease.pdf'],
                ['label' => '', 'location' => ''],
            ],
        ]));

        $contract = Contract::query()->sole();
        $response->assertRedirect(route('contracts.show', $contract));
        $this->assertSame($editor->id, $contract->created_by);
        $this->assertSame('2026-12-31', $contract->current_term_end->toDateString());
        $this->assertSame('2026-09-30', $contract->notice_deadline->toDateString());
        $this->assertSame('2026-09-30', $contract->next_deadline_on->toDateString());
        $this->assertSame(DeadlineType::Notice, $contract->next_deadline_type);
        $this->assertSame('1250.50', $contract->value_amount);
        $this->assertSame('EUR', $contract->value_currency);
        $this->assertNull($contract->reminder_days);
        $this->assertCount(1, $contract->documents);

        $this->get(route('contracts.show', $contract))->assertOk()
            ->assertSee('Office lease')
            ->assertSee('href="https://docs.example.com/lease.pdf"', false);
    }

    public function test_the_renewal_type_decides_which_fields_are_kept(): void
    {
        $this->actingAs($this->editor())->post(route('contracts.store'), $this->validInput([
            'renewal_type' => 'fixed',
            'reminders' => 'custom',
            'reminder_days' => '7, 30, 30, 60',
            'value_amount' => '',
        ]))->assertRedirect();

        $contract = Contract::query()->sole();
        $this->assertSame(RenewalType::Fixed, $contract->renewal_type);
        $this->assertNull($contract->renewal_period_months);
        $this->assertSame('60,30,7', $contract->reminder_days);
        $this->assertNull($contract->value_currency);
        $this->assertSame(DeadlineType::Expiry, $contract->next_deadline_type);
    }

    public function test_the_value_is_a_cost_or_income_with_an_optional_vat_rate(): void
    {
        $editor = $this->editor(['locale' => 'en']);

        $this->actingAs($editor)->get(route('contracts.create'))->assertOk()
            ->assertSee('name="value_vat_rate"', false)->assertSee('<option value="cost" selected>', false)->assertSee('Income: we are paid')
            ->assertSee('<option value="quarterly"', false);

        $this->post(route('contracts.store'), $this->validInput(['value_direction' => 'income', 'value_vat_rate' => '25,5 %', 'value_period' => 'quarterly']))->assertRedirect();
        $contract = Contract::query()->sole();
        $this->assertSame([ValueDirection::Income, '25.50', ValuePeriod::Quarterly], [$contract->value_direction, $contract->value_vat_rate, $contract->value_period]);
        $this->get(route('contracts.show', $contract))->assertOk()->assertSee('Income: we are paid · VAT 25.5%, not included in the value');

        // Without the fields a contract is a cost with the VAT not known; an update without them keeps them.
        $this->post(route('contracts.store'), $this->validInput(['title' => 'Plain']))->assertRedirect();
        $plain = Contract::query()->where('title', 'Plain')->sole();
        $this->assertSame([ValueDirection::Cost, null], [$plain->value_direction, $plain->value_vat_rate]);
        $this->put(route('contracts.update', $contract), $this->validInput(['value_vat_rate' => '25.5']))->assertRedirect();
        $this->assertSame(ValueDirection::Income, $contract->fresh()->value_direction);

        // Without a value there is no VAT rate.
        $this->put(route('contracts.update', $contract), $this->validInput(['value_amount' => '', 'value_vat_rate' => '24']))->assertRedirect();
        $this->assertNull($contract->fresh()->value_vat_rate);

        foreach (['101', '-1', '25.555', 'many'] as $rate) {
            $this->post(route('contracts.store'), $this->validInput(['value_vat_rate' => $rate]))->assertSessionHasErrors('value_vat_rate');
        }
        $this->post(route('contracts.store'), $this->validInput(['value_direction' => 'out']))->assertSessionHasErrors('value_direction');
        $this->assertSame(2, Contract::query()->count());
    }

    public function test_reminders_can_be_turned_off_for_one_contract(): void
    {
        $this->actingAs($this->editor())->post(route('contracts.store'), $this->validInput(['reminders' => 'none']))->assertRedirect();

        $this->assertSame('', Contract::query()->sole()->reminder_days);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $editor = $this->editor();
        $cases = [
            'title' => ['title' => ''],
            'end_date' => ['renewal_type' => 'fixed', 'end_date' => ''],
            'renewal_period_months' => ['renewal_period_months' => ''],
            'notice_unit' => ['notice_unit' => ''],
            'reminder_days' => ['reminders' => 'custom', 'reminder_days' => 'soon'],
            'notify_emails' => ['notify_emails' => 'ok@example.com, not-an-email'],
            'value_currency' => ['value_currency' => 'EURO'],
            'documents.0.location' => ['documents' => [['label' => 'Contract', 'location' => '']]],
        ];

        foreach ($cases as $field => $input) {
            $this->actingAs($editor)->post(route('contracts.store'), $this->validInput($input))->assertSessionHasErrors($field);
        }
        $this->actingAs($editor)->post(route('contracts.store'), $this->validInput(['end_date' => '2024-12-31']))->assertSessionHasErrors('end_date');
        $this->actingAs($editor)->post(route('contracts.store'), $this->validInput(['renewal_type' => 'indefinite']))
            ->assertSessionHasErrors(['end_date' => __('validation.custom.end_date_indefinite')]);

        $this->assertSame(0, Contract::query()->count());
    }

    public function test_updating_a_contract_recalculates_deadlines_and_replaces_documents(): void
    {
        $editor = $this->editor();
        $contract = Contract::factory()->automatic('2026-12-31')->create(['owner_id' => $editor->id]);
        $contract->documents()->create(['label' => 'Old', 'location' => '/old.pdf']);

        $this->actingAs($editor)->put(route('contracts.update', $contract), $this->validInput([
            'notice_period' => '6',
            'documents' => [['label' => 'New', 'location' => '/new.pdf']],
        ]))->assertRedirect(route('contracts.show', $contract));

        $contract->refresh();
        $this->assertSame('2026-06-30', $contract->notice_deadline->toDateString());
        $this->assertSame(['New'], $contract->documents->pluck('label')->all());
    }

    public function test_only_web_links_are_rendered_as_links(): void
    {
        $contract = Contract::factory()->create();
        $contract->documents()->createMany([
            ['label' => 'Script', 'location' => 'javascript:alert(1)'],
            ['label' => 'Share', 'location' => '\\\\server\\contracts\\lease.pdf'],
        ]);

        $response = $this->actingAs($this->viewer())->get(route('contracts.show', $contract))->assertOk();
        $response->assertDontSee('href="javascript:', false)->assertSee('javascript:alert(1)');
    }

    public function test_user_text_is_escaped(): void
    {
        $contract = Contract::factory()->create(['title' => '<script>alert("x")</script>', 'notes' => '<img src=x onerror=alert(1)>']);

        $this->actingAs($this->viewer())->get(route('contracts.show', $contract))->assertOk()
            ->assertDontSee('<script>alert("x")</script>', false)
            ->assertDontSee('<img src=x', false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_search_is_case_insensitive_also_for_finnish_letters(): void
    {
        $user = $this->viewer();
        Contract::factory()->create(['title' => 'Älykäs ÖLJYNTOIMITUS']);
        Contract::factory()->create(['title' => 'Cleaning']);
        Contract::factory()->create(['title' => '100% discount_deal']);

        $this->actingAs($user)->get(route('contracts.index', ['q' => 'äLYKÄS öljyn']))->assertSee('Älykäs ÖLJYNTOIMITUS');
        $this->actingAs($user)->get(route('contracts.index', ['q' => 'öljyn']))->assertSee('Älykäs ÖLJYNTOIMITUS')->assertDontSee('Cleaning');
        $this->actingAs($user)->get(route('contracts.index', ['q' => 'ÄLYKÄS']))->assertSee('Älykäs ÖLJYNTOIMITUS');
        // % and _ are matched literally, not as wildcards.
        $this->actingAs($user)->get(route('contracts.index', ['q' => '%']))->assertSee('100% discount_deal')->assertDontSee('Cleaning');
        $this->actingAs($user)->get(route('contracts.index', ['q' => 't_d']))->assertSee('100% discount_deal')->assertDontSee('Cleaning');
    }

    public function test_filters_limit_the_list(): void
    {
        $user = $this->viewer();
        $category = Category::factory()->create();
        Contract::factory()->create(['title' => 'In category', 'category_id' => $category->id]);
        Contract::factory()->fixedUntil('2026-04-01')->create(['title' => 'Ends soon']);
        Contract::factory()->fixedUntil('2027-12-01')->create(['title' => 'Ends later']);
        Contract::factory()->create(['title' => 'Mine', 'owner_id' => $user->id]);
        Contract::factory()->create(['title' => 'Archived one', 'archived_at' => now()]);

        $this->actingAs($user)->get(route('contracts.index', ['category' => $category->id]))
            ->assertSee('In category')->assertDontSee('Ends soon');
        $this->actingAs($user)->get(route('contracts.index', ['due' => 30]))
            ->assertSee('Ends soon')->assertDontSee('Ends later');
        $this->actingAs($user)->get(route('contracts.index', ['owner' => 'me']))
            ->assertSee('Mine')->assertDontSee('Ends soon');
        $this->actingAs($user)->get(route('contracts.index'))->assertDontSee('Archived one');
        $this->actingAs($user)->get(route('contracts.index', ['archived' => 1]))->assertSee('Archived one')->assertDontSee('Ends soon');
        // Unknown filter values are ignored instead of causing errors.
        $this->actingAs($user)->get(route('contracts.index', ['sort' => 'password', 'status' => 'x', 'due' => 'all', 'type' => 'x']))->assertOk();
    }

    public function test_viewers_cannot_change_contracts(): void
    {
        $viewer = $this->viewer();
        $contract = Contract::factory()->create();

        $this->actingAs($viewer)->get(route('contracts.create'))->assertForbidden();
        $this->actingAs($viewer)->post(route('contracts.store'), $this->validInput())->assertForbidden();
        $this->actingAs($viewer)->get(route('contracts.edit', $contract))->assertForbidden();
        $this->actingAs($viewer)->put(route('contracts.update', $contract), $this->validInput())->assertForbidden();
        $this->actingAs($viewer)->delete(route('contracts.destroy', $contract))->assertForbidden();
        $this->actingAs($viewer)->post(route('contracts.end', $contract))->assertForbidden();
        $this->assertSame(1, Contract::query()->count());
    }

    public function test_only_administrators_delete_contracts(): void
    {
        $contract = Contract::factory()->create();

        $this->actingAs($this->editor())->delete(route('contracts.destroy', $contract))->assertForbidden();
        $this->actingAs($this->admin())->delete(route('contracts.destroy', $contract))->assertRedirect(route('contracts.index'));
        $this->assertModelMissing($contract);
    }

    public function test_confidential_contracts_are_visible_only_to_admins_owner_and_creator(): void
    {
        $owner = $this->viewer();
        $creator = $this->editor();
        $other = $this->editor();
        $partner = Partner::factory()->create();
        $contract = Contract::factory()->confidential()->create(['title' => 'Secret deal', 'owner_id' => $owner->id, 'created_by' => $creator->id, 'partner_id' => $partner->id]);
        Contract::factory()->create(['title' => 'Public deal', 'partner_id' => $partner->id]);

        foreach ([$owner, $creator, $this->admin()] as $user) {
            $this->actingAs($user)->get(route('contracts.show', $contract))->assertOk();
            $this->actingAs($user)->get(route('contracts.index'))->assertSee('Secret deal');
        }

        $this->actingAs($other)->get(route('contracts.show', $contract))->assertForbidden();
        $this->actingAs($other)->get(route('contracts.edit', $contract))->assertForbidden();
        $this->actingAs($other)->get(route('contracts.index'))->assertDontSee('Secret deal')->assertSee('Public deal');
        $this->actingAs($other)->get(route('deadlines', ['range' => 365]))->assertDontSee('Secret deal');
        $this->actingAs($other)->get(route('dashboard'))->assertDontSee('Secret deal');
        $this->actingAs($other)->get(route('calendar', ['month' => $contract->next_deadline_on->format('Y-m')]))->assertDontSee('Secret deal');
        $this->actingAs($other)->get(route('partners.show', $partner))->assertDontSee('Secret deal')->assertSee('Public deal');
        $this->assertStringNotContainsString('Secret deal', $this->actingAs($other)->get(route('contracts.export'))->streamedContent());
        $this->actingAs($owner)->get(route('partners.show', $partner))->assertSee('Secret deal');
    }

    public function test_the_form_offers_a_few_empty_document_rows(): void
    {
        $editor = $this->editor();
        $html = $this->actingAs($editor)->get(route('contracts.create'))->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, '][location]"'));

        $contract = Contract::factory()->create();
        foreach (range(1, 4) as $n) {
            $contract->documents()->create(['label' => "Doc {$n}", 'location' => "/doc-{$n}.pdf"]);
        }
        $html = $this->actingAs($editor)->get(route('contracts.edit', $contract))->assertOk()->getContent();
        $this->assertSame(5, substr_count($html, '][location]"'));
    }

    public function test_new_contracts_can_be_started_from_a_partner(): void
    {
        $partner = Partner::factory()->create();

        $this->actingAs($this->editor())->get(route('contracts.create', ['partner' => $partner->id]))
            ->assertOk()
            ->assertSee('value="'.$partner->id.'" selected', false);
    }
}
