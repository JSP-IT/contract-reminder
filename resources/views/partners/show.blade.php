@php($today = today())
<x-app-layout :title="$partner->name">
    <x-page-header :title="$partner->name">
        <x-slot:actions>
            @can('create', \App\Models\Contract::class)
                <a href="{{ route('contracts.create', ['partner' => $partner->id]) }}" class="btn btn-primary"><span aria-hidden="true">+</span> {{ __('contracts.new') }}</a>
            @endcan
            @can('update', $partner)
                <a href="{{ route('partners.edit', $partner) }}" class="btn btn-secondary">{{ __('app.edit') }}</a>
            @endcan
        </x-slot:actions>
    </x-page-header>
    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card card-body" aria-labelledby="partner-details">
            <h2 id="partner-details" class="mb-4">{{ __('partners.details') }}</h2>
            <dl class="dl-grid">
                <dt>{{ __('partners.fields.business_id') }}</dt><dd>{{ $partner->business_id ?? '–' }}</dd>
                <dt>{{ __('partners.fields.contact_person') }}</dt><dd>{{ $partner->contact_person ?? '–' }}</dd>
                <dt>{{ __('partners.fields.email') }}</dt><dd>@if ($partner->email)<a href="mailto:{{ $partner->email }}">{{ $partner->email }}</a>@else – @endif</dd>
                <dt>{{ __('partners.fields.phone') }}</dt><dd>{{ $partner->phone ?? '–' }}</dd>
                <dt>{{ __('partners.fields.website') }}</dt><dd>@if ($partner->website)<a href="{{ $partner->website }}" rel="noopener noreferrer" target="_blank">{{ $partner->website }}</a>@else – @endif</dd>
                <dt>{{ __('partners.fields.address') }}</dt><dd class="whitespace-pre-line">{{ $partner->address ?? '–' }}</dd>
                <dt>{{ __('partners.fields.notes') }}</dt><dd class="whitespace-pre-line">{{ $partner->notes ?? '–' }}</dd>
                @if ($partner->source_app)
                    <dt>{{ __('partners.source') }}</dt>
                    <dd data-partner-source>
                        @if ($partner->source_url)
                            <a href="{{ $partner->source_url }}" target="_blank" rel="noopener noreferrer">{{ $partner->sourceText() }} <span class="sr-only">{{ __('app.opens_new_tab') }}</span><span aria-hidden="true">↗</span></a>
                        @else
                            {{ $partner->sourceText() }}
                        @endif
                        @if ($partner->source_id !== null && \App\Directory\Directory::enabled() && auth()->user()->can('update', $partner))
                            <a href="{{ route('partners.edit', ['partner' => $partner, 'current' => 1]) }}" class="btn btn-secondary btn-sm mt-2" data-partner-current>{{ __('partners.current.check') }}</a>
                        @endif
                    </dd>
                @endif
            </dl>
            @can('update', $partner)
                @if ($partner->source_id === null && \App\Directory\Directory::enabled())
                    <p class="mt-4"><a href="{{ route('partners.link', $partner) }}" class="btn btn-secondary btn-sm" data-partner-link>{{ __('partners.link.open') }}</a></p>
                @endif
                @if ($partner->source_app !== null)
                    <form method="POST" action="{{ route('partners.link.destroy', $partner) }}" class="mt-4" data-confirm="{{ __('partners.link.remove_confirm') }}" data-partner-unlink>
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-secondary btn-sm">{{ __('partners.link.remove') }}</button>
                    </form>
                @endif
            @endcan
            @can('delete', $partner)
                <form method="POST" action="{{ route('partners.destroy', $partner) }}" class="mt-6" data-confirm="{{ __('partners.delete_confirm') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">{{ __('partners.delete') }}</button>
                </form>
            @endcan
        </section>
        <section class="card lg:col-span-2" aria-labelledby="partner-contracts">
            <h2 id="partner-contracts" class="border-b border-slate-200 px-5 py-4">{{ __('partners.contracts') }}</h2>
            @if ($contracts->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-600">{{ __('partners.no_contracts') }}</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($contracts as $contract)
                        @php($next = $contract->schedule($today)->next())
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                            <div>
                                <a href="{{ route('contracts.show', $contract) }}" class="font-medium">{{ $contract->title }}</a>
                                <x-category-badge :category="$contract->category" class="ml-1" />
                                <p class="text-slate-600">{{ $contract->renewal_type->label() }}@if ($next) · {{ $next->type->label() }} {{ \App\Support\Format::date($next->date) }}@endif</p>
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($next)<x-urgency :deadline="$next" :today="$today" />@endif
                                <x-status-badge :contract="$contract" />
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-app-layout>
