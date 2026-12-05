@if ($errors->any())
    <div class="alert-error alert mb-5" role="alert" tabindex="-1">
        <p class="font-semibold">{{ __('app.fix_errors') }}</p>
        <ul class="mt-1 list-disc pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
