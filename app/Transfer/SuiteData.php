<?php

namespace App\Transfer;

use App\Deadlines\ReminderPlanner;
use App\Demo\SuiteDemo;
use App\Enums\ContractStatus;
use App\Enums\DeadlineType;
use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Enums\UserRole;
use App\Enums\ValueDirection;
use App\Enums\ValuePeriod;
use App\Models\Category;
use App\Models\Contract;
use App\Models\DeadlineTask;
use App\Models\ReminderDelivery;
use App\Models\TrackedDocument;
use App\Models\User;

/**
 * What Contract Reminder's suite export holds (see SuiteExport and SuiteImport): the settings, the categories,
 * partners, contracts (with the source and idempotency key of drafts made from other suite apps), document references,
 * the deadlines sent as tasks to other suite apps, the documents added to the suite app that tracks their expiry and
 * the log of sent reminders, which keeps an imported installation from sending the same reminders again. The
 * deadlines that the application calculates from a contract's terms are not exported; the import calculates them
 * again.
 */
final class SuiteData
{
    public const FORMAT = 'contract-reminder-suite-export';

    /** The newest format version; the import reads every version up to it. */
    public const FORMAT_VERSION = 1;

    public function __construct(private readonly SuiteDemo $demo) {}

    /**
     * The exported tables, each after the tables it refers to.
     *
     * @return list<Table>
     */
    public static function tables(): array
    {
        $timestamps = ['created_at' => '?datetime', 'updated_at' => '?datetime'];

        return [
            new Table('categories', 'categories', [
                'name' => 'string:100',
                'color' => 'in:'.implode(':', Category::COLORS),
                'description' => '?text:255',
                ...$timestamps,
            ], unique: [['name']]),
            new Table('partners', 'partners', [
                'name' => 'string:200',
                'business_id' => '?text:50',
                'contact_person' => '?text:150',
                'email' => '?email:255',
                'phone' => '?text:50',
                'address' => '?text:500',
                'website' => '?url:255',
                'notes' => '?text:5000',
                // Details copied from another suite app's directory (GET /api/suite/directory), such as a customer of
                // Customer Management: the app, the id, the name and the address of the record there. An export of a
                // version before the id was kept does not have it.
                'source_app' => '?string:40',
                'source_id' => '?string:80',
                'source_title' => '?text:200',
                'source_url' => '?url:500',
                ...$timestamps,
            ], links: ['source_url']),
            new Table('contracts', 'contracts', [
                'title' => 'string:200',
                'reference' => '?text:100',
                'partner_id' => '?ref:partners',
                'category_id' => '?ref:categories',
                'owner_id' => '?user',
                'status' => 'enum:'.ContractStatus::class,
                'renewal_type' => 'enum:'.RenewalType::class,
                'start_date' => 'date',
                'end_date' => '?date',
                'renewal_period_months' => '?int:1:120',
                'notice_period' => '?int:1:999',
                'notice_unit' => '?enum:'.NoticeUnit::class,
                'notice_given_on' => '?date',
                'review_date' => '?date',
                // Null: the default days of the settings; empty: no reminders.
                'reminder_days' => '?text:100',
                'notify_emails' => '?text:500',
                'value_amount' => '?decimal:12:2',
                'value_currency' => '?string:3',
                'value_period' => '?enum:'.ValuePeriod::class,
                // Whether the value is a cost or income, and the VAT rate (per cent) added to it for the cash flow. An
                // export of a version before 0.11.0 has neither: its contracts are costs with the VAT not known.
                'value_direction' => 'enum:'.ValueDirection::class.'='.ValueDirection::Cost->value,
                'value_vat_rate' => '?decimal:3:2',
                'notes' => '?text:10000',
                'is_confidential' => 'bool',
                'archived_at' => '?datetime',
                'created_by' => '?user',
                // A draft made from another suite app (POST /api/suite/contract-drafts), and the caller's idempotency
                // key with the fingerprint of the request, so that a retry after the move still finds the draft.
                'source_app' => '?string:40',
                'source_id' => '?string:80',
                'source_title' => '?text:200',
                'source_url' => '?url:500',
                'idempotency_key' => '?string:80',
                'idempotency_user_id' => '?user',
                'idempotency_fingerprint' => '?string:64',
                ...$timestamps,
            ], links: ['source_url'], unique: [['idempotency_user_id', 'idempotency_key']]),
            // References only: the documents themselves are elsewhere.
            new Table('contractDocuments', 'contract_documents', [
                'contract_id' => 'ref:contracts',
                'label' => 'string:150',
                'location' => 'string:1000',
                ...$timestamps,
            ], links: ['location']),
            new Table('reminderDeliveries', 'reminder_deliveries', [
                'contract_id' => 'ref:contracts',
                'user_id' => '?user',
                'recipient' => 'string:255',
                'deadline_type' => 'enum:'.DeadlineType::class,
                'deadline_on' => 'date',
                'offset_days' => 'int:0:'.ReminderPlanner::MAX_DAYS,
                'status' => 'in:'.ReminderDelivery::SENDING.':'.ReminderDelivery::SENT.':'.ReminderDelivery::FAILED,
                'attempts' => 'int:0:1000',
                'error' => '?text:500',
                'sent_at' => '?datetime',
                ...$timestamps,
            ], unique: [['contract_id', 'deadline_type', 'deadline_on', 'offset_days', 'recipient']]),
            // Deadlines sent as tasks to another suite app (POST /api/suite/tasks): the task there, its address and its
            // status as that app last told it. When it was last asked is not exported: the task is asked again.
            new Table('deadlineTasks', 'contract_deadline_tasks', [
                'contract_id' => 'ref:contracts',
                'deadline_type' => 'enum:'.DeadlineType::class,
                'deadline_on' => 'date',
                'app' => 'string:40',
                'app_name' => 'string:100',
                'task_id' => 'string:80',
                'task_title' => 'string:200',
                'task_url' => '?url:500',
                'task_status' => '?in:'.implode(':', DeadlineTask::STATUSES),
                'task_done_at' => '?datetime',
                'done_applied' => 'bool',
                'sent_by' => '?user',
                'sent_at' => 'datetime',
                ...$timestamps,
            ], links: ['task_url'], unique: [['contract_id', 'deadline_type', 'deadline_on', 'app']]),
            // Documents the contracts require, added to the suite app that tracks their expiry (POST
            // /api/suite/documents): the document there, its address, its status as that app last told it, and the
            // Idempotency-Key of the request, so that sending the same form again after the move still finds it. When it
            // was last asked is not exported: the document is asked again.
            new Table('trackedDocuments', 'contract_tracked_documents', [
                'contract_id' => 'ref:contracts',
                'app' => 'string:40',
                'document_id' => 'string:80',
                'title' => 'string:200',
                'url' => '?url:500',
                'status' => '?in:'.implode(':', TrackedDocument::STATUSES),
                'expiry_on' => '?date',
                'renewed_on' => '?date',
                'idempotency_key' => '?string:80',
                'added_by' => '?user',
                'added_at' => 'datetime',
                ...$timestamps,
            ], links: ['url'], unique: [['contract_id', 'app', 'document_id'], ['idempotency_key']]),
        ];
    }

    /** The shared settings (the single settings row), exported as one object. */
    public static function settings(): Table
    {
        return new Table('settings', 'settings', [
            'organization_name' => '?text:200',
            'default_reminder_days' => 'string:100',
            'email_reminders_enabled' => 'bool',
            // The last run of the daily reminders.
            'last_reminder_run_at' => '?datetime',
        ]);
    }

    /**
     * The personal settings of each user, exported as the user's `prefs`.
     *
     * @return array<string, string>
     */
    public static function prefs(): array
    {
        return ['locale' => '?in:'.implode(':', config('app.supported_locales')), 'email_reminders' => 'bool'];
    }

    /** The role of a user that the import creates: the least privileged one. Single sign-on gives the real one. */
    public static function newUserRole(): UserRole
    {
        return UserRole::Viewer;
    }

    /** Removes the example data, exactly as DELETE /api/suite/demo does. */
    public function removeDemo(User $caller): void
    {
        $this->demo->remove();
    }

    /**
     * An exported record (database columns) after its references to example data were cleared, completed as removing
     * the example data would leave it. The settings lose an organisation name that the example data filled in.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $original  The row as it is stored.
     * @return array<string, mixed>
     */
    public static function tidy(string $key, array $row, array $original): array
    {
        if ($key === 'settings' && (bool) $row['demo'] && in_array($row['organization_name'], SuiteDemo::ORGANIZATION, true)) {
            $row['organization_name'] = null;
        }

        return $row;
    }

    /**
     * What the application's own validation would refuse in an imported record (database columns), or null.
     *
     * @param  array<string, mixed>  $row
     */
    public static function problem(string $key, array $row): ?string
    {
        return match ($key) {
            'settings' => ReminderPlanner::parse($row['default_reminder_days']) === null ? 'defaultReminderDays is not a list of days' : null,
            'contracts' => self::contractProblem($row),
            'partners' => self::sourceProblem($row),
            'deadlineTasks' => match (true) {
                preg_match('/^[a-z0-9-]{1,40}$/', $row['app']) !== 1 => 'app is not an app id',
                preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $row['task_id']) !== 1 => 'taskId is not a task id',
                default => null,
            },
            'trackedDocuments' => match (true) {
                preg_match('/^[a-z0-9-]{1,40}$/', $row['app']) !== 1 => 'app is not an app id',
                preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $row['document_id']) !== 1 => 'documentId is not a document id',
                $row['idempotency_key'] !== null && preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $row['idempotency_key']) !== 1 => 'idempotencyKey is not valid',
                default => null,
            },
            default => null,
        };
    }

    /** @param array<string, mixed> $row */
    private static function sourceProblem(array $row): ?string
    {
        return match (true) {
            $row['source_app'] !== null && preg_match('/^[a-z0-9-]{1,40}$/', $row['source_app']) !== 1 => 'sourceApp is not an app id',
            $row['source_id'] !== null && ($row['source_app'] === null || preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $row['source_id']) !== 1) => 'sourceId is not a record id',
            default => null,
        };
    }

    /** @param array<string, mixed> $row */
    private static function contractProblem(array $row): ?string
    {
        $type = RenewalType::from($row['renewal_type']);
        foreach (['start_date' => 'startDate', 'end_date' => 'endDate', 'review_date' => 'reviewDate', 'notice_given_on' => 'noticeGivenOn'] as $column => $key) {
            if ($row[$column] !== null && ($row[$column] < '1900-01-01' || $row[$column] > '2199-12-31')) {
                return $key.' is out of range';
            }
        }

        return match (true) {
            $type === RenewalType::Indefinite && $row['end_date'] !== null => 'an indefinite contract has no endDate',
            $type !== RenewalType::Indefinite && $row['end_date'] === null => 'endDate is required',
            $row['end_date'] !== null && $row['end_date'] < $row['start_date'] => 'endDate is before startDate',
            $type === RenewalType::Automatic && $row['renewal_period_months'] === null => 'renewalPeriodMonths is required',
            ($row['notice_period'] === null) !== ($row['notice_unit'] === null) => 'noticePeriod and noticeUnit go together',
            ! in_array($row['reminder_days'], [null, ''], true) && in_array(ReminderPlanner::parse($row['reminder_days']), [null, []], true) => 'reminderDays is not a list of days',
            ($row['value_amount'] === null) !== ($row['value_currency'] === null) => 'valueAmount and valueCurrency go together',
            $row['value_currency'] !== null && preg_match('/^[A-Z]{3}$/', $row['value_currency']) !== 1 => 'valueCurrency is not a currency code',
            $row['value_vat_rate'] !== null && (float) $row['value_vat_rate'] > 100 => 'valueVatRate is more than 100',
            self::sourceProblem($row) !== null => self::sourceProblem($row),
            $row['idempotency_key'] !== null && preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $row['idempotency_key']) !== 1 => 'idempotencyKey is not valid',
            $row['idempotency_fingerprint'] !== null && preg_match('/^[0-9a-f]{64}$/', $row['idempotency_fingerprint']) !== 1 => 'idempotencyFingerprint is not a SHA-256 in hex',
            self::badEmail((string) $row['notify_emails']) => 'notifyEmails has an invalid address',
            default => null,
        };
    }

    private static function badEmail(string $emails): bool
    {
        foreach (preg_split('/[,;\s]+/', $emails) ?: [] as $email) {
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return true;
            }
        }

        return false;
    }

    /** After the import: the calculated deadlines of the contracts, without changing their times. */
    public static function imported(): void
    {
        Contract::query()->where('demo', false)->lazyById()->each(function (Contract $contract) {
            $contract->refreshDeadlines(today());
            $contract->timestamps = false;
            $contract->saveQuietly();
        });
    }
}
