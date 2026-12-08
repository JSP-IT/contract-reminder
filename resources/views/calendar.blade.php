@php
    use App\Support\Format;
    $prev = $month->subMonth()->format('Y-m');
    $next = $month->addMonth()->format('Y-m');
@endphp
<x-app-layout :title="__('app.nav.calendar')">
    <x-page-header :title="__('calendar.title')" :subtitle="__('calendar.subtitle')">
        <x-slot:actions>
            <a href="{{ route('calendar', ['month' => $prev]) }}" class="btn btn-secondary" rel="prev"><span aria-hidden="true">←</span> {{ __('calendar.previous') }}</a>
            <a href="{{ route('calendar') }}" class="btn btn-secondary">{{ __('calendar.this_month') }}</a>
            <a href="{{ route('calendar', ['month' => $next]) }}" class="btn btn-secondary" rel="next">{{ __('calendar.next') }} <span aria-hidden="true">→</span></a>
        </x-slot:actions>
    </x-page-header>

    <section class="card overflow-hidden" aria-labelledby="month-heading">
        <h2 id="month-heading" class="border-b border-slate-200 px-5 py-3">{{ Format::monthYear($month) }}</h2>
        <div class="hidden overflow-x-auto md:block">
            <table class="w-full table-fixed border-r border-b border-slate-200 text-sm">
                <caption class="sr-only">{{ __('calendar.caption', ['month' => Format::monthYear($month)]) }}</caption>
                <thead>
                <tr>
                    @foreach ($weeks[0] as $day)
                        <th scope="col" class="border-t border-l border-slate-200 bg-slate-50 px-2 py-2 text-left text-xs font-semibold text-slate-600 uppercase">{{ Format::weekday($day) }}</th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach ($weeks as $week)
                    <tr>
                        @foreach ($week as $day)
                            @php($items = $byDate->get($day->toDateString(), collect()))
                            <td class="cal-day {{ $day->isSameMonth($month) ? 'bg-surface' : 'bg-slate-50 text-slate-400' }}">
                                <div class="mb-1 text-xs font-semibold {{ $day->equalTo($today) ? 'inline-flex h-6 w-6 items-center justify-center rounded-full bg-brand-700 text-on-brand' : '' }}">
                                    <time datetime="{{ $day->toDateString() }}">{{ $day->day }}</time>
                                    @if ($day->equalTo($today))<span class="sr-only">{{ __('calendar.today') }}</span>@endif
                                </div>
                                <ul class="space-y-1">
                                    @foreach ($items as $item)
                                        <li>
                                            <a href="{{ route('contracts.show', $item->contract) }}"
                                               class="badge urgency-{{ $item->deadline->urgency($today)->value }} block w-full truncate rounded-md text-left no-underline hover:no-underline"
                                               title="{{ $item->deadline->type->label() }}: {{ $item->contract->title }}">
                                                <span aria-hidden="true">{{ $item->deadline->urgency($today)->symbol() }}</span>
                                                {{ $item->deadline->type->label() }}: {{ $item->contract->title }}
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="md:border-t md:border-slate-200">
            <h3 class="px-5 pt-4 text-sm font-semibold">{{ __('calendar.agenda') }}</h3>
            @if ($monthItems->isEmpty())
                <p class="px-5 py-4 text-sm text-slate-600">{{ __('calendar.empty') }}</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($monthItems as $item)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm urgency-bar-{{ $item->deadline->urgency($today)->value }}">
                            <div>
                                <time datetime="{{ Format::iso($item->deadline->date) }}" class="font-medium">{{ Format::date($item->deadline->date) }}</time>
                                · {{ $item->deadline->type->label() }}:
                                <a href="{{ route('contracts.show', $item->contract) }}">{{ $item->contract->title }}</a>
                                @if ($item->contract->partner)<span class="text-slate-600">· {{ $item->contract->partner->name }}</span>@endif
                            </div>
                            <x-urgency :deadline="$item->deadline" :today="$today" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
    <p class="mt-4 text-xs text-slate-600">{{ __('calendar.projection_note') }}</p>
</x-app-layout>
