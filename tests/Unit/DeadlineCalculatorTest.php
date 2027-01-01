<?php

namespace Tests\Unit;

use App\Deadlines\ContractTerms;
use App\Deadlines\Deadline;
use App\Deadlines\DeadlineCalculator;
use App\Enums\ContractStatus;
use App\Enums\DeadlineType;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Enums\Urgency;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class DeadlineCalculatorTest extends TestCase
{
    private DeadlineCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calc = new DeadlineCalculator;
    }

    private static function d(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    private static function automatic(string $start, string $end, int $months, ?int $notice = 3, NoticeUnit $unit = NoticeUnit::Months, ContractStatus $status = ContractStatus::Active, ?string $noticeGivenOn = null): ContractTerms
    {
        return new ContractTerms(self::d($start), self::d($end), RenewalType::Automatic, $months, $notice, $unit, $status, $noticeGivenOn ? self::d($noticeGivenOn) : null);
    }

    /** @param list<Deadline> $deadlines */
    private static function summary(array $deadlines): array
    {
        return array_map(fn (Deadline $d) => $d->type->value.' '.$d->date->toDateString(), $deadlines);
    }

    // ---- Fixed-term contracts -------------------------------------------------------------------------------------

    #[Test]
    public function a_fixed_term_contract_has_its_end_date_as_the_only_deadline(): void
    {
        $terms = new ContractTerms(self::d('2026-01-01'), self::d('2026-12-31'), RenewalType::Fixed);
        $s = $this->calc->schedule($terms, self::d('2026-06-15'));

        $this->assertSame(['expiry 2026-12-31'], self::summary($s->deadlines));
        $this->assertEquals(self::d('2026-12-31'), $s->endsOn);
        $this->assertNull($s->renewsOn);
        $this->assertNull($s->noticeDeadline);
    }

    #[Test]
    public function an_expired_fixed_term_contract_stays_overdue_until_it_is_marked_as_ended(): void
    {
        $terms = new ContractTerms(self::d('2025-01-01'), self::d('2025-12-31'), RenewalType::Fixed);
        $next = $this->calc->schedule($terms, self::d('2026-01-10'))->next();

        $this->assertSame(DeadlineType::Expiry, $next->type);
        $this->assertSame(Urgency::Overdue, $next->urgency(self::d('2026-01-10')));
        $this->assertSame(-10, $next->daysFrom(self::d('2026-01-10')));

        $ended = new ContractTerms(self::d('2025-01-01'), self::d('2025-12-31'), RenewalType::Fixed, status: ContractStatus::Ended);
        $this->assertSame([], $this->calc->schedule($ended, self::d('2026-01-10'))->deadlines);
    }

    // ---- Automatic renewal --------------------------------------------------------------------------------------

    #[Test]
    public function an_automatically_renewing_contract_has_a_notice_deadline_and_a_renewal_date(): void
    {
        $s = $this->calc->schedule(self::automatic('2025-01-01', '2026-12-31', 12), self::d('2026-03-01'));

        $this->assertEquals(self::d('2025-01-01'), $s->termStart);
        $this->assertEquals(self::d('2026-12-31'), $s->termEnd);
        $this->assertEquals(self::d('2026-09-30'), $s->noticeDeadline); // 31.12. − 3 months, clamped to 30.9.
        $this->assertEquals(self::d('2027-01-01'), $s->renewsOn);
        $this->assertNull($s->endsOn);
        $this->assertSame(['notice 2026-09-30', 'renewal 2027-01-01'], self::summary($s->deadlines));
    }

    #[Test]
    public function the_term_rolls_forward_the_day_after_it_ends(): void
    {
        $terms = self::automatic('2025-01-01', '2025-12-31', 12, 1);

        $onLastDay = $this->calc->schedule($terms, self::d('2025-12-31'));
        $this->assertEquals(self::d('2025-12-31'), $onLastDay->termEnd);

        $nextDay = $this->calc->schedule($terms, self::d('2026-01-01'));
        $this->assertEquals(self::d('2026-01-01'), $nextDay->termStart);
        $this->assertEquals(self::d('2026-12-31'), $nextDay->termEnd);
        $this->assertEquals(self::d('2026-11-30'), $nextDay->noticeDeadline);
    }

    #[Test]
    public function many_terms_later_the_current_term_is_found(): void
    {
        $s = $this->calc->schedule(self::automatic('2019-04-01', '2020-03-31', 12, 2), self::d('2026-07-15'));

        $this->assertEquals(self::d('2026-04-01'), $s->termStart);
        $this->assertEquals(self::d('2027-03-31'), $s->termEnd);
        $this->assertEquals(self::d('2027-01-31'), $s->noticeDeadline);
    }

    /** @return iterable<string, array{string, int, string, string}> */
    public static function monthEnds(): iterable
    {
        yield 'January end, monthly, into February' => ['2026-01-31', 1, '2026-02-10', '2026-02-28'];
        yield 'January end, monthly, into March' => ['2026-01-31', 1, '2026-03-05', '2026-03-31'];
        yield 'leap year February' => ['2027-01-31', 1, '2028-02-05', '2028-02-29'];
        yield 'quarterly from 30 November' => ['2026-11-30', 3, '2026-12-01', '2027-02-28'];
        yield 'annual from leap day' => ['2028-02-29', 12, '2028-03-01', '2029-02-28'];
        yield 'annual from leap day, two terms later' => ['2028-02-29', 12, '2029-03-01', '2030-02-28'];
        yield 'mid-month' => ['2026-03-15', 6, '2026-03-16', '2026-09-15'];
    }

    #[Test]
    #[DataProvider('monthEnds')]
    public function renewal_terms_never_overflow_into_the_next_month(string $end, int $months, string $today, string $expectedTermEnd): void
    {
        $s = $this->calc->schedule(self::automatic('2025-01-01', $end, $months, null), self::d($today));
        $this->assertSame($expectedTermEnd, $s->termEnd?->toDateString());
    }

    /** @return iterable<string, array{string, int, NoticeUnit, string}> */
    public static function noticePeriods(): iterable
    {
        yield '1 month before 31 May' => ['2026-05-31', 1, NoticeUnit::Months, '2026-04-30'];
        yield '3 months before 31 May' => ['2026-05-31', 3, NoticeUnit::Months, '2026-02-28'];
        yield '3 months before 31 May in a leap year' => ['2028-05-31', 3, NoticeUnit::Months, '2028-02-29'];
        yield '6 months before 30 June' => ['2026-06-30', 6, NoticeUnit::Months, '2025-12-30'];
        yield '30 days before 31 March' => ['2026-03-31', 30, NoticeUnit::Days, '2026-03-01'];
        yield '30 days before 31 March in a leap year' => ['2028-03-31', 30, NoticeUnit::Days, '2028-03-01'];
        yield '2 weeks across a year' => ['2027-01-05', 2, NoticeUnit::Weeks, '2026-12-22'];
    }

    #[Test]
    #[DataProvider('noticePeriods')]
    public function the_notice_deadline_is_the_term_end_minus_the_notice_period(string $end, int $period, NoticeUnit $unit, string $expected): void
    {
        $s = $this->calc->schedule(self::automatic('2025-01-01', $end, 12, $period, $unit), self::d('2025-06-01'));
        $this->assertSame($expected, $s->noticeDeadline?->toDateString());
    }

    #[Test]
    public function a_missed_notice_deadline_is_overdue_until_the_contract_renews(): void
    {
        $terms = self::automatic('2026-01-01', '2026-12-31', 12, 3);

        $onDeadline = $this->calc->schedule($terms, self::d('2026-09-30'))->next();
        $this->assertSame(Urgency::Today, $onDeadline->urgency(self::d('2026-09-30')));

        $missed = $this->calc->schedule($terms, self::d('2026-10-01'))->next();
        $this->assertSame(DeadlineType::Notice, $missed->type);
        $this->assertSame(Urgency::Overdue, $missed->urgency(self::d('2026-10-01')));

        $renewed = $this->calc->schedule($terms, self::d('2027-01-01'));
        $this->assertSame(['notice 2027-09-30', 'renewal 2028-01-01'], self::summary($renewed->deadlines));
    }

    #[Test]
    public function without_a_notice_period_only_the_renewal_date_is_shown(): void
    {
        $s = $this->calc->schedule(self::automatic('2026-01-01', '2026-06-30', 1, null), self::d('2026-02-01'));
        $this->assertSame(['renewal 2026-07-01'], self::summary($s->deadlines));
    }

    #[Test]
    public function notice_given_in_time_ends_the_contract_at_the_end_of_the_current_term(): void
    {
        $terms = self::automatic('2026-01-01', '2026-12-31', 12, 3, status: ContractStatus::NoticeGiven, noticeGivenOn: '2026-09-30');
        $s = $this->calc->schedule($terms, self::d('2026-10-15'));

        $this->assertSame(['expiry 2026-12-31'], self::summary($s->deadlines));
        $this->assertEquals(self::d('2026-12-31'), $s->endsOn);
        $this->assertNull($s->renewsOn);
    }

    #[Test]
    public function late_notice_ends_the_contract_at_the_end_of_the_following_term(): void
    {
        $terms = self::automatic('2026-01-01', '2026-12-31', 12, 3, status: ContractStatus::NoticeGiven, noticeGivenOn: '2026-10-01');
        $s = $this->calc->schedule($terms, self::d('2026-10-15'));

        $this->assertSame(['expiry 2027-12-31'], self::summary($s->deadlines));
        $this->assertEquals(self::d('2027-01-01'), $s->termStart);
    }

    #[Test]
    public function an_ended_automatic_contract_has_no_deadlines(): void
    {
        $terms = self::automatic('2026-01-01', '2026-12-31', 12, 3, status: ContractStatus::Ended);
        $this->assertSame([], $this->calc->schedule($terms, self::d('2026-06-01'))->deadlines);
        $this->assertSame([], $this->calc->between($terms, self::d('2026-01-01'), self::d('2027-12-31')));
    }

    // ---- Manual renewal and indefinite contracts ------------------------------------------------------------------

    #[Test]
    public function a_manually_renewed_contract_has_a_decision_deadline_before_it_expires(): void
    {
        $terms = new ContractTerms(self::d('2025-07-01'), self::d('2026-06-30'), RenewalType::Manual, null, 60, NoticeUnit::Days);
        $s = $this->calc->schedule($terms, self::d('2026-01-01'));

        $this->assertSame(['decision 2026-05-01', 'expiry 2026-06-30'], self::summary($s->deadlines));
        $this->assertEquals(self::d('2026-06-30'), $s->endsOn);

        $decided = new ContractTerms(self::d('2025-07-01'), self::d('2026-06-30'), RenewalType::Manual, null, 60, NoticeUnit::Days, ContractStatus::NoticeGiven, self::d('2026-04-01'));
        $this->assertSame(['expiry 2026-06-30'], self::summary($this->calc->schedule($decided, self::d('2026-04-02'))->deadlines));
    }

    #[Test]
    public function an_indefinite_contract_has_no_deadline_until_notice_is_given(): void
    {
        $terms = new ContractTerms(self::d('2024-03-01'), null, RenewalType::Indefinite, null, 1, NoticeUnit::Months);
        $s = $this->calc->schedule($terms, self::d('2026-01-15'));
        $this->assertSame([], $s->deadlines);
        $this->assertNull($s->termEnd);

        $terminated = new ContractTerms(self::d('2024-03-01'), null, RenewalType::Indefinite, null, 1, NoticeUnit::Months, ContractStatus::NoticeGiven, self::d('2026-01-31'));
        $ends = $this->calc->schedule($terminated, self::d('2026-02-01'));
        $this->assertSame(['expiry 2026-02-28'], self::summary($ends->deadlines));
    }

    /** All start on 17 March 2026, and notice is given a week earlier. */
    #[Test]
    public function notice_before_the_start_follows_the_same_rules(): void
    {
        $today = self::d('2026-03-10');
        $automatic = fn (string $end, int $months, int $notice) => self::summary($this->calc->schedule(
            self::automatic('2026-03-17', $end, $months, $notice, status: ContractStatus::NoticeGiven, noticeGivenOn: '2026-03-10'), $today,
        )->deadlines);
        $this->assertSame(['expiry 2027-03-16'], $automatic('2027-03-16', 12, 3));
        // Terms of a month and a notice of three: the deadlines of the terms that end on 16 April and 16 May were on
        // 16 January and 16 February, so the term that ends on 16 June, with its deadline on 16 March, is the last.
        $this->assertSame(['expiry 2026-06-16'], $automatic('2026-04-16', 1, 3));

        $manual = new ContractTerms(self::d('2026-03-17'), self::d('2027-03-16'), RenewalType::Manual, null, 1, NoticeUnit::Months, ContractStatus::NoticeGiven, $today);
        $this->assertSame(['expiry 2027-03-16'], self::summary($this->calc->schedule($manual, $today)->deadlines));

        $indefinite = fn (int $notice, NoticeUnit $unit) => self::summary($this->calc->schedule(
            new ContractTerms(self::d('2026-03-17'), null, RenewalType::Indefinite, null, $notice, $unit, ContractStatus::NoticeGiven, $today), $today,
        )->deadlines);
        $this->assertSame(['expiry 2026-04-10'], $indefinite(1, NoticeUnit::Months));
        // The notice period passes before the start: the contract never comes into force.
        $this->assertSame(['expiry 2026-03-13'], $indefinite(3, NoticeUnit::Days));
    }

    #[Test]
    public function a_review_date_is_listed_in_date_order(): void
    {
        $terms = new ContractTerms(self::d('2026-01-01'), self::d('2026-12-31'), RenewalType::Automatic, 12, 3, NoticeUnit::Months, reviewDate: self::d('2026-08-15'));
        $s = $this->calc->schedule($terms, self::d('2026-02-01'));

        $this->assertSame(['review 2026-08-15', 'notice 2026-09-30', 'renewal 2027-01-01'], self::summary($s->deadlines));
        $this->assertSame(DeadlineType::Review, $s->next()->type);
    }

    #[Test]
    public function deadlines_on_the_same_day_are_ordered_by_importance(): void
    {
        $terms = new ContractTerms(self::d('2026-01-01'), self::d('2026-12-31'), RenewalType::Fixed, reviewDate: self::d('2026-12-31'));
        $this->assertSame(['expiry 2026-12-31', 'review 2026-12-31'], self::summary($this->calc->schedule($terms, self::d('2026-02-01'))->deadlines));
    }

    // ---- Calendar projection ---------------------------------------------------------------------------------------

    #[Test]
    public function the_calendar_shows_the_deadlines_of_every_renewal_term_in_range(): void
    {
        $terms = self::automatic('2025-01-01', '2025-01-31', 1, 14, NoticeUnit::Days);
        $deadlines = $this->calc->between($terms, self::d('2026-02-01'), self::d('2026-04-30'));

        // The term ending 31 January renews on 1 February, the first day of the range.
        $this->assertSame([
            'renewal 2026-02-01',
            'notice 2026-02-14', 'renewal 2026-03-01',
            'notice 2026-03-17', 'renewal 2026-04-01',
            'notice 2026-04-16',
        ], self::summary($deadlines));
    }

    #[Test]
    public function the_calendar_stops_at_the_end_of_a_terminated_contract(): void
    {
        $terms = self::automatic('2025-01-01', '2025-01-31', 1, 14, NoticeUnit::Days, ContractStatus::NoticeGiven, '2026-02-10');
        $deadlines = $this->calc->between($terms, self::d('2026-01-01'), self::d('2026-12-31'));

        $this->assertSame(['renewal 2026-01-01', 'notice 2026-01-17', 'renewal 2026-02-01', 'expiry 2026-02-28'], self::summary($deadlines));
    }

    #[Test]
    public function the_calendar_shows_fixed_and_review_deadlines_in_range_only(): void
    {
        $terms = new ContractTerms(self::d('2026-01-01'), self::d('2026-06-30'), RenewalType::Fixed, reviewDate: self::d('2026-03-01'));
        $this->assertSame(['review 2026-03-01'], self::summary($this->calc->between($terms, self::d('2026-03-01'), self::d('2026-03-31'))));
        $this->assertSame(['expiry 2026-06-30'], self::summary($this->calc->between($terms, self::d('2026-06-01'), self::d('2026-06-30'))));
    }

    // ---- Urgency ---------------------------------------------------------------------------------------------------

    /** @return iterable<string, array{int, Urgency}> */
    public static function urgencies(): iterable
    {
        yield 'yesterday' => [-1, Urgency::Overdue];
        yield 'today' => [0, Urgency::Today];
        yield 'tomorrow' => [1, Urgency::Soon];
        yield '14 days' => [14, Urgency::Soon];
        yield '15 days' => [15, Urgency::Upcoming];
        yield '30 days' => [30, Urgency::Upcoming];
        yield '31 days' => [31, Urgency::Later];
    }

    #[Test]
    #[DataProvider('urgencies')]
    public function urgency_depends_on_the_days_left(int $days, Urgency $expected): void
    {
        $today = self::d('2026-02-27');
        $this->assertSame($expected, Urgency::for($today->addDays($days), $today));
    }

    #[Test]
    public function urgency_ignores_the_time_of_day(): void
    {
        $this->assertSame(Urgency::Today, Urgency::for(self::d('2026-03-01'), CarbonImmutable::parse('2026-03-01 23:59:59')));
        $this->assertSame(Urgency::Soon, Urgency::for(self::d('2026-03-02'), CarbonImmutable::parse('2026-03-01 23:59:59')));
    }
}
