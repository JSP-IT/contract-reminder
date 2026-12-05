<?php

namespace App\Enums;

enum ValuePeriod: string
{
    case OneTime = 'one_time';
    case Monthly = 'monthly';
    case Annual = 'annual';

    public function label(): string
    {
        return __('enums.value_period.'.$this->value);
    }
}
