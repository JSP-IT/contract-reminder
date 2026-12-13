<?php

namespace Tests\Feature;

use App\Enums\RenewalType;
use App\Models\Category;
use App\Models\Contract;
use App\Models\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dashboard, deadline list, calendar and CSV export. */
class OverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    public function test_the_dashboard_shows_overdue_and_upcoming_deadlines(): void
    {
        Contract::factory()->automatic('2026-06-05', 12, 3)->create(['title' => 'Missed notice']); // Notice deadline 2026-03-05.
        Contract::factory()->fixedUntil('2026-03-20')->create(['title' => 'Ends soon']);
        Contract::factory()->fixedUntil('2026-09-01')->create(['title' => 'Ends much later']);
        Contract::factory()->automatic('2026-05-31', 12, 1)->create(['title' => 'Renews in May']);

        $response = $this->actingAs($this->viewer())->get(route('dashboard'))->assertOk();

        $response->assertSeeInOrder(['Missed notice', 'Ends soon']);
        $response->assertSee('Renews in May');
        $response->assertDontSee('Ends much later');
        $response->assertSee(__('enums.urgency.overdue'));
    }

    public function test_the_deadline_list_orders_by_date_and_filters_by_range_and_type(): void
    {
        Contract::factory()->fixedUntil('2026-05-01')->create(['title' => 'May expiry']);
        Contract::factory()->fixedUntil('2026-04-01')->create(['title' => 'April expiry']);
        Contract::factory()->fixedUntil('2026-12-01')->create(['title' => 'December expiry']);
        Contract::factory()->create(['title' => 'Review only', 'renewal_type' => RenewalType::Indefinite, 'end_date' => null, 'review_date' => '2026-03-25']);
        $user = $this->viewer();

        $this->actingAs($user)->get(route('deadlines'))->assertOk()
            ->assertSeeInOrder(['Review only', 'April expiry', 'May expiry'])
            ->assertDontSee('December expiry');
        $this->actingAs($user)->get(route('deadlines', ['range' => 365]))->assertSee('December expiry');
        $this->actingAs($user)->get(route('deadlines', ['type' => 'review']))->assertSee('Review only')->assertDontSee('April expiry');
    }

    public function test_the_calendar_shows_deadlines_and_projected_renewals(): void
    {
        Contract::factory()->automatic('2026-03-31', 12, 1)->create(['title' => 'Monthly check']);
        $user = $this->viewer();

        $march = $this->actingAs($user)->get(route('calendar'))->assertOk();
        $march->assertSee('Monthly check')->assertSee('datetime="2026-02-28"', false)->assertSee('datetime="2026-03-31"', false);

        // The next term's renewal is projected a year ahead.
        $this->actingAs($user)->get(route('calendar', ['month' => '2027-03']))->assertOk()->assertSee('Monthly check');
        $this->actingAs($user)->get(route('calendar', ['month' => '2026-07']))->assertOk()->assertDontSee('Monthly check');
    }

    public function test_invalid_calendar_months_fall_back_to_the_current_month(): void
    {
        $user = $this->viewer();

        foreach (['2026-13', 'abc', '99999-01', '1800-01'] as $month) {
            $this->actingAs($user)->get(route('calendar', ['month' => $month]))->assertOk();
        }
    }

    public function test_csv_export_uses_the_locale_and_neutralizes_formulas(): void
    {
        $partner = Partner::factory()->create(['name' => 'Ääkköset Oy']);
        $category = Category::factory()->create(['name' => '@SUM(A1)']);
        Contract::factory()->automatic('2026-12-31')->create([
            'title' => '=HYPERLINK("https://evil.example")', 'partner_id' => $partner->id, 'category_id' => $category->id,
            'value_amount' => '1250.50', 'value_currency' => 'EUR', 'value_direction' => 'income', 'value_vat_rate' => '25.5',
        ]);
        $user = $this->viewer(['locale' => 'fi']);

        $response = $this->actingAs($user)->get(route('contracts.export'));
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename=contracts-2026-03-10.csv', (string) $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $lines = array_values(array_filter(explode("\n", substr($csv, 3))));
        $this->assertCount(2, $lines);
        $this->assertStringStartsWith('Tunniste;Nimi;Viite;', $lines[0]);
        $row = str_getcsv($lines[1], ';', '"', '');
        $this->assertSame("'=HYPERLINK(\"https://evil.example\")", $row[1]);
        $this->assertSame('Ääkköset Oy', $row[3]);
        $this->assertSame("'@SUM(A1)", $row[4]);
        $this->assertSame('2026-09-30', $row[13]);
        $this->assertSame('1250,50', $row[16]);
        $this->assertSame(['Tulo: meille maksetaan', '25,50'], [$row[19], $row[20]]);

        $user->update(['locale' => 'en']);
        $english = $this->actingAs($user)->get(route('contracts.export'))->streamedContent();
        $this->assertStringContainsString('ID,Title,Reference,', $english);
        $this->assertStringContainsString('1250.50', $english);
    }

    public function test_csv_export_follows_the_list_filters(): void
    {
        Contract::factory()->create(['title' => 'Kept']);
        Contract::factory()->create(['title' => 'Filtered out']);

        $csv = $this->actingAs($this->viewer())->get(route('contracts.export', ['q' => 'kept']))->streamedContent();

        $this->assertStringContainsString('Kept', $csv);
        $this->assertStringNotContainsString('Filtered out', $csv);
    }
}
