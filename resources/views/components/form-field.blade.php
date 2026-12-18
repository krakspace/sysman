@props(['fieldId', 'label', 'required' => false, 'error' => null, 'hint' => null])

<div {{ $attributes }}>
    <label for="{{ $fieldId }}" @class(['form-label', 'required' => $required])>{{ $label }}</label>
    {{ $slot }}
    @if (filled($error))
        <div class="invalid-feedback" id="{{ $fieldId }}-error" role="alert">{{ $error }}</div>
    @endif
    @if (filled($hint))
        <div class="form-hint" id="{{ $fieldId }}-help">{{ $hint }}</div>
    @endif
</div>
