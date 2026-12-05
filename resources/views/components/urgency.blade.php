@props(['deadline', 'today'])
@php($u = $deadline->urgency($today))
<span {{ $attributes->class(['badge', 'urgency-'.$u->value]) }}>
    <span aria-hidden="true">{{ $u->symbol() }}</span>
    {{ $u->label() }} · {{ \App\Support\Format::daysFrom($deadline->daysFrom($today)) }}
</span>
