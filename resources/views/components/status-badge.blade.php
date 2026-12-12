@props(['contract'])
@php
    $classes = match (true) {
        $contract->isArchived() => 'bg-slate-100 text-slate-700 ring-slate-300',
        $contract->status === \App\Enums\ContractStatus::Draft => 'bg-amber-50 text-amber-900 ring-amber-300',
        $contract->status === \App\Enums\ContractStatus::Active => 'bg-blue-50 text-blue-800 ring-blue-200',
        $contract->status === \App\Enums\ContractStatus::NoticeGiven => 'bg-violet-50 text-violet-800 ring-violet-200',
        default => 'bg-slate-100 text-slate-700 ring-slate-300',
    };
@endphp
<span {{ $attributes->class(['badge', $classes]) }}>{{ $contract->isArchived() ? __('contracts.archived') : $contract->status->label() }}</span>
