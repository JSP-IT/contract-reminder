<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/** How close a deadline is. Shown with a colour, an icon and a text label. */
enum Urgency: string
{
    case Overdue = 'overdue';
    case Today = 'today';
    case Soon = 'soon';
    case Upcoming = 'upcoming';
    case Later = 'later';

    public const SOON_DAYS = 14;

    public const UPCOMING_DAYS = 30;

    public static function for(CarbonImmutable $deadline, CarbonImmutable $today): self
    {
        $days = (int) $today->startOfDay()->diffInDays($deadline->startOfDay(), false);

        return match (true) {
            $days < 0 => self::Overdue,
            $days === 0 => self::Today,
            $days <= self::SOON_DAYS => self::Soon,
            $days <= self::UPCOMING_DAYS => self::Upcoming,
            default => self::Later,
        };
    }

    public function label(): string
    {
        return __('enums.urgency.'.$this->value);
    }

    /** Text symbol shown next to the colour so that the urgency does not depend on colour alone. */
    public function symbol(): string
    {
        return match ($this) {
            self::Overdue => '!',
            self::Today => '●',
            self::Soon => '▲',
            self::Upcoming => '◆',
            self::Later => '○',
        };
    }
}
