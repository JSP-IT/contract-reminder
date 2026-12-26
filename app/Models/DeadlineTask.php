<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\DeadlineType;
use App\Support\SuiteApps;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contract's deadline sent as a task to another app of JSP-IT Business Suite (see App\Tasks\SuiteTasks): one per
 * deadline and app. The task's title, address and status are what that app told; they are shown as plain text, and
 * the address only when it is an http or https address.
 *
 * @property int $id
 * @property int $contract_id
 * @property DeadlineType $deadline_type
 * @property CarbonImmutable $deadline_on
 * @property string $app
 * @property string $app_name
 * @property string $task_id
 * @property string $task_title
 * @property string|null $task_url
 * @property string|null $task_status open, done or cancelled; null until the app has told it.
 * @property CarbonImmutable|null $task_done_at
 * @property CarbonImmutable|null $status_checked_at
 * @property bool $done_applied
 * @property int|null $sent_by
 * @property CarbonImmutable $sent_at
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 * @property-read Contract $contract
 * @property-read User|null $sender
 */
class DeadlineTask extends Model
{
    public const OPEN = 'open';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::OPEN, self::DONE, self::CANCELLED];

    protected $table = 'contract_deadline_tasks';

    protected function casts(): array
    {
        return [
            'deadline_type' => DeadlineType::class,
            'deadline_on' => DateOnly::class,
            'task_done_at' => 'immutable_datetime',
            'status_checked_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'done_applied' => 'boolean',
            'demo' => 'boolean',
        ];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** The app's name in the language of the page. */
    public function appName(): string
    {
        return SuiteApps::name($this->app, $this->app_name);
    }

    /** The deadline's key, as in the address of the "Send as a task" form: `<type>:<YYYY-MM-DD>`. */
    public function deadlineKey(): string
    {
        return $this->deadline_type->value.':'.$this->deadline_on->toDateString();
    }

    /** The task will not change any more: it is done or cancelled. */
    public function isFinished(): bool
    {
        return in_array($this->task_status, [self::DONE, self::CANCELLED], true);
    }
}
