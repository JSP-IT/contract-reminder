@php($editing = $partner->exists)
<x-app-layout :title="$editing ? __('partners.edit') : __('partners.new')">
    <x-page-header :title="$editing ? __('partners.edit') : __('partners.new')" />
    <x-error-summary />
    @if (! $editing && ($directory ?? false))
        {{-- Find in another app: the directories of SUITE_DIRECTORY_URL, normally the customers of Customer Management. --}}
        <section class="card card-body mb-6 space-y-4" aria-labelledby="lookup-title" data-directory-lookup>
            <h2 id="lookup-title">{{ __('partners.lookup.title') }}</h2>
            <form method="GET" action="{{ route('partners.create') }}" class="flex flex-wrap items-end gap-3" role="search" aria-labelledby="lookup-title">
                <x-field name="lookup" type="search" :label="__('partners.lookup.label')" :value="$lookup" :hint="__('partners.lookup.help')" maxlength="100" autocomplete="off" class="min-w-64 flex-1" />
                <button type="submit" class="btn btn-secondary">{{ __('partners.lookup.search') }}</button>
            </form>
            @if ($answers !== null)
                @php($problem = $answers->problem())
                @if ($picked !== null)
                    <p class="alert-success alert" role="status">{{ __('partners.lookup.filled', ['app' => $picked->appName]) }}</p>
                @elseif ($problem !== null)
                    <div class="alert-warning alert" role="status">
                        <p>{{ __($answers->ok() === [] ? 'partners.lookup.errors.'.$problem : 'partners.lookup.partial.'.$problem) }}</p>
                        @if ($problem === \App\Directory\DirectoryResult::SIGN_IN)
                            <a href="{{ route('oidc.login', ['next' => route('partners.create', ['lookup' => $lookup], false)]) }}" class="btn btn-secondary btn-sm mt-2">{{ __('partners.lookup.sign_in_link') }}</a>
                        @elseif ($problem === \App\Directory\DirectoryResult::UNREACHABLE)
                            <a href="{{ route('partners.create', ['lookup' => $lookup]) }}" class="btn btn-secondary btn-sm mt-2">{{ __('partners.lookup.retry') }}</a>
                        @endif
                    </div>
                @endif
                @if ($picked === null)
                    @if ($pickMissing)
                        <p class="alert-warning alert" role="status">{{ __('partners.lookup.gone') }}</p>
                    @endif
                    @foreach ($answers->ok() as $result)
                        <p class="sr-only" role="status">{{ __('partners.lookup.count', ['count' => count($result->entries), 'app' => $result->appName]) }}</p>
                        @if (count($answers->results) > 1)
                            <h3 class="text-sm font-semibold">{{ $result->appName }}</h3>
                        @endif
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
                                        <a href="{{ route('partners.create', ['lookup' => $lookup, 'from' => $result->app, 'pick' => $entry->id]) }}" class="btn btn-secondary btn-sm"
                                           aria-label="{{ __('partners.lookup.use_named', ['name' => $entry->name]) }}">{{ __('partners.lookup.use') }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endforeach
                @endif
            @endif
        </section>
    @endif
    @if (($current ?? null) !== null)
        {{-- The details that the app they were copied from has now. --}}
        @php($app = \App\Support\SuiteApps::name((string) $partner->source_app))
        <div class="{{ $current->ok() ? 'alert-info' : 'alert-warning' }} alert mb-6 space-y-1" role="status" data-partner-current>
            @if ($current->ok())
                @if ($current->entries[0]->mergedFrom !== [])
                    <p>{{ __('partners.current.merged', ['app' => $app, 'name' => $partner->source_title]) }}</p>
                @endif
                @if ($current->entries[0]->archived)
                    <p>{{ __('partners.current.archived', ['app' => $app]) }}</p>
                @endif
                @if ($changed === [])
                    <p>{{ __('partners.current.same', ['app' => $app]) }}</p>
                @else
                    <p>{{ __('partners.current.changed', ['app' => $app, 'fields' => implode(', ', array_map(fn (string $field) => __('partners.fields.'.$field), $changed))]) }}</p>
                @endif
            @else
                <p>{{ __('partners.current.errors.'.$current->state, ['app' => $app]) }}</p>
                @if ($current->state === \App\Directory\DirectoryResult::SIGN_IN)
                    <a href="{{ route('oidc.login', ['next' => route('partners.edit', ['partner' => $partner, 'current' => 1], false)]) }}" class="btn btn-secondary btn-sm mt-2">{{ __('partners.lookup.sign_in_link') }}</a>
                @endif
            @endif
        </div>
    @endif
    <form method="POST" action="{{ $editing ? route('partners.update', $partner) : route('partners.store') }}" class="card card-body space-y-4" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        @php($copied = ! $editing || ($current ?? null)?->ok() ? $partner : null)
        @if (old('source_app', $copied?->source_app) !== null)
            @foreach (['source_app', 'source_id', 'source_title', 'source_url'] as $field)
                <input type="hidden" name="{{ $field }}" value="{{ old($field, $copied?->getAttribute($field)) }}">
            @endforeach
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
