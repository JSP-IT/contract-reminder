<x-app-layout :title="__('app.nav.settings')">
    <x-page-header :title="__('admin.settings.title')" />
    <x-error-summary />
    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('settings.update') }}" class="card card-body space-y-4" novalidate>
            @csrf
            @method('PUT')
            <h2>{{ __('admin.settings.general') }}</h2>
            <x-field name="organization_name" :label="__('admin.settings.organization_name')" :value="$settings->organization_name" maxlength="200" />
            <x-field name="default_reminder_days" :label="__('admin.settings.default_reminder_days')" :value="$settings->default_reminder_days" required
                     :hint="__('admin.settings.default_reminder_days_hint')" />
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="email_reminders_enabled" value="1" class="mt-0.5 h-4 w-4" @checked(old('email_reminders_enabled', $settings->email_reminders_enabled))>
                <span><span class="font-medium">{{ __('admin.settings.email_reminders_enabled') }}</span><br><span class="text-slate-600">{{ __('admin.settings.email_reminders_hint') }}</span></span>
            </label>
            <button type="submit" class="btn btn-primary">{{ __('app.save') }}</button>
        </form>
        <section class="card card-body space-y-3 text-sm" aria-labelledby="mail-heading">
            <h2 id="mail-heading">{{ __('admin.settings.mail') }}</h2>
            <p class="text-slate-600">{{ __('admin.settings.mail_intro') }}</p>
            <dl class="dl-grid">
                <dt>{{ __('admin.settings.mailer') }}</dt><dd><code>{{ $mail['mailer'] }}</code></dd>
                @if ($mail['host'])<dt>{{ __('admin.settings.host') }}</dt><dd><code>{{ $mail['host'] }}</code></dd>@endif
                <dt>{{ __('admin.settings.from') }}</dt><dd><code>{{ $mail['from'] }}</code></dd>
                <dt>{{ __('admin.settings.last_run') }}</dt>
                <dd>{{ $settings->last_reminder_run_at ? $settings->last_reminder_run_at->locale(app()->getLocale())->isoFormat('LLL') : __('dashboard.scheduler_never') }}</dd>
            </dl>
            @unless ($mail['delivers'])
                <p class="alert-warning alert">{{ __('admin.settings.mail_not_configured') }}</p>
            @endunless
            <form method="POST" action="{{ route('settings.test-email') }}">
                @csrf
                <button type="submit" class="btn btn-secondary">{{ __('admin.settings.send_test') }}</button>
            </form>
        </section>
    </div>
</x-app-layout>
