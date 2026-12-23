@php($isPrivate = strcasecmp($visibility, 'Private') === 0)

<fieldset class="mb-3">
    <legend class="form-label mb-1">{{ __('Visibilitas') }}</legend>
    <input type="hidden" name="visibility" value="{{ $isPrivate ? 'Private' : 'Public' }}">
    <input class="visually-hidden" type="checkbox" data-private-visibility tabindex="-1" aria-hidden="true" @checked($isPrivate)>
    <div class="sop-segmented" role="radiogroup" aria-label="{{ __('Visibilitas') }}">
        <button type="button" @class(['sop-segmented__option', 'is-selected' => ! $isPrivate])
            role="radio" aria-checked="{{ $isPrivate ? 'false' : 'true' }}" data-visibility-choice="Public">
            <span class="sop-segmented__dot" aria-hidden="true"></span>
            <span>{{ __('Publik') }}</span>
        </button>
        <button type="button" @class(['sop-segmented__option', 'is-selected' => $isPrivate])
            role="radio" aria-checked="{{ $isPrivate ? 'true' : 'false' }}" data-visibility-choice="Private">
            <span class="sop-segmented__dot" aria-hidden="true"></span>
            <span>{{ __('Privat') }}</span>
        </button>
    </div>
    <p class="form-hint mt-1 mb-0">{{ __('Publik secara bawaan.') }}</p>
</fieldset>
