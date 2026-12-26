<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent from the settings page to check the email configuration. */
class TestMail extends Mailable
{
    use Queueable;

    public function envelope(): Envelope
    {
        return new Envelope(from: Sender::address(), subject: __('mail.test.subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.test');
    }
}
