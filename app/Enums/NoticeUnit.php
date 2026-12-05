<?php

namespace App\Enums;

enum NoticeUnit: string
{
    case Days = 'days';
    case Weeks = 'weeks';
    case Months = 'months';

    public function label(int $count): string
    {
        return trans_choice('enums.notice_unit.'.$this->value, $count, ['count' => $count]);
    }
}
