{{--
    What the other apps answered to a search ($answers, $lookup), for the form of a new partner and for linking $partner.
    $again is the path of the same search, $pickMissing tells that the chosen entry was not found any more.
--}}
@php($linking = $partner->exists)
@php($problem = $answers->problem())
@if ($problem !== null)
    <div class="alert-warning alert" role="status">
        @if ($answers->ok() !== [])
            <p>{{ __('partners.lookup.partial.'.$problem) }}</p>
        @elseif ($linking && $problem === \App\Directory\DirectoryResult::UNREACHABLE)
            <p>{{ __('partners.link.unreachable') }}</p>
        @else
            <p>{{ __('partners.lookup.errors.'.$problem) }}</p>
        @endif
        @if ($problem === \App\Directory\DirectoryResult::SIGN_IN)
            <a href="{{ route('oidc.login', ['next' => $again]) }}" class="btn btn-secondary btn-sm mt-2">{{ __('partners.lookup.sign_in_link') }}</a>
        @elseif ($problem === \App\Directory\DirectoryResult::UNREACHABLE)
            <a href="{{ url($again) }}" class="btn btn-secondary btn-sm mt-2">{{ __('partners.lookup.retry') }}</a>
        @endif
    </div>
@endif
@if ($pickMissing)
    <p class="alert-warning alert" role="status">{{ __('partners.lookup.gone') }}</p>
@endif
@foreach ($answers->ok() as $result)
    <p class="sr-only" role="status">{{ __('partners.lookup.count', ['count' => count($result->entries), 'app' => $result->appName]) }}</p>
    @if (count($answers->results) > 1)
        <h3 class="text-sm font-semibold">{{ $result->appName }}</h3>
    @endif
    @if ($result->entries === [])
        <p class="text-sm text-slate-600">{{ __('partners.lookup.none', ['app' => $result->appName]) }}</p>
    @else
        <ul class="divide-y divide-slate-100" aria-label="{{ __('partners.lookup.results', ['app' => $result->appName]) }}">
            @foreach ($result->entries as $entry)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm" data-directory-entry>
                    <div>
                        <p class="font-medium">{{ $entry->name }}</p>
                        @if ($entry->meta() !== '')
                            <p class="text-slate-600">{{ $entry->meta() }}</p>
                        @endif
                    </div>
                    @if ($linking)
                        <form method="POST" action="{{ route('partners.link.store', $partner) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="lookup" value="{{ $lookup }}">
                            <input type="hidden" name="from" value="{{ $result->app }}">
                            <input type="hidden" name="pick" value="{{ $entry->id }}">
                            <button type="submit" class="btn btn-secondary btn-sm" aria-label="{{ __('partners.link.choose_named', ['name' => $entry->name, 'app' => $result->appName]) }}">{{ __('partners.link.choose') }}</button>
                        </form>
                    @else
                        <a href="{{ route('partners.create', ['lookup' => $lookup, 'from' => $result->app, 'pick' => $entry->id]) }}" class="btn btn-secondary btn-sm"
                           aria-label="{{ __('partners.lookup.use_named', ['name' => $entry->name]) }}">{{ __('partners.lookup.use') }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@endforeach
