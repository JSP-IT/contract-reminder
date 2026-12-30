<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Deadlines\ContractSchedule;
use App\Deadlines\ContractTerms;
use App\Deadlines\DeadlineCalculator;
use App\Deadlines\ReminderPlanner;
use App\Enums\ContractStatus;
use App\Enums\DeadlineType;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Enums\ValueDirection;
use App\Enums\ValuePeriod;
use App\Support\Search;
use App\Support\SuiteApps;
use Carbon\CarbonImmutable;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $title
 * @property string|null $reference
 * @property int|null $partner_id
 * @property int|null $category_id
 * @property int|null $owner_id
 * @property ContractStatus $status
 * @property RenewalType $renewal_type
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property int|null $renewal_period_months
 * @property int|null $notice_period
 * @property NoticeUnit|null $notice_unit
 * @property CarbonImmutable|null $notice_given_on
 * @property CarbonImmutable|null $review_date
 * @property string|null $reminder_days
 * @property string|null $notify_emails
 * @property string|null $value_amount
 * @property string|null $value_currency
 * @property ValuePeriod|null $value_period
 * @property ValueDirection $value_direction Whether the value is a cost or income (GET /api/suite/cashflow).
 * @property string|null $value_vat_rate The VAT rate in per cent added to the value, which is without VAT; null when not known.
 * @property string|null $notes
 * @property bool $is_confidential
 * @property CarbonImmutable|null $current_term_end
 * @property CarbonImmutable|null $notice_deadline
 * @property CarbonImmutable|null $next_deadline_on
 * @property DeadlineType|null $next_deadline_type
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property bool $demo Added by the suite demo (see App\Demo\SuiteDemo).
 * @property string|null $source_app The suite app a draft was made from (POST /api/suite/contract-drafts).
 * @property string|null $source_id The id of the record there, such as quote:42, when the app gave it.
 * @property string|null $source_title The title of the record there, e.g. a quotation's number and title.
 * @property string|null $source_url The address of the record there.
 * @property string|null $idempotency_key The caller's Idempotency-Key of the request that made the draft.
 * @property int|null $idempotency_user_id The person who sent that request.
 * @property string|null $idempotency_fingerprint SHA-256 of that request.
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Partner|null $partner
 * @property-read Category|null $category
 * @property-read User|null $owner
 */
#[Fillable([
    'title', 'reference', 'partner_id', 'category_id', 'owner_id', 'status', 'renewal_type', 'start_date', 'end_date',
    'renewal_period_months', 'notice_period', 'notice_unit', 'notice_given_on', 'review_date', 'reminder_days',
    'notify_emails', 'value_amount', 'value_currency', 'value_period', 'value_direction', 'value_vat_rate', 'notes',
    'is_confidential',
])]
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'active',
        'value_direction' => 'cost',
        'is_confidential' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => ContractStatus::class,
            'renewal_type' => RenewalType::class,
            'notice_unit' => NoticeUnit::class,
            'value_period' => ValuePeriod::class,
            'value_direction' => ValueDirection::class,
            'next_deadline_type' => DeadlineType::class,
            'start_date' => DateOnly::class,
            'end_date' => DateOnly::class,
            'notice_given_on' => DateOnly::class,
            'review_date' => DateOnly::class,
            'current_term_end' => DateOnly::class,
            'notice_deadline' => DateOnly::class,
            'next_deadline_on' => DateOnly::class,
            'archived_at' => 'immutable_datetime',
            'value_amount' => 'decimal:2',
            'value_vat_rate' => 'decimal:2',
            'is_confidential' => 'boolean',
            'demo' => 'boolean',
            'renewal_period_months' => 'integer',
            'notice_period' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(fn (Contract $contract) => $contract->refreshDeadlines(today()));
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ContractDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ContractDocument::class);
    }

    /** @return HasMany<ReminderDelivery, $this> */
    public function reminderDeliveries(): HasMany
    {
        return $this->hasMany(ReminderDelivery::class);
    }

    /** @return HasMany<DeadlineTask, $this> The deadlines sent as tasks to other suite apps. */
    public function deadlineTasks(): HasMany
    {
        return $this->hasMany(DeadlineTask::class);
    }

    /** @return HasMany<TrackedDocument, $this> The documents the contract requires, tracked in another suite app. */
    public function trackedDocuments(): HasMany
    {
        return $this->hasMany(TrackedDocument::class);
    }

    public function terms(): ContractTerms
    {
        return new ContractTerms(
            $this->start_date,
            $this->end_date,
            $this->renewal_type,
            $this->renewal_period_months,
            $this->notice_period,
            $this->notice_unit,
            $this->isArchived() ? ContractStatus::Ended : $this->status,
            $this->notice_given_on,
            $this->review_date,
        );
    }

    public function schedule(?CarbonImmutable $today = null): ContractSchedule
    {
        return app(DeadlineCalculator::class)->schedule($this->terms(), $today ?? today());
    }

    /** Stores the calculated term end, notice deadline and next deadline for sorting and filtering. */
    public function refreshDeadlines(CarbonImmutable $today): void
    {
        if ($this->getAttribute('start_date') === null || $this->getAttribute('renewal_type') === null) {
            return;
        }

        $schedule = $this->schedule($today);
        $next = $schedule->next();
        $this->current_term_end = $schedule->termEnd;
        $this->notice_deadline = $schedule->noticeDeadline;
        $this->next_deadline_on = $next?->date;
        $this->next_deadline_type = $next?->type;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isDraft(): bool
    {
        return $this->status === ContractStatus::Draft;
    }

    /**
     * Where the contract came from, e.g. "From Quotation Calculator: Q-2026-0042 Office renovation", or null for a
     * contract added in Contract Reminder. The link is source_url.
     */
    public function sourceText(): ?string
    {
        if ($this->source_app === null) {
            return null;
        }
        $app = SuiteApps::name($this->source_app);

        return $this->source_title === null || $this->source_title === ''
            ? __('contracts.source', ['app' => $app])
            : __('contracts.source_title', ['app' => $app, 'title' => $this->source_title]);
    }

    /**
     * The record of another suite app that the contract was made from, by its id there, or null when that is not known.
     * A draft of an app that gives no id has it in the documented key of its request:
     * `quotation-calculator:quote:42:contract`.
     *
     * @return array{app: string, source: string}|null
     */
    public function origin(): ?array
    {
        if ($this->source_app === null) {
            return null;
        }
        $id = $this->source_id;
        if ($id === null && preg_match('/^'.preg_quote($this->source_app, '/').':([a-z-]+:\d+):contract$/', (string) $this->idempotency_key, $m) === 1) {
            $id = $m[1];
        }

        return $id === null ? null : ['app' => $this->source_app, 'source' => $id];
    }

    /**
     * Days before a deadline on which reminders are sent: the contract's own list, or the default from the settings.
     *
     * @return list<int>
     */
    public function reminderOffsets(Setting $settings): array
    {
        return $this->reminder_days === null
            ? $settings->reminderOffsets()
            : (ReminderPlanner::parse($this->reminder_days) ?? []);
    }

    /** @return list<string> */
    public function notifyEmailList(): array
    {
        $emails = preg_split('/[,;\s]+/', (string) $this->notify_emails) ?: [];

        return array_values(array_unique(array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), $emails))));
    }

    /**
     * Contracts the user may see: confidential contracts are visible only to administrators, their owner and the
     * person who created them.
     *
     * @param  Builder<Contract>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where('is_confidential', false)
            ->orWhere('owner_id', $user->id)
            ->orWhere('created_by', $user->id));
    }

    /** @param Builder<Contract> $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @param Builder<Contract> $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (trim((string) $term) === '') {
            return;
        }

        $query->where(function (Builder $q) use ($term) {
            Search::orWhereContains($q, ['title', 'reference', 'notes'], (string) $term);
            $q->orWhereHas('partner', fn (Builder $p) => $p->whereRaw(Search::condition('name'), [Search::pattern((string) $term)]));
        });
    }
}
