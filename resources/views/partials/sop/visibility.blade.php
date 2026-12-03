@php($isPrivate = strcasecmp($visibility, 'Private') === 0)

<fieldset class="mb-3">
    <legend class="h4 mb-1">Visibilitas</legend>
    <p class="form-hint mb-2">Publik secara bawaan.</p>
    <input type="hidden" name="visibility" value="{{ $isPrivate ? 'Private' : 'Public' }}">
    <label class="form-check mb-0">
        <input class="form-check-input" type="checkbox" data-private-visibility @checked($isPrivate)>
        <span class="form-check-label">Jadikan SOP privat</span>
    </label>
</fieldset>
