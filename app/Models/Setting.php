<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Deadlines\ReminderPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Application-wide settings, stored in a single row.
 *
 * @property int $id
 * @property string|null $organization_name
 * @property string $default_reminder_days
 * @property bool $email_reminders_enabled
 * @property CarbonImmutable|null $last_reminder_run_at
 * @property CarbonImmutable|null $isolated_until The last day the reminders ran in isolated mode (see App\Reminders\ReminderSender).
 * @property bool $demo The suite demo filled the empty organisation name (see App\Demo\SuiteDemo).
 * @property string|null $suite_import_id The `exportId` of the last suite import (see App\Transfer\SuiteImport).
 * @property CarbonImmutable|null $suite_imported_at
 */
#[Fillable(['organization_name', 'default_reminder_days', 'email_reminders_enabled'])]
class Setting extends Model
{
    public const DEFAULT_REMINDER_DAYS = '90,30,14,7,1';

    protected function casts(): array
    {
        return ['email_reminders_enabled' => 'boolean', 'last_reminder_run_at' => 'immutable_datetime', 'suite_imported_at' => 'immutable_datetime', 'isolated_until' => DateOnly::class, 'demo' => 'boolean'];
    }

    public static function current(): self
    {
        return self::query()->find(1) ?? self::query()->forceCreate([
            'id' => 1,
            'default_reminder_days' => self::DEFAULT_REMINDER_DAYS,
            'email_reminders_enabled' => true,
        ]);
    }

    /** @return list<int> */
    public function reminderOffsets(): array
    {
        return ReminderPlanner::parse($this->default_reminder_days) ?? ReminderPlanner::parse(self::DEFAULT_REMINDER_DAYS) ?? [];
    }
}
