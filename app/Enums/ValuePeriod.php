<?php

namespace App\Enums;

enum ValuePeriod: string
{
    case OneTime = 'one_time';
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Annual = 'annual';

    public function label(): string
    {
        return __('enums.value_period.'.$this->value);
    }

    /** The months between two payments, or null for a one-time value. */
    public function months(): ?int
    {
        return match ($this) {
            self::OneTime => null,
            self::Monthly => 1,
            self::Quarterly => 3,
            self::Annual => 12,
        };
    }
}
