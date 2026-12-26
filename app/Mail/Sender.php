<?php

namespace App\Mail;

use App\Support\SuiteApps;
use Illuminate\Mail\Mailables\Address;

/** The sender of the emails: this application, by its name in the language of the email. */
final class Sender
{
    /** Null when the settings have a name of the organisation's own (MAIL_FROM_NAME): then that is the sender. */
    public static function address(): ?Address
    {
        return config('mail.from.name') === config('app.name') || config('mail.from.name') === __('app.name', [], 'en')
            ? new Address((string) config('mail.from.address'), SuiteApps::name('contract-reminder')) : null;
    }
}
