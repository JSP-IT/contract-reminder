<x-app-layout :title="__('app.nav.contracts')">
    @php($today = today())
    <x-page-header :title="__('contracts.title')" :subtitle="trans_choice('contracts.count', $contracts->total(), ['count' => $contracts->total()])">
        <x-slot:actions>
            <a href="{{ route('contracts.export', request()->query()) }}" class="btn btn-secondary">{{ __('contracts.export') }}</a>
            @can('create', \App\Models\Contract::class)
                <a href="{{ route('contracts.create') }}" class="btn btn-primary"><span aria-hidden="true">+</span> {{ __('contracts.new') }}</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('contracts.index') }}" class="card card-body mb-6" role="search" aria-label="{{ __('contracts.filters.label') }}">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-field name="q" type="search" :label="__('contracts.filters.search')" :value="$filters['q']" :placeholder="__('contracts.filters.search_placeholder')" class="lg:col-span-2" />
            <x-select name="category" :label="__('contracts.fields.category')" :value="$filters['category']" :placeholder="__('contracts.filters.all')"
                      :options="$categories->pluck('name', 'id')->all()" />
            <x-select name="status" :label="__('contracts.fields.status')" :value="$filters['status']"
                      :options="['open' => __('contracts.filters.open')] + collect(\App\Enums\ContractStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" />
            <x-select name="type" :label="__('contracts.fields.renewal_type')" :value="$filters['type']" :placeholder="__('contracts.filters.all')"
                      :options="collect(\App\Enums\RenewalType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" />
            <x-select name="due" :label="__('contracts.filters.due')" :value="$filters['due']" :placeholder="__('contracts.filters.any_time')"
                      :options="[30 => __('contracts.filters.within', ['days' => 30]), 90 => __('contracts.filters.within', ['days' => 90]), 365 => __('contracts.filters.within', ['days' => 365])]" />
            <x-select name="sort" :label="__('contracts.filters.sort')" :value="$filters['sort']"
                      :options="['deadline' => __('contracts.filters.sort_deadline'), 'end' => __('contracts.filters.sort_end'), 'title' => __('contracts.filters.sort_title'), 'created' => __('contracts.filters.sort_created')]" />
            <fieldset class="flex flex-col justify-end gap-2 text-sm">
                <legend class="sr-only">{{ __('contracts.filters.more') }}</legend>
                <label class="flex items-center gap-2"><input type="checkbox" name="owner" value="me" @checked($filters['owner'] === 'me') class="h-4 w-4"> {{ __('contracts.filters.mine') }}</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="archived" value="1" @checked($filters['archived']) class="h-4 w-4"> {{ __('contracts.filters.archived') }}</label>
            </fieldset>
        </div>
        <div class="mt-4 flex gap-2">
            <button type="submit" class="btn btn-primary">{{ __('contracts.filters.apply') }}</button>
            <a href="{{ route('contracts.index') }}" class="btn btn-secondary">{{ __('contracts.filters.reset') }}</a>
        </div>
    </form>

    <div class="card overflow-hidden">
        @if ($contracts->isEmpty())
            <div class="px-5 py-10 text-center">
                <p class="font-medium">{{ __('contracts.empty') }}</p>
                @can('create', \App\Models\Contract::class)
                    <a href="{{ route('contracts.create') }}" class="btn btn-primary mt-4">{{ __('contracts.new') }}</a>
                @endcan
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <caption class="sr-only">{{ __('contracts.title') }}</caption>
                    <thead>
                    <tr>
                        <th scope="col">{{ __('contracts.fields.title') }}</th>
                        <th scope="col" class="hidden md:table-cell">{{ __('contracts.fields.partner') }}</th>
                        <th scope="col" class="hidden lg:table-cell">{{ __('contracts.fields.renewal_type') }}</th>
                        <th scope="col">{{ __('contracts.fields.next_deadline') }}</th>
                        <th scope="col" class="hidden xl:table-cell">{{ __('contracts.fields.current_term_end') }}</th>
                        <th scope="col" class="hidden lg:table-cell">{{ __('contracts.fields.owner') }}</th>
                        <th scope="col">{{ __('contracts.fields.status') }}</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach ($contracts as $contract)
                        @php($next = $contract->schedule($today)->next())
                        <tr>
                            <td>
                                <a href="{{ route('contracts.show', $contract) }}" class="font-medium">{{ $contract->title }}</a>
                                <div class="mt-1 flex flex-wrap items-center gap-1 text-xs text-slate-600">
                                    @if ($contract->reference)<span>{{ $contract->reference }}</span>@endif
                                    <x-category-badge :category="$contract->category" />
                                    @if ($contract->is_confidential)
                                        <span class="badge bg-slate-800 text-slate-50 ring-slate-800">{{ __('contracts.confidential') }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="hidden md:table-cell">{{ $contract->partner?->name ?? '–' }}</td>
                            <td class="hidden lg:table-cell">{{ $contract->renewal_type->label() }}</td>
                            <td>
                                @if ($next)
                                    <div class="whitespace-nowrap text-sm font-medium">{{ $next->type->label() }} <time datetime="{{ \App\Support\Format::iso($next->date) }}">{{ \App\Support\Format::date($next->date) }}</time></div>
                                    <x-urgency :deadline="$next" :today="$today" class="mt-1" />
                                @else
                                    <span class="text-slate-500">–</span>
                                @endif
                            </td>
                            <td class="hidden whitespace-nowrap xl:table-cell">{{ \App\Support\Format::date($contract->current_term_end) }}</td>
                            <td class="hidden lg:table-cell">{{ $contract->owner?->name ?? '–' }}</td>
                            <td><x-status-badge :contract="$contract" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    {{ $contracts->links('components.pagination') }}
</x-app-layout>
