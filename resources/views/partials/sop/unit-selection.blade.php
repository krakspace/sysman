@php($selected = array_map('strval', array_filter((array) $selected, 'is_scalar')))

<fieldset class="mb-3" data-unit-selection="{{ $field }}"
    @if ($field === 'private_unit_ids') data-private-units @endif
    aria-describedby="{{ $prefix }}-{{ $field }}-help"
    @if ($hidden) hidden disabled @endif>
    <legend class="h4">{{ __($label) }}</legend>
    <p class="form-hint mb-2" id="{{ $prefix }}-{{ $field }}-help">{{ $help }}</p>
    <input type="hidden" name="{{ $field }}_present" value="1">
    @foreach ($options as $id => $name)
        @php($isOwner = (string) $id === $ownerId)
        <div data-unit-option @if ($isOwner) hidden @endif>
            <label class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="{{ $field }}[]" value="{{ $id }}"
                    @checked(! $isOwner && in_array((string) $id, $selected, true)) @disabled($isOwner)>
                <span class="form-check-label">{{ $name }}</span>
            </label>
        </div>
    @endforeach
    <p class="text-secondary mb-0" data-unit-options-empty @if (array_diff_key($options, [$ownerId => true])) hidden @endif>
        {{ __('Tidak ada unit tambahan yang dapat dipilih.') }}
    </p>
</fieldset>
