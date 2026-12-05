<?php

namespace Tests\Unit;

use App\Deadlines\ReminderPlanner;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ReminderPlannerTest extends TestCase
{
    /** @return iterable<string, array{int, int|null}> */
    public static function days(): iterable
    {
        yield 'before the first reminder' => [91, null];
        yield 'on the first reminder day' => [90, 90];
        yield 'between reminders, the last due one' => [45, 90];
        yield 'on the second reminder day' => [30, 30];
        yield 'one day before' => [1, 1];
        yield 'on the deadline, without a same-day reminder' => [0, 1];
        yield 'after the deadline' => [-1, null];
    }

    #[Test]
    #[DataProvider('days')]
    public function the_due_reminder_is_the_latest_one_reached(int $daysLeft, ?int $expected): void
    {
        $today = CarbonImmutable::parse('2026-01-20');
        $this->assertSame($expected, (new ReminderPlanner)->dueOffset($today->addDays($daysLeft), [90, 30, 7, 1], $today));
    }

    #[Test]
    public function a_same_day_reminder_is_due_on_the_deadline(): void
    {
        $today = CarbonImmutable::parse('2026-01-20');
        $this->assertSame(0, (new ReminderPlanner)->dueOffset($today, [7, 0], $today));
    }

    #[Test]
    public function after_a_gap_only_the_most_recent_reminder_is_due(): void
    {
        // The scheduler did not run between 60 and 5 days before the deadline: only the 7-day reminder is due,
        // not the 30-day one as well.
        $deadline = CarbonImmutable::parse('2026-03-31');
        $this->assertSame(7, (new ReminderPlanner)->dueOffset($deadline, [30, 7], $deadline->subDays(5)));
    }

    #[Test]
    public function a_contract_added_shortly_before_its_deadline_gets_one_reminder_immediately(): void
    {
        $deadline = CarbonImmutable::parse('2026-03-31');
        $this->assertSame(30, (new ReminderPlanner)->dueOffset($deadline, [90, 30, 7], $deadline->subDays(10)));
    }

    #[Test]
    public function the_time_of_day_does_not_matter(): void
    {
        $this->assertSame(7, (new ReminderPlanner)->dueOffset(CarbonImmutable::parse('2026-03-31'), [7], CarbonImmutable::parse('2026-03-24 23:30')));
    }

    #[Test]
    public function offsets_are_cleaned_and_parsed(): void
    {
        $this->assertSame([90, 30, 7, 0], ReminderPlanner::normalize([7, '30', 90, 30, 0, -1, 400, 'x', 2.5]));
        $this->assertSame([90, 30, 7], ReminderPlanner::parse('90, 30;7 7'));
        $this->assertSame([], ReminderPlanner::parse(''));
        $this->assertNull(ReminderPlanner::parse('30, abc'));
        $this->assertNull(ReminderPlanner::parse('400'));
        $this->assertNull(ReminderPlanner::parse('-5'));
    }

    #[Test]
    public function no_offsets_means_no_reminders(): void
    {
        $today = CarbonImmutable::parse('2026-01-20');
        $this->assertNull((new ReminderPlanner)->dueOffset($today->addDays(3), [], $today));
    }
}
