@props(['category'])
@if ($category)
    <span {{ $attributes->class(['badge', 'cat-'.$category->color]) }}>{{ $category->name }}</span>
@endif
