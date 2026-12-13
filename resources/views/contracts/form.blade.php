@php
    $editing = $contract->exists;
    $title = $editing ? __('contracts.edit_title', ['title' => $contract->title]) : __('contracts.new');
    $reminderMode = old('reminders', $contract->reminder_days === null ? 'default' : ($contract->reminder_days === '' ? 'none' : 'custom'));
    $documentRows = old('documents', $contract->documents->map(fn ($d) => ['label' => $d->label, 'location' => $d->location])->all());
    $documentRows = array_values($documentRows);
    // The saved documents and at least one empty row, three rows in all for a new contract.
    $rowCount = min(max(3, count($documentRows) + 1), \App\Http\Requests\ContractRequest::MAX_DOCUMENTS);
    while (count($documentRows) < $rowCount) {
        $documentRows[] = ['label' => '', 'location' => ''];
    }
    $enumOptions = fn (string $enum) => collect($enum::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
@endphp
<x-app-layout :title="$title">
    <x-page-header :title="$title" :subtitle="__('contracts.form.intro')" />
    <x-error-summary />

    <form method="POST" action="{{ $editing ? route('contracts.update', $contract) : route('contracts.store') }}" class="space-y-6" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card card-body" aria-labelledby="sec-basics">
            <h2 id="sec-basics" class="mb-4">{{ __('contracts.form.basics') }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <x-field name="title" :label="__('contracts.fields.title')" :value="$contract->title" required maxlength="200" class="md:col-span-2" />
                <x-field name="reference" :label="__('contracts.fields.reference')" :value="$contract->reference" maxlength="100" :hint="__('contracts.form.reference_hint')" />
                <div>
                    <x-select name="partner_id" :label="__('contracts.fields.partner')" :value="$contract->partner_id" :placeholder="__('contracts.form.no_partner')"
                              :options="$partners->pluck('name', 'id')->all()" />
                    @can('create', \App\Models\Partner::class)
                        <p class="hint"><a href="{{ route('partners.create') }}">{{ __('contracts.form.new_partner') }}</a></p>
                    @endcan
                </div>
                <x-select name="category_id" :label="__('contracts.fields.category')" :value="$contract->category_id" :placeholder="__('contracts.form.no_category')"
                          :options="$categories->pluck('name', 'id')->all()" />
                <x-select name="owner_id" :label="__('contracts.fields.owner')" :value="$contract->owner_id" :placeholder="__('contracts.form.no_owner')"
                          :options="$owners->pluck('name', 'id')->all()" :hint="__('contracts.form.owner_hint')" />
                <div class="md:col-span-2">
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="is_confidential" value="1" class="mt-0.5 h-4 w-4" @checked(old('is_confidential', $contract->is_confidential))>
                        <span><span class="font-medium">{{ __('contracts.fields.is_confidential') }}</span><br><span class="text-slate-600">{{ __('contracts.form.confidential_hint') }}</span></span>
                    </label>
                </div>
            </div>
        </section>

        <section class="card card-body" aria-labelledby="sec-term">
            <h2 id="sec-term" class="mb-1">{{ __('contracts.form.term') }}</h2>
            <p class="mb-4 text-sm text-slate-600">{{ __('contracts.form.term_intro') }}</p>
            <div class="grid gap-4 md:grid-cols-2">
                <x-select name="renewal_type" :label="__('contracts.fields.renewal_type')" :value="$contract->renewal_type" required
                          :options="$enumOptions(\App\Enums\RenewalType::class)" class="md:col-span-2" aria-describedby="renewal-help" />
                <ul id="renewal-help" class="grid gap-2 text-xs text-slate-600 md:col-span-2 md:grid-cols-2">
                    @foreach (\App\Enums\RenewalType::cases() as $type)
                        <li><span class="font-semibold text-slate-800">{{ $type->label() }}:</span> {{ __('contracts.form.renewal_help.'.$type->value) }}</li>
                    @endforeach
                </ul>
                <x-field name="start_date" type="date" :label="__('contracts.fields.start_date')" :value="$contract->start_date?->toDateString()" required />
                <div data-show-when="renewal_type" data-show-values="fixed automatic manual">
                    <x-field name="end_date" type="date" :label="__('contracts.fields.end_date')" :value="$contract->end_date?->toDateString()"
                             :hint="__('contracts.form.end_date_hint')" />
                </div>
                <div data-show-when="renewal_type" data-show-values="automatic">
                    <x-field name="renewal_period_months" type="number" min="1" max="120" :label="__('contracts.fields.renewal_period_months')"
                             :value="$contract->renewal_period_months" :hint="__('contracts.form.renewal_period_hint')" />
                </div>
                <fieldset data-show-when="renewal_type" data-show-values="automatic manual indefinite">
                    <legend class="label">{{ __('contracts.fields.notice_period') }}</legend>
                    <div class="flex gap-2">
                        <div class="w-28">
                            <label for="f-notice_period" class="sr-only">{{ __('contracts.form.notice_amount') }}</label>
                            <input id="f-notice_period" type="number" name="notice_period" min="1" max="999" class="input"
                                   value="{{ old('notice_period', $contract->notice_period) }}" @error('notice_period') aria-invalid="true" @enderror aria-describedby="notice-hint">
                        </div>
                        <div class="flex-1">
                            <label for="f-notice_unit" class="sr-only">{{ __('contracts.form.notice_unit') }}</label>
                            <select id="f-notice_unit" name="notice_unit" class="input" @error('notice_unit') aria-invalid="true" @enderror>
                                <option value="">–</option>
                                @foreach (\App\Enums\NoticeUnit::cases() as $unit)
                                    <option value="{{ $unit->value }}" @selected(old('notice_unit', $contract->notice_unit?->value) === $unit->value)>{{ __('enums.notice_unit_name.'.$unit->value) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <p id="notice-hint" class="hint">{{ __('contracts.form.notice_hint') }}</p>
                    @error('notice_period') <p class="field-error">{{ $message }}</p> @enderror
                    @error('notice_unit') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>
                <x-field name="review_date" type="date" :label="__('contracts.fields.review_date')" :value="$contract->review_date?->toDateString()"
                         :hint="__('contracts.form.review_hint')" />
            </div>
        </section>

        <section class="card card-body" aria-labelledby="sec-reminders">
            <h2 id="sec-reminders" class="mb-4">{{ __('contracts.form.reminders') }}</h2>
            <fieldset>
                <legend class="label">{{ __('contracts.form.reminder_days') }}</legend>
                <div class="space-y-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="reminders" value="default" class="h-4 w-4" @checked($reminderMode === 'default')>
                        {{ __('contracts.form.reminders_default', ['days' => implode(', ', $settings->reminderOffsets())]) }}
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="radio" name="reminders" value="custom" class="h-4 w-4" @checked($reminderMode === 'custom')>
                        {{ __('contracts.form.reminders_custom') }}
                    </label>
                    <div data-show-when="reminders" data-show-values="custom" class="pl-6">
                        <x-field name="reminder_days" :label="__('contracts.form.reminder_days_custom')" :value="$contract->reminder_days"
                                 :hint="__('contracts.form.reminder_days_hint')" placeholder="60, 30, 7" />
                    </div>
                    <label class="flex items-center gap-2">
                        <input type="radio" name="reminders" value="none" class="h-4 w-4" @checked($reminderMode === 'none')>
                        {{ __('contracts.form.reminders_none') }}
                    </label>
                </div>
            </fieldset>
            <x-field name="notify_emails" :label="__('contracts.fields.notify_emails')" :value="$contract->notify_emails" class="mt-4"
                     :hint="__('contracts.form.notify_hint')" />
        </section>

        <section class="card card-body" aria-labelledby="sec-value">
            <h2 id="sec-value" class="mb-4">{{ __('contracts.form.value') }}</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <x-field name="value_amount" inputmode="decimal" :label="__('contracts.fields.value_amount')" :value="$contract->value_amount"
                         :hint="__('contracts.form.value_hint')" />
                <x-field name="value_currency" :label="__('contracts.fields.value_currency')" :value="$contract->value_currency ?? config('app.currency')" maxlength="3" />
                <x-select name="value_period" :label="__('contracts.fields.value_period')" :value="$contract->value_period" :placeholder="'–'"
                          :options="$enumOptions(\App\Enums\ValuePeriod::class)" />
                <x-field name="value_vat_rate" inputmode="decimal" :label="__('contracts.fields.value_vat_rate')" :value="$contract->value_vat_rate"
                         :hint="__('contracts.form.value_vat_rate_hint')" />
                <x-select name="value_direction" :label="__('contracts.fields.value_direction')" :value="$contract->value_direction" class="md:col-span-2"
                          :options="$enumOptions(\App\Enums\ValueDirection::class)" :hint="__('contracts.form.value_direction_hint')" />
            </div>
        </section>

        <section class="card card-body" aria-labelledby="sec-documents">
            <h2 id="sec-documents" class="mb-1">{{ __('contracts.form.documents') }}</h2>
            <p class="mb-4 text-sm text-slate-600">{{ __('contracts.form.documents_intro') }}</p>
            <div class="space-y-3">
                @foreach ($documentRows as $i => $doc)
                    <div class="grid gap-2 md:grid-cols-[1fr_2fr]">
                        <x-field name="documents[{{ $i }}][label]" :label="__('contracts.form.document_label', ['n' => $i + 1])" :value="$doc['label'] ?? ''" maxlength="150" />
                        <x-field name="documents[{{ $i }}][location]" :label="__('contracts.form.document_location', ['n' => $i + 1])" :value="$doc['location'] ?? ''" maxlength="1000"
                                 :placeholder="__('contracts.form.document_placeholder')" />
                    </div>
                @endforeach
            </div>
        </section>

        <section class="card card-body" aria-labelledby="sec-notes">
            <h2 id="sec-notes" class="mb-4">{{ __('contracts.fields.notes') }}</h2>
            <x-field name="notes" type="textarea" :label="__('contracts.fields.notes')" :value="$contract->notes" rows="5" maxlength="10000" />
        </section>

        <p class="text-xs text-slate-600">{{ __('contracts.disclaimer') }}</p>
        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary">{{ $editing ? __('app.save') : __('contracts.create') }}</button>
            <a href="{{ $editing ? route('contracts.show', $contract) : route('contracts.index') }}" class="btn btn-secondary">{{ __('app.cancel') }}</a>
        </div>
    </form>
</x-app-layout>
