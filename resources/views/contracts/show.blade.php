@php
    use App\Documents\SuiteDocuments;
    use App\Enums\ContractStatus;
    use App\Enums\RenewalType;
    use App\Support\Format;
    use App\Tasks\SuiteTasks;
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

    @foreach ($cleared as $task)
        <p class="alert-success alert mb-6" role="status" data-review-cleared>{{ __('tasks.review_cleared', ['date' => Format::date($task->deadline_on), 'app' => $task->appName()]) }}</p>
    @endforeach
    @if ($taskGone)
        <p class="alert-warning alert mb-6" role="status">{{ __('tasks.gone') }}</p>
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
                            @php($key = SuiteTasks::key($deadline))
                            @php($sent = $contract->deadlineTasks->filter(fn ($t) => $t->deadlineKey() === $key))
                            <li id="deadline-{{ $key }}" class="px-5 py-3 urgency-bar-{{ $deadline->urgency($today)->value }}">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <p class="font-medium">{{ $deadline->type->label() }}: <time datetime="{{ Format::iso($deadline->date) }}">{{ Format::date($deadline->date) }}</time></p>
                                        <p class="text-sm text-slate-600">{{ __('contracts.show.deadline_help.'.$deadline->type->value) }}</p>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-urgency :deadline="$deadline" :today="$today" />
                                        @if (in_array($key, $sendable, true))
                                            <a href="{{ route('contracts.show', ['contract' => $contract, 'task' => $key]) }}#send-task" class="btn btn-secondary btn-sm" data-send-task="{{ $key }}"
                                               aria-label="{{ __('tasks.send_label', ['deadline' => __('tasks.deadline', ['type' => $deadline->type->label(), 'date' => Format::date($deadline->date)])]) }}">{{ __('tasks.send') }}</a>
                                        @endif
                                    </div>
                                </div>
                                @if ($sent->isNotEmpty())
                                    <ul class="mt-2 space-y-1">
                                        @foreach ($sent as $task)
                                            <x-sent-task :task="$task" />
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @php($current = array_map(fn ($d) => SuiteTasks::key($d), $schedule->deadlines))
                @php($earlier = $contract->deadlineTasks->reject(fn ($t) => in_array($t->deadlineKey(), $current, true))->sortByDesc('deadline_on'))
                @if ($earlier->isNotEmpty())
                    <div class="border-t border-slate-200 px-5 py-4" data-earlier-tasks>
                        <h3 class="text-sm font-semibold">{{ __('tasks.earlier') }}</h3>
                        <ul class="mt-2 space-y-2">
                            @foreach ($earlier as $task)
                                <x-sent-task :task="$task" :with-deadline="true" />
                            @endforeach
                        </ul>
                    </div>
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

            @if ($sending !== null && $targets !== null)
                @php($sendingKey = SuiteTasks::key($sending))
                @php($sentTo = $contract->deadlineTasks->filter(fn ($t) => $t->deadlineKey() === $sendingKey)->pluck('app')->all())
                @php($failure = session('task_failure'))
                <section id="send-task" class="card card-body space-y-4" aria-labelledby="send-task-heading" data-send-task-panel>
                    <div>
                        <h2 id="send-task-heading">{{ __('tasks.title') }}</h2>
                        <p class="mt-1 font-medium">{{ __('tasks.deadline', ['type' => $sending->type->label(), 'date' => Format::date($sending->date)]) }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ __('tasks.intro') }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ __('tasks.finishes.'.($sending->type === \App\Enums\DeadlineType::Review ? 'review' : 'other')) }}</p>
                    </div>
                    @if ($contract->is_confidential)
                        <p class="alert-warning alert">{{ __('tasks.confidential') }}</p>
                    @endif
                    @if ($targets->signIn || (is_array($failure) && $failure['state'] === SuiteTasks::SIGN_IN))
                        <div class="alert-warning alert" role="status">
                            <p>{{ __('tasks.sign_in') }}</p>
                            <a href="{{ route('oidc.login', ['next' => route('contracts.show', ['contract' => $contract, 'task' => $sendingKey], false)]) }}" class="btn btn-secondary btn-sm mt-2">{{ __('tasks.sign_in_link') }}</a>
                        </div>
                    @elseif (is_array($failure))
                        <p class="alert-error alert" role="alert">{{ match ($failure['state']) {
                            'choose' => __('tasks.choose'),
                            SuiteTasks::FORBIDDEN => __('tasks.errors.forbidden', ['app' => $failure['app']]),
                            SuiteTasks::NOT_FOUND => __('tasks.errors.not_found', ['app' => $failure['app']]),
                            default => __('tasks.errors.failed', ['app' => $failure['app']]),
                        } }}</p>
                    @endif
                    @foreach ($targets->unreachable() as $source)
                        <p class="alert-info alert" role="status">{{ __('tasks.unavailable', ['app' => $source->name]) }}</p>
                    @endforeach
                    @if (! $targets->signIn && $targets->usable() === [] && $targets->unreachable() === [])
                        <p class="text-sm">{{ __('tasks.none') }}</p>
                    @endif
                    @if ($targets->usable() !== [])
                        <form method="POST" action="{{ route('contracts.tasks.store', $contract) }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="deadline" value="{{ $sendingKey }}">
                            @foreach ($targets->usable() as $source)
                                <fieldset class="space-y-2" data-task-source="{{ $source->app }}">
                                    <legend class="label">{{ $source->name }}</legend>
                                    @if (in_array($source->app, $sentTo, true))
                                        <p class="hint">{{ __('tasks.already_sent') }}</p>
                                    @endif
                                    @foreach ($source->targets as $target)
                                        @php($value = $source->app.'/'.$target['id'])
                                        <label class="flex items-start gap-2 text-sm">
                                            <input type="radio" name="target" value="{{ $value }}" class="mt-1" required @checked(count($targets->usable()) === 1 && count($source->targets) === 1)>
                                            <span>
                                                <span class="font-medium">{{ $target['title'] }}</span>
                                                @if ($target['detail'] !== '')
                                                    <span class="block text-slate-600">{{ $target['detail'] }}</span>
                                                @endif
                                            </span>
                                        </label>
                                    @endforeach
                                </fieldset>
                            @endforeach
                            <div class="flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-primary">{{ __('tasks.confirm') }}</button>
                                <a href="{{ route('contracts.show', $contract) }}#deadline-{{ $sendingKey }}" class="btn btn-secondary">{{ __('app.cancel') }}</a>
                            </div>
                        </form>
                    @else
                        <a href="{{ route('contracts.show', $contract) }}#deadline-{{ $sendingKey }}" class="btn btn-secondary">{{ __('app.cancel') }}</a>
                    @endif
                </section>
            @endif

            @if ($canInvoice)
                @include('contracts.invoices')
            @endif

            @if ($documentTargets !== null)
                @php($docFailure = session('document_failure'))
                @php($docApp = $documentTargets->name)
                @php($oldKey = old('key'))
                @php($formKey = is_string($oldKey) && preg_match(SuiteDocuments::FORM_KEY, $oldKey) === 1 ? $oldKey : SuiteDocuments::newFormKey())
                <section id="add-document" class="card card-body space-y-4" aria-labelledby="add-document-heading" data-add-document-panel>
                    <div>
                        <h2 id="add-document-heading">{{ __('tracked.add', ['app' => $docApp]) }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ __('tracked.intro', ['app' => $docApp]) }}</p>
                    </div>
                    @if ($contract->is_confidential)
                        <p class="alert-warning alert">{{ __('tracked.confidential', ['app' => $docApp]) }}</p>
                    @endif
                    @if ($documentTargets->state === SuiteTasks::SIGN_IN || (is_array($docFailure) && $docFailure['state'] === SuiteTasks::SIGN_IN))
                        <div class="alert-warning alert" role="status">
                            <p>{{ __('tracked.sign_in') }}</p>
                            <a href="{{ route('oidc.login', ['next' => route('contracts.show', ['contract' => $contract, 'document' => 'add'], false)]) }}" class="btn btn-secondary btn-sm mt-2">{{ __('tasks.sign_in_link') }}</a>
                        </div>
                    @elseif (is_array($docFailure))
                        <div class="alert-error alert" role="alert">
                            <p>{{ match ($docFailure['state']) {
                                SuiteTasks::FORBIDDEN => __('tracked.errors.forbidden', ['app' => $docApp]),
                                SuiteTasks::NOT_FOUND => __('tracked.errors.not_found', ['app' => $docApp]),
                                SuiteTasks::UNSUPPORTED => __('tracked.errors.unsupported', ['app' => $docApp]),
                                SuiteDocuments::REJECTED => __('tracked.errors.rejected', ['app' => $docApp]),
                                SuiteDocuments::REUSED => __('tracked.errors.reused', ['app' => $docApp]),
                                default => __('tracked.errors.failed', ['app' => $docApp]),
                            } }}</p>
                            @if (($docFailure['issues'] ?? []) !== [])
                                <ul class="mt-1 list-disc pl-5">
                                    @foreach ($docFailure['issues'] as $issue)
                                        <li>{{ $issue }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endif
                    @if ($documentTargets->state === SuiteTasks::FORBIDDEN)
                        <p class="alert-info alert" role="status">{{ __('tracked.errors.forbidden', ['app' => $docApp]) }}</p>
                    @elseif ($documentTargets->state === SuiteTasks::UNSUPPORTED)
                        <p class="alert-info alert" role="status">{{ __('tracked.errors.unsupported', ['app' => $docApp]) }}</p>
                    @elseif ($documentTargets->state === SuiteTasks::UNREACHABLE)
                        <p class="alert-info alert" role="status">{{ __('tracked.unavailable', ['app' => $docApp]) }}</p>
                    @elseif ($documentTargets->state === SuiteTasks::OK && ! $documentTargets->usable())
                        <p class="text-sm">{{ __('tracked.none_allowed', ['app' => $docApp]) }}</p>
                    @endif
                    @if ($documentTargets->usable())
                        <form method="POST" action="{{ route('contracts.tracked-documents.store', $contract) }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="key" value="{{ $formKey }}">
                            @error('key')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                            <x-field name="title" :label="__('tracked.name')" :hint="__('tracked.name_hint')" maxlength="200" required />
                            <fieldset class="space-y-2" @error('target') aria-describedby="f-target-error" @enderror>
                                <legend class="label">{{ __('tracked.category') }} <span class="text-red-700" aria-hidden="true">*</span></legend>
                                @foreach ($documentTargets->targets as $target)
                                    <label class="flex items-start gap-2 text-sm">
                                        <input type="radio" name="target" value="{{ $target['id'] }}" class="mt-1" required
                                               @checked(old('target') === $target['id'] || (old('target') === null && count($documentTargets->targets) === 1))>
                                        <span>
                                            <span class="font-medium">{{ $target['title'] }}</span>
                                            @if ($target['detail'] !== '')
                                                <span class="block text-slate-600">{{ $target['detail'] }}</span>
                                            @endif
                                        </span>
                                    </label>
                                @endforeach
                                @error('target')
                                    <p id="f-target-error" class="field-error">{{ $message }}</p>
                                @enderror
                            </fieldset>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-field name="identifier" :label="__('tracked.identifier')" maxlength="200" />
                                <x-field name="expiry_date" type="date" :label="__('tracked.expiry')" :hint="__('tracked.expiry_hint')" />
                            </div>
                            <x-field name="owner" :label="__('tracked.owner')" :hint="__('tracked.owner_hint')" :value="$contract->partner?->name" maxlength="200" />
                            <div class="flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-primary">{{ __('tracked.confirm') }}</button>
                                <a href="{{ route('contracts.show', $contract) }}#tracked-documents" class="btn btn-secondary">{{ __('app.cancel') }}</a>
                            </div>
                        </form>
                    @else
                        <a href="{{ route('contracts.show', $contract) }}#tracked-documents" class="btn btn-secondary">{{ __('app.cancel') }}</a>
                    @endif
                </section>
            @endif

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
                    <dd>{{ Format::money($contract->value_amount, $contract->value_currency) }}@if ($contract->value_period) <span class="text-slate-600">({{ $contract->value_period->label() }})</span>@endif
                        @if ($contract->value_amount !== null)
                            <br><span class="text-slate-600" data-contract-value-terms>{{ $contract->value_direction->label() }}@if ($contract->value_vat_rate !== null) · {{ __('contracts.show.vat_rate', ['rate' => Format::percent($contract->value_vat_rate)]) }}@endif</span>
                        @endif
                    </dd>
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
                @if (\App\Support\IsolatedMode::on())
                    <p class="alert-info alert mb-3">{{ __('contracts.show.reminders_isolated') }}</p>
                @elseif (! $settings->email_reminders_enabled)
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

            @if (SuiteDocuments::enabled() || $contract->trackedDocuments->isNotEmpty())
                <section id="tracked-documents" class="card card-body" aria-labelledby="tracked-documents-heading" data-tracked-documents>
                    <h2 id="tracked-documents-heading" class="mb-1">{{ __('tracked.title') }}</h2>
                    <p class="mb-3 text-sm text-slate-600">{{ __('tracked.help', ['app' => SuiteDocuments::appName()]) }}</p>
                    @if ($contract->trackedDocuments->isEmpty())
                        <p class="text-sm text-slate-600">{{ __('tracked.empty') }}</p>
                    @else
                        <ul class="space-y-3">
                            @foreach ($contract->trackedDocuments->sortBy(fn ($d) => ($d->expiry_on?->toDateString() ?? '9999-99-99').':'.str_pad((string) $d->id, 12, '0', STR_PAD_LEFT)) as $tracked)
                                <x-tracked-document :document="$tracked" :contract="$contract" :can-remove="$canEdit && ! $contract->isArchived()" :today="$today" />
                            @endforeach
                        </ul>
                    @endif
                    @if ($canAddDocuments)
                        <a href="{{ route('contracts.show', ['contract' => $contract, 'document' => 'add']) }}#add-document" class="btn btn-secondary btn-sm mt-3" data-add-document>{{ __('tracked.add', ['app' => SuiteDocuments::appName()]) }}</a>
                    @endif
                </section>
            @endif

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
