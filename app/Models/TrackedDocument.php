<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Support\SuiteApps;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document that a contract requires, added to another app of JSP-IT Business Suite that tracks its expiry (see
 * App\Documents\SuiteDocuments), normally Document Expiry Tracker. The title, address, expiry date and status are what
 * that app told; they are shown as plain text, and the address only when it is an http or https address.
 *
 * @property int $id
 * @property int $contract_id
 * @property string $app
 * @property string $document_id
 * @property string $title
 * @property string|null $url
 * @property string|null $status valid, expiring, expired, no_expiry or archived; null until the app has told it.
 * @property CarbonImmutable|null $expiry_on
 * @property CarbonImmutable|null $renewed_on
 * @property CarbonImmutable|null $status_checked_at
 * @property string|null $idempotency_key
 * @property int|null $added_by
 * @property CarbonImmutable $added_at
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 * @property-read Contract $contract
 * @property-read User|null $adder
 */
class TrackedDocument extends Model
{
    public const VALID = 'valid';

    public const EXPIRING = 'expiring';

    public const EXPIRED = 'expired';

    public const NO_EXPIRY = 'no_expiry';

    public const ARCHIVED = 'archived';

    public const STATUSES = [self::VALID, self::EXPIRING, self::EXPIRED, self::NO_EXPIRY, self::ARCHIVED];

    protected $table = 'contract_tracked_documents';

    protected function casts(): array
    {
        return [
            'expiry_on' => DateOnly::class,
            'renewed_on' => DateOnly::class,
            'status_checked_at' => 'immutable_datetime',
            'added_at' => 'immutable_datetime',
            'demo' => 'boolean',
        ];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return BelongsTo<User, $this> */
    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** The name of the app that tracks the document. */
    public function appName(): string
    {
        return SuiteApps::name($this->app);
    }

    /**
     * The status to show on the day: as the app last told it, except that a document whose expiry date has passed since
     * is expired, whether or not the app was asked again.
     */
    public function statusOn(CarbonImmutable $today): ?string
    {
        if (in_array($this->status, [self::VALID, self::EXPIRING], true) && $this->expiry_on !== null && $this->expiry_on->toDateString() < $today->toDateString()) {
            return self::EXPIRED;
        }

        return $this->status;
    }
}
