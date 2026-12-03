@props(['variant' => 'default', 'href' => null])

@php
    $buttonClass = match ($variant) {
        'default' => 'btn',
        'primary' => 'btn btn-primary',
        'danger' => 'btn btn-danger',
    };
@endphp

@if ($href !== null)
    <a {{ $attributes->merge(['class' => $buttonClass, 'href' => $href]) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['class' => $buttonClass, 'type' => 'button']) }}>{{ $slot }}</button>
@endif
