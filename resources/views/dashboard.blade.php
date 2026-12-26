<x-app-layout :title="__('app.nav.dashboard')">
    <x-page-header :title="__('dashboard.title')" :subtitle="__('dashboard.subtitle', ['date' => \App\Support\Format::date($today)])">
        @can('create', \App\Models\Contract::class)
            <x-slot:actions>
                <a href="{{ route('contracts.create') }}" class="btn btn-primary"><span aria-hidden="true">+</span> {{ __('contracts.new') }}</a>
            </x-slot:actions>
        @endcan
    </x-page-header>

    @if ($schedulerStale && $settings->email_reminders_enabled)
        <div class="alert-warning alert mb-5" role="status">
            <p class="font-semibold">{{ __('dashboard.scheduler_stale_title') }}</p>
            <p>
                {{ $settings->last_reminder_run_at ? __('dashboard.scheduler_last_run', ['time' => \App\Support\Format::dateTime($settings->last_reminder_run_at)]) : __('dashboard.scheduler_never') }}
                {{ __('dashboard.scheduler_help') }}
            </p>
        </div>
    @endif

    @if ($drafts > 0)
        <div class="alert-warning alert mb-5" data-drafts-notice>
            <p>
                {{ trans_choice('dashboard.drafts', $drafts, ['count' => $drafts]) }}
                <a href="{{ route('contracts.index', ['status' => \App\Enums\ContractStatus::Draft->value]) }}">{{ __('dashboard.drafts_link') }}</a>
            </p>
        </div>
    @endif

    <section aria-labelledby="stats-heading" class="mb-8">
        <h2 id="stats-heading" class="sr-only">{{ __('dashboard.summary') }}</h2>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <a href="{{ route('deadlines', ['range' => 30]) }}" class="card stat urgency-bar-overdue">
                <span class="text-sm text-slate-600">{{ __('dashboard.stats.overdue') }}</span>
                <span class="text-3xl font-semibold {{ $counts['overdue'] ? 'text-red-700' : 'text-slate-900' }}">{{ $counts['overdue'] }}</span>
            </a>
            <a href="{{ route('deadlines', ['range' => 30]) }}" class="card stat urgency-bar-soon">
                <span class="text-sm text-slate-600">{{ __('dashboard.stats.soon', ['days' => \App\Enums\Urgency::SOON_DAYS]) }}</span>
                <span class="text-3xl font-semibold text-slate-900">{{ $counts['soon'] }}</span>
            </a>
            <a href="{{ route('deadlines', ['range' => 30]) }}" class="card stat urgency-bar-upcoming">
                <span class="text-sm text-slate-600">{{ __('dashboard.stats.upcoming', ['from' => \App\Enums\Urgency::SOON_DAYS + 1, 'to' => \App\Enums\Urgency::UPCOMING_DAYS]) }}</span>
                <span class="text-3xl font-semibold text-slate-900">{{ $counts['upcoming'] }}</span>
            </a>
            <a href="{{ route('contracts.index') }}" class="card stat">
                <span class="text-sm text-slate-600">{{ __('dashboard.stats.active') }}</span>
                <span class="text-3xl font-semibold text-slate-900">{{ $counts['active'] }}</span>
            </a>
        </div>
    </section>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="card xl:col-span-2" aria-labelledby="attention-heading">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h2 id="attention-heading">{{ __('dashboard.attention', ['days' => \App\Http\Controllers\DashboardController::ATTENTION_DAYS]) }}</h2>
                <a href="{{ route('deadlines') }}" class="text-sm">{{ __('dashboard.all_deadlines') }}</a>
            </div>
            <x-deadline-table :items="$attention" :today="$today" :empty="__('dashboard.attention_empty')" compact />
        </section>

        <section class="card" aria-labelledby="renewals-heading">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 id="renewals-heading">{{ __('dashboard.renewals', ['days' => \App\Http\Controllers\DashboardController::RENEWAL_DAYS]) }}</h2>
                <p class="mt-1 text-xs text-slate-600">{{ __('dashboard.renewals_hint') }}</p>
            </div>
            @if ($renewals->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-600">{{ __('dashboard.renewals_empty') }}</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($renewals as $item)
                        @php($c = $item->contract)
                        <li class="px-5 py-3 text-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <a href="{{ route('contracts.show', $c) }}" class="font-medium">{{ $c->title }}</a>
                                    <p class="text-slate-600">{{ $c->partner?->name }}</p>
                                </div>
                                <time datetime="{{ \App\Support\Format::iso($item->deadline->date) }}" class="whitespace-nowrap font-medium">{{ \App\Support\Format::date($item->deadline->date) }}</time>
                            </div>
                            @if ($c->notice_deadline)
                                <p class="mt-1 text-xs {{ $c->notice_deadline->lessThan($today) ? 'text-red-700' : 'text-slate-600' }}">
                                    {{ $c->notice_deadline->lessThan($today) ? __('dashboard.notice_passed', ['date' => \App\Support\Format::date($c->notice_deadline)]) : __('dashboard.notice_by', ['date' => \App\Support\Format::date($c->notice_deadline)]) }}
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-app-layout>
