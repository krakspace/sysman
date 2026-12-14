@props(['icon', 'label', 'iconOnly' => true])

<x-button {{ $attributes->class(['btn-icon' => $iconOnly])->merge(['title' => $label]) }}>
    <x-action-icon :name="$icon" />
    <span data-action-label @class(['visually-hidden' => $iconOnly])>{{ $label }}</span>
</x-button>
