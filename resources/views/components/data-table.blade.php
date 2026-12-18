@props(['label' => null, 'labelledby' => null, 'hover' => true, 'card' => true])

<div {{ $attributes->class('table-responsive')->merge(['tabindex' => '0', 'role' => 'region', 'aria-label' => $label, 'aria-labelledby' => $labelledby]) }}>
    <table @class(['table table-vcenter', 'table-hover' => $hover, 'card-table' => $card, 'mb-0' => ! $card])
        @if ($label !== null) aria-label="{{ $label }}" @endif
        @if ($labelledby !== null) aria-labelledby="{{ $labelledby }}" @endif>
        {{ $slot }}
    </table>
</div>
