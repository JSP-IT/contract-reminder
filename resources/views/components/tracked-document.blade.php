@props(['document', 'contract', 'today', 'canRemove' => false])
@php
    use App\Support\Format;
    $status = $document->statusOn($today);
    $statusClass = match ($status) {
        'valid' => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
        'expiring' => 'bg-amber-50 text-amber-900 ring-amber-200',
        'expired' => 'bg-red-50 text-red-800 ring-red-200',
        default => 'bg-slate-100 text-slate-800 ring-slate-300',
    };
    $icon = match ($status) { 'valid' => '✓', 'expiring' => '!', 'expired' => '×', default => '–' };
    $app = $document->appName();
    $added = Format::date($document->added_at->setTimezone(config('app.timezone')));
@endphp
<li class="text-sm" data-tracked-document="{{ $document->document_id }}">
    <div class="flex flex-wrap items-center gap-2">
        @if ($document->url)
            <a href="{{ $document->url }}" target="_blank" rel="noopener noreferrer" class="font-medium">{{ $document->title }} <span class="sr-only">{{ __('tracked.in_app', ['app' => $app]) }} {{ __('app.opens_new_tab') }}</span><span aria-hidden="true">↗</span></a>
        @else
            <span class="font-medium">{{ $document->title }}</span>
        @endif
        @if ($status !== null)
            <span class="badge {{ $statusClass }}" data-document-status="{{ $status }}"><span aria-hidden="true">{{ $icon }}</span> {{ __('tracked.status.'.$status) }}</span>
        @endif
    </div>
    <p class="text-slate-600">
        @if ($document->expiry_on)
            {{ __('tracked.expires') }} <time datetime="{{ Format::iso($document->expiry_on) }}">{{ Format::date($document->expiry_on) }}</time>
        @elseif ($status !== 'no_expiry')
            {{ __('tracked.no_expiry_date') }}
        @endif
        @if ($document->renewed_on)
            · {{ __('tracked.renewed') }} <time datetime="{{ Format::iso($document->renewed_on) }}">{{ Format::date($document->renewed_on) }}</time>
        @endif
    </p>
    <p class="text-xs text-slate-600">{{ $document->adder ? __('tracked.added_meta', ['app' => $app, 'date' => $added, 'name' => $document->adder->name]) : __('tracked.added_meta_date', ['app' => $app, 'date' => $added]) }}</p>
    @if ($canRemove)
        <form method="POST" action="{{ route('contracts.tracked-documents.destroy', [$contract, $document]) }}" class="mt-1" data-confirm="{{ __('tracked.remove_confirm', ['app' => $app]) }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-secondary btn-sm" aria-label="{{ __('tracked.remove_label', ['title' => $document->title]) }}">{{ __('tracked.remove') }}</button>
        </form>
    @endif
</li>
