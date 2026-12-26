<?php

namespace App\Mail;

use App\Deadlines\Deadline;
use App\Models\Contract;
use App\Models\Setting;
use App\Support\Format;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A reminder of an upcoming deadline. It contains only what is needed to act on it: the contract title and reference,
 * the partner, the deadline and a link. Values, notes and document locations are not included.
 */
class DeadlineReminder extends Mailable
{
    use Queueable;

    public function __construct(
        public Contract $contract,
        public Deadline $deadline,
        public int $daysLeft,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: Sender::address(), subject: __('mail.reminder.subject', [
            'type' => $this->deadline->type->label(),
            'title' => $this->contract->title,
            'when' => Format::daysFrom($this->daysLeft),
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.reminder', with: [
            'organization' => Setting::current()->organization_name,
            'date' => Format::date($this->deadline->date),
            'when' => Format::daysFrom($this->daysLeft),
            'url' => route('contracts.show', $this->contract),
        ]);
    }
}
