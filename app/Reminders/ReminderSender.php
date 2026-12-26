<?php

namespace App\Reminders;

use App\Deadlines\Deadline;
use App\Deadlines\ReminderPlanner;
use App\Enums\ContractStatus;
use App\Enums\UserRole;
use App\Mail\DeadlineReminder;
use App\Models\Contract;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\User;
use App\Support\IsolatedMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the reminders that are due today. Every delivery is recorded before the email is sent, under a unique key
 * (contract, deadline type, deadline date, reminder day, recipient), so a reminder is delivered at most once even if
 * the command runs several times a day or two runs overlap. Failed deliveries are retried on later runs.
 *
 * Demo data of the suite demo (see App\Demo\SuiteDemo) never sends email: demo contracts get no reminders, and demo
 * users and `.invalid` addresses never receive one.
 *
 * In isolated mode nothing is sent and no delivery is recorded. The day is remembered, so that a reminder that became
 * due then is not sent after the mode is turned off; a delivery that had failed before it is still retried.
 */
final class ReminderSender
{
    /** A delivery still marked as "sending" after this long is assumed to have been interrupted and is retried. */
    private const STALE_SENDING_MINUTES = 60;

    public function __construct(private readonly ReminderPlanner $planner) {}

    public function run(CarbonImmutable $today, bool $dryRun = false): ReminderResult
    {
        $result = new ReminderResult;
        $settings = Setting::current();
        $admins = null;
        $isolated = IsolatedMode::on();

        $contracts = Contract::query()
            ->current()
            ->whereIn('status', ContractStatus::runningValues())
            ->with(['owner', 'partner'])
            ->orderBy('id')
            ->get();

        foreach ($contracts as $contract) {
            $result->contracts++;
            if (! $dryRun) {
                // Rolls automatic renewals forward and keeps the stored next deadline current.
                $contract->refreshDeadlines($today);
                $contract->isDirty() ? $contract->saveQuietly() : null;
            }

            // Demo contracts of the suite demo never send reminders.
            if ($isolated || ! $settings->email_reminders_enabled || $contract->demo) {
                continue;
            }

            $offsets = $contract->reminderOffsets($settings);
            $recipients = null;
            foreach ($contract->schedule($today)->deadlines as $deadline) {
                $offset = $deadline->type->isRemindable() ? $this->planner->dueOffset($deadline->date, $offsets, $today) : null;
                if ($offset === null) {
                    continue;
                }

                $recipients ??= $this->recipients($contract, $admins ??= $this->admins());
                $missed = $settings->isolated_until !== null && $deadline->date->subDays($offset)->lessThanOrEqualTo($settings->isolated_until);
                foreach ($recipients as $recipient) {
                    $this->deliver($contract, $deadline, $offset, $recipient, $today, $dryRun, $missed, $result);
                }
            }
        }

        if (! $dryRun) {
            $settings->forceFill(['last_reminder_run_at' => now()] + ($isolated ? ['isolated_until' => $today] : []))->save();
        }

        return $result;
    }

    /**
     * The contract owner (if active and subscribed) and the contract's additional addresses. Contracts without either
     * go to the active administrators, so that no deadline goes unnoticed. Demo contracts have no recipients, and demo
     * users and `.invalid` addresses (which can never be delivered to) are never recipients.
     *
     * @param  list<User>  $admins
     * @return list<Recipient>
     */
    public function recipients(Contract $contract, array $admins): array
    {
        if ($contract->demo) {
            return [];
        }
        $recipients = [];
        $owner = $contract->owner;
        if ($owner !== null && $owner->is_active && $owner->email_reminders && ! $owner->demo) {
            $recipients[$owner->email] = new Recipient($owner->email, $owner->preferredLocale(), $owner);
        }
        foreach ($contract->notifyEmailList() as $email) {
            // An .invalid address can never be delivered to.
            if (! str_ends_with($email, '.invalid')) {
                $recipients[$email] ??= new Recipient($email, config('app.locale'));
            }
        }
        // A real contract owned by a demo user is real work: its reminders go to the administrators too.
        if ($recipients === [] && ($owner === null || ! $owner->is_active || $owner->demo)) {
            foreach ($admins as $admin) {
                $recipients[$admin->email] = new Recipient($admin->email, $admin->preferredLocale(), $admin);
            }
        }

        return array_values($recipients);
    }

    /**
     * Active administrators who receive reminders: the fallback recipients.
     *
     * @return list<User>
     */
    public function admins(): array
    {
        return User::query()
            ->where('role', UserRole::Admin->value)
            ->where('is_active', true)
            ->where('email_reminders', true)
            ->where('demo', false)
            ->whereRaw('lower(email) not like ?', ['%.invalid'])
            ->orderBy('id')
            ->get()
            ->all();
    }

    private function deliver(Contract $contract, Deadline $deadline, int $offset, Recipient $recipient, CarbonImmutable $today, bool $dryRun, bool $missed, ReminderResult $result): void
    {
        $key = [
            'contract_id' => $contract->id,
            'deadline_type' => $deadline->type->value,
            'deadline_on' => $deadline->date->toDateString(),
            'offset_days' => $offset,
            'recipient' => $recipient->email,
        ];
        $log = ['contract' => $contract->title, 'deadline' => $deadline->type->value, 'date' => $deadline->date->toDateString(), 'offset' => $offset, 'recipient' => $recipient->email];

        $delivery = ReminderDelivery::query()->where($key)->first();
        if ($delivery !== null && ! $this->shouldRetry($delivery)) {
            $result->alreadySent++;

            return;
        }

        // Became due in isolated mode.
        if ($delivery === null && $missed) {
            return;
        }

        if ($dryRun) {
            $result->log[] = $log + ['status' => 'due'];

            return;
        }

        if ($delivery === null) {
            try {
                $delivery = ReminderDelivery::query()->create($key + ['user_id' => $recipient->user?->id, 'status' => ReminderDelivery::SENDING]);
            } catch (UniqueConstraintViolationException) {
                $result->alreadySent++; // Another run is delivering it.

                return;
            }
        } else {
            $delivery->forceFill(['status' => ReminderDelivery::SENDING, 'attempts' => $delivery->attempts + 1])->save();
        }

        try {
            Mail::to($recipient->email)
                ->locale($recipient->locale)
                ->send(new DeadlineReminder($contract, $deadline, $deadline->daysFrom($today)));
            $delivery->forceFill(['status' => ReminderDelivery::SENT, 'sent_at' => now(), 'error' => null])->save();
            $result->sent++;
            $result->log[] = $log + ['status' => ReminderDelivery::SENT];
        } catch (Throwable $e) {
            // Only the exception type and message are stored and logged, never the contract details.
            $error = mb_substr($e::class.': '.$e->getMessage(), 0, 500);
            $delivery->forceFill(['status' => ReminderDelivery::FAILED, 'error' => $error])->save();
            Log::warning('Reminder delivery failed', ['delivery' => $delivery->id, 'error' => $error]);
            $result->failed++;
            $result->log[] = $log + ['status' => ReminderDelivery::FAILED];
        }
    }

    private function shouldRetry(ReminderDelivery $delivery): bool
    {
        return match ($delivery->status) {
            ReminderDelivery::FAILED => $delivery->attempts < ReminderDelivery::MAX_ATTEMPTS,
            ReminderDelivery::SENDING => $delivery->updated_at->lessThan(now()->subMinutes(self::STALE_SENDING_MINUTES))
                && $delivery->attempts < ReminderDelivery::MAX_ATTEMPTS,
            default => false,
        };
    }
}
