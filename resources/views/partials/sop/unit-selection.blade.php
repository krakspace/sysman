@php
    $selected = array_map('strval', array_filter((array) $selected, 'is_scalar'));
    $hasVisibleOptions = (bool) array_diff_key($options, [$ownerId => true]);
    $selectId = $prefix.'-'.$field;
@endphp

<fieldset class="mb-3" data-unit-selection="{{ $field }}"
    @if ($field === 'private_unit_ids') data-private-units @endif
    aria-describedby="{{ $prefix }}-{{ $field }}-help"
    @if ($hidden) hidden disabled @endif>
    <legend class="form-label mb-1">{{ __($label) }}</legend>
    <p class="form-hint mb-2" id="{{ $prefix }}-{{ $field }}-help">{{ $help }}</p>
    <input type="hidden" name="{{ $field }}_present" value="1">
    <div class="sop-unit-select-wrap" data-unit-options-list @if (! $hasVisibleOptions) hidden @endif>
        <select class="form-select" id="{{ $selectId }}" name="{{ $field }}[]" multiple
            data-unit-select
            data-placeholder="{{ __('Pilih unit…') }}"
            aria-label="{{ __($label) }}"
            aria-describedby="{{ $prefix }}-{{ $field }}-help">
            @foreach ($options as $id => $name)
                @php($isOwner = (string) $id === $ownerId)
                <option value="{{ $id }}" data-unit-option
                    @selected(! $isOwner && in_array((string) $id, $selected, true))
                    @disabled($isOwner)>{{ $name }}</option>
            @endforeach
        </select>
    </div>
    <p class="text-secondary mb-0" data-unit-options-empty @if ($hasVisibleOptions) hidden @endif>
        {{ __('Tidak ada unit tambahan yang dapat dipilih.') }}
    </p>
</fieldset>
