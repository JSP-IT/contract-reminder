<?php

namespace App\Reminders;

/** What a reminder run did. */
final class ReminderResult
{
    public int $contracts = 0;

    public int $sent = 0;

    public int $failed = 0;

    /** Reminders that were due but had already been delivered. */
    public int $alreadySent = 0;

    /** @var list<array{contract: string, deadline: string, date: string, offset: int, recipient: string, status: string}> */
    public array $log = [];
}
