<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\DeadlineType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $contract_id
 * @property int|null $user_id
 * @property string $recipient
 * @property DeadlineType $deadline_type
 * @property CarbonImmutable $deadline_on
 * @property int $offset_days
 * @property string $status
 * @property int $attempts
 * @property string|null $error
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 */
#[Fillable(['contract_id', 'user_id', 'recipient', 'deadline_type', 'deadline_on', 'offset_days', 'status', 'attempts', 'error', 'sent_at'])]
class ReminderDelivery extends Model
{
    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** Failed deliveries are retried on later runs up to this many attempts in total. */
    public const MAX_ATTEMPTS = 3;

    protected function casts(): array
    {
        return [
            'deadline_type' => DeadlineType::class,
            'deadline_on' => DateOnly::class,
            'sent_at' => 'immutable_datetime',
            'demo' => 'boolean',
        ];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
