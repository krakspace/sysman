@props(['icon', 'label', 'iconOnly' => true])

<x-button {{ $attributes->class(['btn-icon' => $iconOnly])->merge(['title' => __($label)]) }}>
    <x-action-icon :name="$icon" />
    <span data-action-label @class(['visually-hidden' => $iconOnly])>{{ __($label) }}</span>
</x-button>
