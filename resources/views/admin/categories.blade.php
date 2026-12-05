<x-app-layout :title="__('app.nav.categories')">
    <x-page-header :title="__('admin.categories.title')" :subtitle="__('admin.categories.subtitle')" />
    <x-error-summary />
    @php($colorOptions = collect(\App\Models\Category::COLORS)->mapWithKeys(fn ($c) => [$c => __('admin.colors.'.$c)])->all())
    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2" aria-labelledby="cat-list">
            <h2 id="cat-list" class="border-b border-slate-200 px-5 py-4">{{ __('admin.categories.list') }}</h2>
            @if ($categories->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-600">{{ __('admin.categories.empty') }}</p>
            @endif
            <ul class="divide-y divide-slate-100">
                @foreach ($categories as $category)
                    <li class="px-5 py-4">
                        <details>
                            <summary class="flex cursor-pointer flex-wrap items-center gap-3">
                                <x-category-badge :category="$category" />
                                <span class="text-sm text-slate-600">{{ trans_choice('contracts.count', $category->contracts_count, ['count' => $category->contracts_count]) }}</span>
                                @if ($category->description)<span class="text-sm text-slate-600">· {{ $category->description }}</span>@endif
                                <span class="ml-auto text-sm text-brand-700">{{ __('app.edit') }}</span>
                            </summary>
                            <form method="POST" action="{{ route('categories.update', $category) }}" class="mt-4 grid gap-3 md:grid-cols-3">
                                @csrf
                                @method('PUT')
                                <x-field name="name" :id="'cat-name-'.$category->id" :label="__('admin.categories.name')" :value="$category->name" required maxlength="100" />
                                <x-select name="color" :id="'cat-color-'.$category->id" :label="__('admin.categories.color')" :value="$category->color" :options="$colorOptions" />
                                <x-field name="description" :id="'cat-desc-'.$category->id" :label="__('admin.categories.description')" :value="$category->description" maxlength="255" />
                                <div class="flex gap-2 md:col-span-3">
                                    <button type="submit" class="btn btn-primary btn-sm">{{ __('app.save') }}</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('categories.destroy', $category) }}" class="mt-2" data-confirm="{{ __('admin.categories.delete_confirm') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">{{ __('app.delete') }}</button>
                            </form>
                        </details>
                    </li>
                @endforeach
            </ul>
        </section>
        <form method="POST" action="{{ route('categories.store') }}" class="card card-body space-y-4" aria-labelledby="cat-new">
            @csrf
            <h2 id="cat-new">{{ __('admin.categories.new') }}</h2>
            <x-field name="name" id="new-cat-name" :label="__('admin.categories.name')" required maxlength="100" />
            <x-select name="color" id="new-cat-color" :label="__('admin.categories.color')" value="blue" :options="$colorOptions" />
            <x-field name="description" id="new-cat-desc" :label="__('admin.categories.description')" maxlength="255" />
            <button type="submit" class="btn btn-primary">{{ __('admin.categories.add') }}</button>
        </form>
    </div>
</x-app-layout>
