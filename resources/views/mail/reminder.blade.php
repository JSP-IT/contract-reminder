<x-mail::message>
# {{ $deadline->type->label() }}: {{ $when }}

{{ __('mail.reminder.intro.'.$deadline->type->value, ['title' => \App\Support\Format::md($contract->title), 'date' => $date]) }}

<x-mail::table>
| | |
| :-- | :-- |
| {{ __('contracts.fields.title') }} | {{ \App\Support\Format::md($contract->title) }} |
@if ($contract->reference)
| {{ __('contracts.fields.reference') }} | {{ \App\Support\Format::md($contract->reference) }} |
@endif
@if ($contract->partner)
| {{ __('contracts.fields.partner') }} | {{ \App\Support\Format::md($contract->partner->name) }} |
@endif
| {{ $deadline->type->label() }} | {{ $date }} ({{ $when }}) |
</x-mail::table>

<x-mail::button :url="$url">
{{ __('mail.reminder.open') }}
</x-mail::button>

{{ __('mail.reminder.disclaimer') }}

{{ __('mail.reminder.footer') }}@if ($organization) · {{ \App\Support\Format::md($organization) }}@endif
</x-mail::message>
