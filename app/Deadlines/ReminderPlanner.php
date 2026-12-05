<?php

namespace App\Deadlines;

use Carbon\CarbonImmutable;

/**
 * Decides which reminder is due for a deadline. Reminders are configured as days before the deadline, for example
 * [90, 30, 14, 7, 1]. On any day, at most one reminder is due per deadline: the one with the fewest days whose reminder
 * date has been reached. If the scheduler did not run for a while, only the most recent reminder is sent, not every
 * missed one. Nothing is sent after the deadline has passed.
 */
final class ReminderPlanner
{
    public const MAX_DAYS = 365;

    /**
     * @param  list<int>  $offsets  Days before the deadline.
     * @return int|null The offset of the reminder that is due, or null when none is.
     */
    public function dueOffset(CarbonImmutable $deadline, array $offsets, CarbonImmutable $today): ?int
    {
        $daysLeft = (int) $today->startOfDay()->diffInDays($deadline->startOfDay(), false);
        if ($daysLeft < 0) {
            return null;
        }

        $due = array_filter(self::normalize($offsets), fn (int $offset) => $offset >= $daysLeft);

        return $due === [] ? null : min($due);
    }

    /**
     * Unique offsets between 0 and MAX_DAYS, largest first.
     *
     * @param  array<int|string>  $offsets
     * @return list<int>
     */
    public static function normalize(array $offsets): array
    {
        $clean = [];
        foreach ($offsets as $offset) {
            if (is_numeric($offset) && (int) $offset == $offset && $offset >= 0 && $offset <= self::MAX_DAYS) {
                $clean[(int) $offset] = (int) $offset;
            }
        }
        rsort($clean);

        return array_values($clean);
    }

    /**
     * Parses a list such as "90, 30, 7" into offsets. Returns null when any entry is invalid.
     *
     * @return list<int>|null
     */
    public static function parse(?string $text): ?array
    {
        $parts = array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $text) ?: []), fn (string $p) => $p !== '');
        foreach ($parts as $part) {
            if (! ctype_digit($part) || (int) $part > self::MAX_DAYS) {
                return null;
            }
        }

        return self::normalize(array_map('intval', $parts));
    }
}
