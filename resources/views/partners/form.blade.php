@php($editing = $partner->exists)
<x-app-layout :title="$editing ? __('partners.edit') : __('partners.new')">
    <x-page-header :title="$editing ? __('partners.edit') : __('partners.new')" />
    <x-error-summary />
    <form method="POST" action="{{ $editing ? route('partners.update', $partner) : route('partners.store') }}" class="card card-body space-y-4" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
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
