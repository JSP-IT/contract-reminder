<x-app-layout :title="__('partners.link.title')">
    <x-page-header :title="__('partners.link.title')" />
    <section class="card card-body space-y-4" aria-labelledby="link-partner" data-partner-link>
        <h2 id="link-partner">{{ $partner->name }}@if ($partner->business_id) · {{ $partner->business_id }}@endif</h2>
        <p class="text-sm text-slate-600">{{ __('partners.link.about') }}</p>
        <form method="GET" action="{{ route('partners.link', $partner) }}" class="flex flex-wrap items-end gap-3" role="search">
            <x-field name="lookup" type="search" :label="__('partners.lookup.label')" :value="$lookup" maxlength="100" autocomplete="off" class="min-w-64 flex-1" />
            <button type="submit" class="btn btn-secondary">{{ __('partners.lookup.search') }}</button>
        </form>
        @if ($answers !== null)
            @include('partners._found', ['again' => route('partners.link', ['partner' => $partner, 'lookup' => $lookup], false), 'pickMissing' => false])
        @endif
        <p><a href="{{ route('partners.show', $partner) }}" class="btn btn-secondary">{{ __('app.cancel') }}</a></p>
    </section>
</x-app-layout>
