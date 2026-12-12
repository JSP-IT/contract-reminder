@php($editing = $partner->exists)
<x-app-layout :title="$editing ? __('partners.edit') : __('partners.new')">
    <x-page-header :title="$editing ? __('partners.edit') : __('partners.new')" />
    <x-error-summary />
    @if (! $editing && ($directory ?? false))
        {{-- Find in another app: the directory of SUITE_DIRECTORY_URL, normally Quotation Calculator's customers. --}}
        <section class="card card-body mb-6 space-y-4" aria-labelledby="lookup-title" data-directory-lookup>
            <h2 id="lookup-title">{{ __('partners.lookup.title') }}</h2>
            <form method="GET" action="{{ route('partners.create') }}" class="flex flex-wrap items-end gap-3" role="search" aria-labelledby="lookup-title">
                <x-field name="lookup" type="search" :label="__('partners.lookup.label')" :value="$lookup" :hint="__('partners.lookup.help')" maxlength="100" autocomplete="off" class="min-w-64 flex-1" />
                <button type="submit" class="btn btn-secondary">{{ __('partners.lookup.search') }}</button>
            </form>
            @if ($result !== null)
                @if ($result->state === \App\Directory\DirectoryResult::SIGN_IN)
                    <div class="alert-warning alert" role="status">
                        <p>{{ __('partners.lookup.sign_in') }}</p>
                        <a href="{{ route('oidc.login', ['next' => route('partners.create', ['lookup' => $lookup], false)]) }}" class="btn btn-secondary btn-sm mt-2">{{ __('partners.lookup.sign_in_link') }}</a>
                    </div>
                @elseif (! $result->ok())
                    <div class="alert-warning alert" role="status">
                        <p>{{ __('partners.lookup.errors.'.$result->state) }}</p>
                        @if ($result->state === \App\Directory\DirectoryResult::UNREACHABLE)
                            <a href="{{ route('partners.create', ['lookup' => $lookup]) }}" class="btn btn-secondary btn-sm mt-2">{{ __('partners.lookup.retry') }}</a>
                        @endif
                    </div>
                @elseif ($picked !== null)
                    <p class="alert-success alert" role="status">{{ __('partners.lookup.filled', ['app' => $result->appName]) }}</p>
                @else
                    @if ($pickMissing)
                        <p class="alert-warning alert" role="status">{{ __('partners.lookup.gone') }}</p>
                    @endif
                    <p class="sr-only" role="status">{{ __('partners.lookup.count', ['count' => count($result->entries), 'app' => $result->appName]) }}</p>
                    @if ($result->entries === [])
                        <p class="text-sm text-slate-600">{{ __('partners.lookup.none', ['app' => $result->appName]) }}</p>
                    @else
                        <ul class="divide-y divide-slate-100" aria-label="{{ __('partners.lookup.results', ['app' => $result->appName]) }}">
                            @foreach ($result->entries as $entry)
                                <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm" data-directory-entry>
                                    <div>
                                        <p class="font-medium">{{ $entry->name }}</p>
                                        @if ($entry->meta() !== '')
                                            <p class="text-slate-600">{{ $entry->meta() }}</p>
                                        @endif
                                    </div>
                                    <a href="{{ route('partners.create', ['lookup' => $lookup, 'pick' => $entry->id]) }}" class="btn btn-secondary btn-sm"
                                       aria-label="{{ __('partners.lookup.use_named', ['name' => $entry->name]) }}">{{ __('partners.lookup.use') }}</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            @endif
        </section>
    @endif
    <form method="POST" action="{{ $editing ? route('partners.update', $partner) : route('partners.store') }}" class="card card-body space-y-4" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        @if (! $editing && old('source_app', $partner->source_app) !== null)
            <input type="hidden" name="source_app" value="{{ old('source_app', $partner->source_app) }}">
            <input type="hidden" name="source_title" value="{{ old('source_title', $partner->source_title) }}">
            <input type="hidden" name="source_url" value="{{ old('source_url', $partner->source_url) }}">
        @endif
        @if ($partner->source_app !== null)
            <p class="text-sm text-slate-600" data-partner-source>
                {{ __('partners.source') }}:
                @if ($partner->source_url)
                    <a href="{{ $partner->source_url }}" target="_blank" rel="noopener noreferrer">{{ $partner->sourceText() }} <span class="sr-only">{{ __('app.opens_new_tab') }}</span><span aria-hidden="true">↗</span></a>
                @else
                    {{ $partner->sourceText() }}
                @endif
            </p>
        @endif
        <div class="grid gap-4 md:grid-cols-2">
            <x-field name="name" :label="__('partners.fields.name')" :value="$partner->name" required maxlength="200" class="md:col-span-2" />
            <x-field name="business_id" :label="__('partners.fields.business_id')" :value="$partner->business_id" maxlength="50" />
            <x-field name="contact_person" :label="__('partners.fields.contact_person')" :value="$partner->contact_person" maxlength="150" />
            <x-field name="email" type="email" :label="__('partners.fields.email')" :value="$partner->email" maxlength="255" />
            <x-field name="phone" type="tel" :label="__('partners.fields.phone')" :value="$partner->phone" maxlength="50" />
            <x-field name="website" type="url" :label="__('partners.fields.website')" :value="$partner->website" maxlength="255" placeholder="https://" />
            <x-field name="address" type="textarea" :label="__('partners.fields.address')" :value="$partner->address" rows="3" maxlength="500" />
            <x-field name="notes" type="textarea" :label="__('partners.fields.notes')" :value="$partner->notes" rows="3" maxlength="5000" class="md:col-span-2" />
        </div>
        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary">{{ __('app.save') }}</button>
            <a href="{{ $editing ? route('partners.show', $partner) : route('partners.index') }}" class="btn btn-secondary">{{ __('app.cancel') }}</a>
        </div>
    </form>
</x-app-layout>
