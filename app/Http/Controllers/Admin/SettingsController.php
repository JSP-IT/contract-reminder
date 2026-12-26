<?php

namespace App\Http\Controllers\Admin;

use App\Deadlines\ReminderPlanner;
use App\Http\Controllers\Controller;
use App\Mail\TestMail;
use App\Models\Setting;
use App\Support\IsolatedMode;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    public function edit(): View
    {
        $mailer = (string) config('mail.default');

        return view('admin.settings', [
            'settings' => Setting::current(),
            'mail' => [
                'mailer' => $mailer,
                'host' => $mailer === 'smtp' ? config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port') : null,
                'from' => config('mail.from.address'),
                'delivers' => ! in_array($mailer, ['log', 'array'], true),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_name' => ['nullable', 'string', 'max:200'],
            'default_reminder_days' => ['required', 'string', 'max:100', function (string $attribute, mixed $value, Closure $fail) {
                if (ReminderPlanner::parse((string) $value) === null) {
                    $fail(__('validation.custom.reminder_days', ['max' => ReminderPlanner::MAX_DAYS]));
                }
            }],
            'email_reminders_enabled' => ['boolean'],
        ]);
        $data['default_reminder_days'] = implode(',', ReminderPlanner::parse($data['default_reminder_days']) ?? []);
        $data['email_reminders_enabled'] = $request->boolean('email_reminders_enabled');
        Setting::current()->update($data);

        return back()->with('status', __('admin.settings.saved'));
    }

    /** Sends a test email to the signed-in administrator to check the SMTP configuration. */
    public function testEmail(Request $request): RedirectResponse
    {
        if (IsolatedMode::on()) {
            return back()->with('error', __('admin.settings.mail_isolated'));
        }
        try {
            Mail::to($request->user()->email)->locale(app()->getLocale())->send(new TestMail);
        } catch (Throwable $e) {
            Log::warning('Test email failed', ['error' => $e->getMessage()]);

            return back()->with('error', __('admin.settings.test_failed'));
        }

        return back()->with('status', __('admin.settings.test_sent', ['email' => $request->user()->email]));
    }
}
