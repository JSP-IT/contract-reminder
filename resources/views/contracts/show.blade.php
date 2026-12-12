@php
    use App\Enums\ContractStatus;
    use App\Enums\RenewalType;
    use App\Support\Format;
    $today = today();
    $offsets = $contract->reminderOffsets($settings);
    $canEdit = auth()->user()->can('update', $contract);
@endphp
<x-app-layout :title="$contract->title">
    <x-page-header :title="$contract->title">
        <x-slot:actions>
            @if ($canEdit)
                <a href="{{ route('contracts.edit', $contract) }}" class="btn btn-primary">{{ __('app.edit') }}</a>
            @endif
            <a href="{{ route('contracts.index') }}" class="btn btn-secondary">{{ __('contracts.back') }}</a>
        </x-slot:actions>
    </x-page-header>
    <div class="-mt-4 mb-6 flex flex-wrap items-center gap-2 text-sm text-slate-600">
        <x-status-badge :contract="$contract" />
        <x-category-badge :category="$contract->category" />
        @if ($contract->is_confidential)
            <span class="badge bg-slate-800 text-slate-50 ring-slate-800">{{ __('contracts.confidential') }}</span>
        @endif
        <span>{{ $contract->renewal_type->label() }}</span>
        @if ($contract->reference)<span>· {{ $contract->reference }}</span>@endif
        @if ($contract->partner)<span>· <a href="{{ route('partners.show', $contract->partner) }}">{{ $contract->partner->name }}</a></span>@endif
    </div>

    @if ($contract->isDraft() && ! $contract->isArchived())
        <div class="alert-warning alert mb-6" data-draft-notice>
            <h2 class="text-base font-semibold">{{ __('contracts.draft.title') }}</h2>
            <p class="mt-1">{{ __('contracts.draft.help') }}</p>
            @if ($canEdit)
                <div class="mt-3 flex flex-wrap gap-2">
                    <a href="{{ route('contracts.edit', $contract) }}" class="btn btn-secondary">{{ __('contracts.draft.check') }}</a>
                    <form method="POST" action="{{ route('contracts.activate', $contract) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary">{{ __('contracts.actions.activate') }}</button>
                    </form>
                </div>
            @endif
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card" aria-labelledby="deadlines-heading">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 id="deadlines-heading">{{ __('contracts.show.deadlines') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('contracts.show.explain.'.$contract->renewal_type->value) }}</p>
                </div>
                @if ($schedule->deadlines === [])
                    <p class="px-5 py-6 text-sm text-slate-600">
                        {{ match (true) {
                            $contract->status === ContractStatus::Ended || $contract->isArchived() => __('contracts.show.no_deadlines_ended'),
                            $contract->isDraft() => __('contracts.show.no_deadlines_draft'),
                            default => __('contracts.show.no_deadlines'),
                        } }}
                    </p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($schedule->deadlines as $deadline)
                            <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 urgency-bar-{{ $deadline->urgency($today)->value }}">
                                <div>
                                    <p class="font-medium">{{ $deadline->type->label() }}: <time datetime="{{ Format::iso($deadline->date) }}">{{ Format::date($deadline->date) }}</time></p>
                                    <p class="text-sm text-slate-600">{{ __('contracts.show.deadline_help.'.$deadline->type->value) }}</p>
                                </div>
                                <x-urgency :deadline="$deadline" :today="$today" />
                            </li>
                        @endforeach
                    </ul>
                @endif
                <dl class="dl-grid border-t border-slate-200 px-5 py-4">
                    <dt>{{ __('contracts.fields.start_date') }}</dt><dd>{{ Format::date($contract->start_date) }}</dd>
                    @if ($contract->renewal_type === RenewalType::Automatic)
                        <dt>{{ __('contracts.show.current_term') }}</dt><dd>{{ Format::date($schedule->termStart) }} – {{ Format::date($schedule->termEnd) }}</dd>
                        <dt>{{ __('contracts.fields.renewal_period_months') }}</dt><dd>{{ trans_choice('enums.notice_unit.months', (int) $contract->renewal_period_months, ['count' => $contract->renewal_period_months]) }}</dd>
                    @elseif ($contract->end_date)
                        <dt>{{ __('contracts.fields.end_date') }}</dt><dd>{{ Format::date($contract->end_date) }}</dd>
                    @endif
                    <dt>{{ __('contracts.fields.notice_period') }}</dt>
                    <dd>{{ $contract->notice_period ? $contract->notice_unit?->label($contract->notice_period) : __('contracts.show.none') }}</dd>
                    @if ($contract->notice_given_on)
                        <dt>{{ __('contracts.fields.notice_given_on') }}</dt><dd>{{ Format::date($contract->notice_given_on) }}</dd>
                    @endif
                    @if ($schedule->endsOn)
                        <dt>{{ __('contracts.show.ends_on') }}</dt><dd class="font-medium">{{ Format::date($schedule->endsOn) }}</dd>
                    @endif
                </dl>
                <p class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500">{{ __('contracts.disclaimer') }}</p>
            </section>

            @if ($canEdit && ! $contract->isArchived())
                <section class="card card-body" aria-labelledby="actions-heading">
                    <h2 id="actions-heading" class="mb-4">{{ __('contracts.show.actions') }}</h2>
                    <div class="grid gap-6 md:grid-cols-2">
                        @if ($contract->status === ContractStatus::Active && $contract->renewal_type->allowsNotice())
                            <form method="POST" action="{{ route('contracts.notice', $contract) }}" class="space-y-2">
                                @csrf
                                <x-field name="notice_given_on" type="date" :value="$today->toDateString()"
                                         :label="$contract->renewal_type === RenewalType::Manual ? __('contracts.actions.not_renewing_on') : __('contracts.actions.notice_on')"
                                         :hint="__('contracts.actions.notice_hint.'.$contract->renewal_type->value)" required />
                                <button type="submit" class="btn btn-secondary">{{ $contract->renewal_type === RenewalType::Manual ? __('contracts.actions.record_not_renewing') : __('contracts.actions.record_notice') }}</button>
                            </form>
                        @endif
                        @if (in_array($contract->renewal_type, [RenewalType::Fixed, RenewalType::Manual], true) && $contract->status->isRunning())
                            <form method="POST" action="{{ route('contracts.renew', $contract) }}" class="space-y-2">
                                @csrf
                                <x-field name="end_date" id="renew-end-date" type="date" :label="__('contracts.actions.new_end_date')"
                                         :value="$contract->end_date?->addYear()->toDateString()" :hint="__('contracts.actions.renew_hint')" required />
                                <button type="submit" class="btn btn-secondary">{{ __('contracts.actions.renew') }}</button>
                            </form>
                        @endif
                    </div>
                    <div class="mt-6 flex flex-wrap gap-2 border-t border-slate-200 pt-4">
                        @if ($contract->status->isRunning())
                            <form method="POST" action="{{ route('contracts.end', $contract) }}" data-confirm="{{ __('contracts.actions.end_confirm') }}">
                                @csrf
                                <button type="submit" class="btn btn-secondary">{{ __('contracts.actions.end') }}</button>
                            </form>
                        @endif
                        @if (in_array($contract->status, [ContractStatus::NoticeGiven, ContractStatus::Ended], true))
                            <form method="POST" action="{{ route('contracts.reopen', $contract) }}">
                                @csrf
                                <button type="submit" class="btn btn-secondary">{{ __('contracts.actions.reopen') }}</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('contracts.archive', $contract) }}">
                            @csrf
                            <button type="submit" class="btn btn-secondary">{{ __('contracts.actions.archive') }}</button>
                        </form>
                    </div>
                </section>
            @endif

            <section class="card card-body" aria-labelledby="details-heading">
                <h2 id="details-heading" class="mb-4">{{ __('contracts.show.details') }}</h2>
                <dl class="dl-grid">
                    <dt>{{ __('contracts.fields.partner') }}</dt>
                    <dd>
                        @if ($contract->partner)
                            <a href="{{ route('partners.show', $contract->partner) }}">{{ $contract->partner->name }}</a>
                            @if ($contract->partner->contact_person)<br><span class="text-slate-600">{{ $contract->partner->contact_person }}</span>@endif
                            @if ($contract->partner->email)<br><a href="mailto:{{ $contract->partner->email }}">{{ $contract->partner->email }}</a>@endif
                            @if ($contract->partner->phone)<br><span>{{ $contract->partner->phone }}</span>@endif
                        @else
                            –
                        @endif
                    </dd>
                    <dt>{{ __('contracts.fields.owner') }}</dt><dd>{{ $contract->owner?->name ?? '–' }}</dd>
                    <dt>{{ __('contracts.fields.value_amount') }}</dt>
                    <dd>{{ Format::money($contract->value_amount, $contract->value_currency) }}@if ($contract->value_period) <span class="text-slate-600">({{ $contract->value_period->label() }})</span>@endif</dd>
                    <dt>{{ __('contracts.fields.notes') }}</dt>
                    <dd class="whitespace-pre-line">{{ $contract->notes ?: '–' }}</dd>
                    <dt>{{ __('contracts.show.created') }}</dt>
                    <dd>{{ Format::date($contract->created_at) }}@if ($contract->creator) · {{ $contract->creator->name }}@endif</dd>
                    @if ($contract->source_app)
                        <dt>{{ __('contracts.show.source') }}</dt>
                        <dd data-contract-source>
                            @if ($contract->source_url)
                                <a href="{{ $contract->source_url }}" target="_blank" rel="noopener noreferrer">{{ $contract->sourceText() }} <span class="sr-only">{{ __('app.opens_new_tab') }}</span><span aria-hidden="true">↗</span></a>
                            @else
                                {{ $contract->sourceText() }}
                            @endif
                        </dd>
                    @endif
                </dl>
            </section>
        </div>

        <div class="space-y-6">
            <section class="card card-body" aria-labelledby="reminders-heading">
                <h2 id="reminders-heading" class="mb-3">{{ __('contracts.form.reminders') }}</h2>
                @if (! $settings->email_reminders_enabled)
                    <p class="alert-warning alert mb-3">{{ __('contracts.show.reminders_disabled') }}</p>
                @endif
                <p class="text-sm">
                    @if ($offsets === [])
                        {{ __('contracts.show.no_reminders') }}
                    @else
                        {{ __('contracts.show.reminder_days', ['days' => implode(', ', $offsets)]) }}
                        @if ($contract->reminder_days === null)<span class="text-slate-600">({{ __('contracts.show.default') }})</span>@endif
                    @endif
                </p>
                <p class="mt-2 text-sm text-slate-600">
                    {{ __('contracts.show.recipients') }}:
                    {{ $recipients === [] ? __('contracts.show.no_recipients') : implode(', ', array_map(fn ($r) => $r->user?->name ?? $r->email, $recipients)) }}
                </p>
                <h3 class="mt-4 text-sm font-semibold">{{ __('contracts.show.history') }}</h3>
                @if ($deliveries->isEmpty())
                    <p class="mt-1 text-sm text-slate-600">{{ __('contracts.show.history_empty') }}</p>
                @else
                    <ul class="mt-2 space-y-2 text-sm">
                        @foreach ($deliveries as $delivery)
                            <li>
                                <span class="font-medium">{{ $delivery->deadline_type->label() }} {{ Format::date($delivery->deadline_on) }}</span>
                                <span class="text-slate-600">· {{ trans_choice('contracts.show.days_before', $delivery->offset_days, ['count' => $delivery->offset_days]) }}</span><br>
                                <span class="text-slate-600">{{ $delivery->recipient }} · {{ Format::date($delivery->sent_at ?? $delivery->created_at) }}</span>
                                <span class="badge {{ $delivery->status === 'sent' ? 'bg-emerald-50 text-emerald-800 ring-emerald-200' : 'bg-red-50 text-red-800 ring-red-200' }}">{{ __('contracts.show.delivery.'.$delivery->status) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card card-body" aria-labelledby="documents-heading">
                <h2 id="documents-heading" class="mb-3">{{ __('contracts.form.documents') }}</h2>
                @if ($contract->documents->isEmpty())
                    <p class="text-sm text-slate-600">{{ __('contracts.show.no_documents') }}</p>
                @else
                    <ul class="space-y-2 text-sm">
                        @foreach ($contract->documents as $document)
                            <li>
                                <span class="font-medium">{{ $document->label }}</span><br>
                                @if ($document->isLink())
                                    <a href="{{ $document->location }}" rel="noopener noreferrer" target="_blank" class="break-all">{{ $document->location }}</a>
                                @else
                                    <span class="break-all text-slate-600">{{ $document->location }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($canEdit && $contract->isArchived())
                <form method="POST" action="{{ route('contracts.restore', $contract) }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary w-full">{{ __('contracts.actions.restore') }}</button>
                </form>
            @endif
            @can('delete', $contract)
                <form method="POST" action="{{ route('contracts.destroy', $contract) }}" data-confirm="{{ __('contracts.delete_confirm') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger w-full">{{ __('contracts.delete') }}</button>
                </form>
            @endcan
        </div>
    </div>
</x-app-layout>
