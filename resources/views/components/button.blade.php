@props(['variant' => 'default', 'href' => null, 'icon' => null])

@php
    $buttonClass = match ($variant) {
        'default' => 'btn',
        'primary' => 'btn btn-primary',
        'danger' => 'btn btn-danger',
        'warning' => 'btn btn-outline-warning',
        'outline-danger' => 'btn btn-outline-danger',
        'link' => 'btn btn-link',
    };

    if ($icon !== null) {
        $buttonClass .= ' d-inline-flex align-items-center gap-1';
    }
@endphp

@if ($href !== null)
    <a {{ $attributes->merge(['class' => $buttonClass, 'href' => $href]) }}>
        @if ($icon !== null)
            @include('partials.icon', ['name' => $icon])
        @endif
        {{ $slot }}
    </a>
@else
    <button {{ $attributes->merge(['class' => $buttonClass, 'type' => 'button']) }}>
        @if ($icon !== null)
            @include('partials.icon', ['name' => $icon])
        @endif
        {{ $slot }}
    </button>
@endif
