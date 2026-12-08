<?php

namespace Tests\Feature;

use App\Demo\SuiteDemo;
use App\Enums\DeadlineType;
use App\Enums\RenewalType;
use App\Mail\DeadlineReminder;
use App\Models\Contract;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class ReminderCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(7, 0));
        $this->owner = User::factory()->create(['email' => 'owner@example.com', 'locale' => 'en']);
    }

    private function fixedEndingIn(int $days, array $attributes = []): Contract
    {
        return Contract::factory()->fixedUntil(today()->addDays($days)->toDateString())->create(array_merge(['owner_id' => $this->owner->id], $attributes));
    }

    public function test_a_due_reminder_is_sent_once(): void
    {
        Mail::fake();
        $contract = $this->fixedEndingIn(30);

        $this->artisan('reminders:send')->assertSuccessful();
        $this->artisan('reminders:send')->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(DeadlineReminder::class, fn (DeadlineReminder $mail) => $mail->hasTo('owner@example.com')
            && $mail->contract->is($contract) && $mail->daysLeft === 30);
        $delivery = ReminderDelivery::query()->sole();
        $this->assertSame(ReminderDelivery::SENT, $delivery->status);
        $this->assertSame(30, $delivery->offset_days);
        $this->assertSame(DeadlineType::Expiry, $delivery->deadline_type);
        $this->assertNotNull(Setting::current()->last_reminder_run_at);
    }

    public function test_nothing_is_sent_between_reminder_days(): void
    {
        Mail::fake();
        $this->fixedEndingIn(30);
        $start = now();
        $this->artisan('reminders:send');

        foreach ([29, 20, 15] as $daysLeft) {
            $this->travelTo($start->addDays(30 - $daysLeft));
            $this->artisan('reminders:send');
        }

        Mail::assertSentCount(1);
    }

    public function test_each_reminder_day_sends_its_own_reminder(): void
    {
        Mail::fake();
        $this->fixedEndingIn(30, ['reminder_days' => '30,7,1']);
        $start = now();

        foreach ([30, 7, 1, 0] as $daysLeft) {
            $this->travelTo($start->addDays(30 - $daysLeft));
            $this->artisan('reminders:send');
        }

        Mail::assertSentCount(3);
        $this->assertSame([1, 7, 30], ReminderDelivery::query()->orderBy('offset_days')->pluck('offset_days')->all());
    }

    public function test_after_a_gap_only_the_latest_reminder_is_sent(): void
    {
        // The scheduler did not run on days 30 and 14; on day 10 only the 14-day reminder is sent, not the 30-day one.
        Mail::fake();
        $this->fixedEndingIn(10);

        $this->artisan('reminders:send');

        Mail::assertSentCount(1);
        $this->assertSame(14, ReminderDelivery::query()->sole()->offset_days);
    }

    public function test_nothing_is_sent_after_the_deadline(): void
    {
        Mail::fake();
        $this->fixedEndingIn(-1);

        $this->artisan('reminders:send');

        Mail::assertNothingSent();
    }

    public function test_notice_reminders_use_the_notice_deadline(): void
    {
        Mail::fake();
        // Notice deadline 2026-04-09 (30 days from today) for a term ending 2026-07-09.
        Contract::factory()->automatic('2026-07-09', 12, 3)->create(['owner_id' => $this->owner->id]);

        $this->artisan('reminders:send');

        Mail::assertSent(DeadlineReminder::class, fn (DeadlineReminder $mail) => $mail->deadline->type->value === 'notice'
            && $mail->deadline->date->toDateString() === '2026-04-09');
        Mail::assertSentCount(1);
    }

    public function test_reminders_go_to_the_owner_and_the_additional_addresses_in_their_language(): void
    {
        Mail::fake();
        $this->owner->update(['locale' => 'fi']);
        $this->fixedEndingIn(7, ['notify_emails' => 'finance@example.com, OWNER@example.com']);

        $this->artisan('reminders:send');

        Mail::assertSentCount(2);
        Mail::assertSent(DeadlineReminder::class, fn (DeadlineReminder $mail) => $mail->hasTo('owner@example.com') && $mail->locale === 'fi');
        Mail::assertSent(DeadlineReminder::class, fn (DeadlineReminder $mail) => $mail->hasTo('finance@example.com'));
    }

    public function test_contracts_without_an_active_owner_go_to_the_administrators(): void
    {
        Mail::fake();
        User::factory()->admin()->create(['email' => 'admin@example.com']);
        User::factory()->admin()->create(['email' => 'quiet-admin@example.com', 'email_reminders' => false]);
        User::factory()->admin()->inactive()->create(['email' => 'former-admin@example.com']);
        $this->fixedEndingIn(7, ['owner_id' => null]);

        $this->artisan('reminders:send');

        Mail::assertSentCount(1);
        Mail::assertSent(DeadlineReminder::class, fn (DeadlineReminder $mail) => $mail->hasTo('admin@example.com'));
    }

    public function test_an_owner_who_turned_reminders_off_gets_none(): void
    {
        Mail::fake();
        User::factory()->admin()->create();
        $this->owner->update(['email_reminders' => false]);
        $this->fixedEndingIn(7);

        $this->artisan('reminders:send');

        Mail::assertNothingSent();
    }

    public function test_reminders_can_be_turned_off_per_contract_and_globally(): void
    {
        Mail::fake();
        $this->fixedEndingIn(7, ['reminder_days' => '']);
        $this->artisan('reminders:send');
        Mail::assertNothingSent();

        $this->fixedEndingIn(7);
        Setting::current()->update(['email_reminders_enabled' => false]);
        $this->artisan('reminders:send');
        Mail::assertNothingSent();
    }

    public function test_ended_and_archived_contracts_get_no_reminders(): void
    {
        Mail::fake();
        $this->fixedEndingIn(7, ['status' => 'ended']);
        $this->fixedEndingIn(7, ['archived_at' => now()]);

        $this->artisan('reminders:send');

        Mail::assertNothingSent();
    }

    public function test_a_dry_run_sends_and_records_nothing(): void
    {
        Mail::fake();
        $this->fixedEndingIn(7, ['title' => 'Dry contract']);

        $this->artisan('reminders:send', ['--dry-run' => true])
            ->expectsOutputToContain('Dry contract')
            ->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, ReminderDelivery::query()->count());
        $this->assertNull(Setting::current()->last_reminder_run_at);
    }

    public function test_failed_deliveries_are_retried_a_limited_number_of_times(): void
    {
        config(['mail.default' => 'array']);
        $failures = 0;
        Event::listen(MessageSending::class, function () use (&$failures) {
            $failures++;
            throw new RuntimeException('SMTP server unavailable');
        });
        $this->fixedEndingIn(7);

        $this->artisan('reminders:send')->assertFailed();
        $delivery = ReminderDelivery::query()->sole();
        $this->assertSame(ReminderDelivery::FAILED, $delivery->status);
        $this->assertStringContainsString('SMTP server unavailable', $delivery->error);

        $this->artisan('reminders:send')->assertFailed();
        $this->artisan('reminders:send')->assertFailed();
        $this->artisan('reminders:send')->assertSuccessful(); // Gives up after three attempts.

        $this->assertSame(3, $failures);
        $this->assertSame(3, $delivery->fresh()->attempts);
    }

    public function test_a_failed_delivery_is_sent_on_the_next_run(): void
    {
        config(['mail.default' => 'array']);
        $fail = true;
        Event::listen(MessageSending::class, function () use (&$fail) {
            if ($fail) {
                throw new RuntimeException('Temporary failure');
            }
        });
        $this->fixedEndingIn(7);

        $this->artisan('reminders:send')->assertFailed();
        $fail = false;
        $this->artisan('reminders:send')->assertSuccessful();
        $this->artisan('reminders:send')->assertSuccessful();

        $this->assertSame(1, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count());
        $this->assertSame(ReminderDelivery::SENT, ReminderDelivery::query()->sole()->status);
    }

    public function test_an_interrupted_delivery_is_retried_only_when_stale(): void
    {
        Mail::fake();
        $contract = $this->fixedEndingIn(7);
        $key = ['contract_id' => $contract->id, 'deadline_type' => 'expiry', 'deadline_on' => $contract->end_date->toDateString(), 'offset_days' => 7, 'recipient' => 'owner@example.com'];
        $delivery = ReminderDelivery::query()->create($key + ['status' => ReminderDelivery::SENDING]);

        $this->artisan('reminders:send');
        Mail::assertNothingSent();

        $this->travel(61)->minutes();
        $this->artisan('reminders:send');
        Mail::assertSentCount(1);
        $this->assertSame(ReminderDelivery::SENT, $delivery->fresh()->status);
    }

    public function test_the_suite_demo_data_never_sends_email(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create(['email' => 'admin@example.com', 'locale' => 'en']);
        app(SuiteDemo::class)->add($admin, 'Europe/Helsinki', 'en');
        $maija = User::query()->where('demo', true)->where('name', 'Maija Virtanen')->sole();
        // Demo contracts with a reminder due today, owned by the administrator and by a demo user, one of them with an
        // additional real address.
        $demo = Contract::query()->where('demo', true)->where('owner_id', $admin->id)->firstOrFail();
        $demoOfMaija = Contract::query()->where('demo', true)->where('owner_id', $maija->id)->firstOrFail();
        foreach ([$demo, $demoOfMaija] as $contract) {
            $contract->forceFill(['renewal_type' => RenewalType::Fixed, 'end_date' => today()->addDays(7), 'review_date' => null, 'notify_emails' => 'finance@example.com'])->save();
        }
        // A real contract that a demo user owns, with a demo address among its additional addresses.
        $real = $this->fixedEndingIn(7, ['owner_id' => $maija->id, 'notify_emails' => 'juha.nieminen@demo.invalid']);

        $this->artisan('reminders:send')->assertSuccessful();
        $this->artisan('reminders:send')->assertSuccessful();

        // Only the real contract's reminder, to the administrator instead of the demo user.
        Mail::assertSentCount(1);
        Mail::assertSent(DeadlineReminder::class, fn (DeadlineReminder $mail) => $mail->hasTo('admin@example.com') && $mail->contract->is($real));
        $this->assertSame([$real->id], ReminderDelivery::query()->where('demo', false)->pluck('contract_id')->all());
        // The contract page says so; the suite endpoints still show the demo data (see SuiteDemoTest).
        $this->actingAs($admin)->get(route('contracts.show', $demo))->assertOk()->assertSee('no recipients');
        $this->get(route('contracts.show', $real))->assertOk()->assertSee($admin->name)->assertDontSee('juha.nieminen@demo.invalid');
    }

    public function test_the_reminder_email_escapes_contract_text(): void
    {
        $contract = $this->fixedEndingIn(7, ['title' => '**Urgent** [click](https://evil.example) <b>x</b>']);
        $deadline = $contract->schedule()->deadlines[0];

        $html = (new DeadlineReminder($contract, $deadline, 7))->locale('en')->render();

        $this->assertStringNotContainsString('href="https://evil.example"', $html);
        $this->assertStringNotContainsString('<strong>Urgent</strong>', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringContainsString(route('contracts.show', $contract), $html);
    }

    public function test_the_subject_names_the_deadline_and_the_contract(): void
    {
        $contract = $this->fixedEndingIn(7, ['title' => 'Cleaning']);
        $deadline = $contract->schedule()->deadlines[0];

        Mail::to('en@example.com')->locale('en')->send(new DeadlineReminder($contract, $deadline, 7));
        Mail::to('fi@example.com')->locale('fi')->send(new DeadlineReminder($contract, $deadline, 7));

        $subjects = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
            ->map(fn ($message) => $message->getOriginalMessage()->getSubject())->all();
        $this->assertSame(['Expires in 7 days: Cleaning', 'Päättyy 7 päivän päästä: Cleaning'], $subjects);
    }

    public function test_the_scheduler_runs_the_command_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('reminders:send')->assertSuccessful();
    }
}
