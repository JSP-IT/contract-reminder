@props(['items', 'today', 'empty', 'compact' => false])
@if ($items->isEmpty())
    <p class="px-5 py-6 text-sm text-slate-600">{{ $empty }}</p>
@else
    <div class="overflow-x-auto">
        <table class="table">
            <thead>
            <tr>
                <th scope="col">{{ __('deadlines.date') }}</th>
                <th scope="col">{{ __('deadlines.type') }}</th>
                <th scope="col">{{ __('contracts.fields.title') }}</th>
                <th scope="col" class="hidden md:table-cell">{{ __('contracts.fields.partner') }}</th>
                @unless ($compact)<th scope="col" class="hidden lg:table-cell">{{ __('contracts.fields.owner') }}</th>@endunless
                <th scope="col">{{ __('deadlines.status') }}</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($items as $item)
                <tr class="urgency-bar-{{ $item->deadline->urgency($today)->value }}">
                    <td class="whitespace-nowrap font-medium"><time datetime="{{ \App\Support\Format::iso($item->deadline->date) }}">{{ \App\Support\Format::date($item->deadline->date) }}</time></td>
                    <td>{{ $item->deadline->type->label() }}</td>
                    <td>
                        <a href="{{ route('contracts.show', $item->contract) }}" class="font-medium">{{ $item->contract->title }}</a>
                        <x-category-badge :category="$item->contract->category" class="ml-1" />
                        @if ($item->contract->is_confidential)
                            <span class="badge bg-slate-800 text-slate-50 ring-slate-800">{{ __('contracts.confidential') }}</span>
                        @endif
                    </td>
                    <td class="hidden md:table-cell">{{ $item->contract->partner?->name ?? '–' }}</td>
                    @unless ($compact)<td class="hidden lg:table-cell">{{ $item->contract->owner?->name ?? '–' }}</td>@endunless
                    <td><x-urgency :deadline="$item->deadline" :today="$today" /></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
