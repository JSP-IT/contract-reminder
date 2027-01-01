<x-app-layout :title="__('app.nav.partners')">
    <x-page-header :title="__('partners.title')" :subtitle="__('partners.subtitle')">
        @can('create', \App\Models\Partner::class)
            <x-slot:actions>
                <a href="{{ route('partners.create') }}" class="btn btn-primary"><span aria-hidden="true">+</span> {{ __('partners.new') }}</a>
            </x-slot:actions>
        @endcan
    </x-page-header>
    <form method="GET" action="{{ route('partners.index') }}" class="card card-body mb-6 flex flex-wrap items-end gap-3" role="search">
        <x-field name="q" type="search" :label="__('contracts.filters.search')" :value="$q" :placeholder="__('partners.search_placeholder')" class="min-w-64 flex-1" />
        <button type="submit" class="btn btn-primary">{{ __('contracts.filters.apply') }}</button>
    </form>
    <div class="card overflow-hidden">
        @if ($partners->isEmpty())
            <p class="px-5 py-8 text-center text-sm text-slate-600">{{ $q === '' ? __('partners.empty') : __('partners.none_found') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <caption class="sr-only">{{ __('partners.title') }}</caption>
                    <thead>
                    <tr>
                        <th scope="col">{{ __('partners.fields.name') }}</th>
                        <th scope="col" class="hidden md:table-cell">{{ __('partners.fields.contact_person') }}</th>
                        <th scope="col" class="hidden md:table-cell">{{ __('partners.fields.email') }}</th>
                        <th scope="col" class="hidden lg:table-cell">{{ __('partners.fields.business_id') }}</th>
                        <th scope="col">{{ __('partners.contracts') }}</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach ($partners as $partner)
                        <tr>
                            <td><a href="{{ route('partners.show', $partner) }}" class="font-medium">{{ $partner->name }}</a></td>
                            <td class="hidden md:table-cell">{{ $partner->contact_person ?? '–' }}</td>
                            <td class="hidden md:table-cell">{{ $partner->email ?? '–' }}</td>
                            <td class="hidden lg:table-cell">{{ $partner->business_id ?? '–' }}</td>
                            <td>{{ $partner->contracts_count }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    {{ $partners->links('components.pagination') }}
</x-app-layout>
