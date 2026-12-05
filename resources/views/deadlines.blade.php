<x-app-layout :title="__('app.nav.deadlines')">
    <x-page-header :title="__('deadlines.title')" :subtitle="__('deadlines.subtitle')" />

    <form method="GET" action="{{ route('deadlines') }}" class="card card-body mb-6 flex flex-wrap items-end gap-4" aria-label="{{ __('contracts.filters.label') }}">
        <x-select name="range" :label="__('deadlines.range')" :value="$range"
                  :options="collect(\App\Http\Controllers\DeadlineController::RANGES)->mapWithKeys(fn ($d) => [$d => __('contracts.filters.within', ['days' => $d])])->all()" />
        <x-select name="type" :label="__('deadlines.type')" :value="$type" :placeholder="__('contracts.filters.all')"
                  :options="collect(\App\Enums\DeadlineType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" />
        <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="owner" value="me" class="h-4 w-4" @checked($mine)> {{ __('contracts.filters.mine') }}</label>
        <button type="submit" class="btn btn-primary">{{ __('contracts.filters.apply') }}</button>
    </form>

    <section class="card" aria-label="{{ __('deadlines.title') }}">
        <x-deadline-table :items="$items" :today="$today" :empty="__('deadlines.empty')" />
    </section>
    <p class="mt-4 text-xs text-slate-600">{{ __('deadlines.legend') }}</p>
</x-app-layout>
