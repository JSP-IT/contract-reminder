<?php

namespace App\Console\Commands;

use App\Reminders\ReminderSender;
use App\Support\IsolatedMode;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reminders:send {--dry-run : List the reminders that are due without sending them}')]
#[Description('Update contract deadlines and send the reminder emails that are due today')]
class SendReminders extends Command
{
    public function handle(ReminderSender $sender): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $sender->run(today(), $dryRun);

        if ($result->log !== []) {
            $this->table(['Contract', 'Deadline', 'Date', 'Days before', 'Recipient', 'Status'], array_map(array_values(...), $result->log));
        }
        if (IsolatedMode::on()) {
            $this->info($result->contracts.' contracts checked. Isolated mode: no reminders are sent.');

            return self::SUCCESS;
        }
        $this->info(sprintf(
            '%d contracts checked. %s: %d sent, %d failed, %d already sent earlier.',
            $result->contracts, $dryRun ? 'Dry run' : 'Reminders', $result->sent, $result->failed, $result->alreadySent,
        ));

        return $result->failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
