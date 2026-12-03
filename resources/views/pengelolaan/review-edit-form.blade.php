<form method="post" @isset($document) action="{{ route('sop.review.update', $document->id) }}" @endisset>
    @csrf
    <input type="hidden" name="from_submission" value="{{ $inModal ? 1 : 0 }}">
    <input type="hidden" name="event_id" value="{{ ($history ?? null)?->first()?->id ?? 0 }}">
    <label class="form-label" for="reviewTitle">Judul SOP</label>
    <input class="form-control mb-2" id="reviewTitle" name="fields[title]" required maxlength="180" value="{{ old('fields.title', $document->title ?? '') }}">
    <label class="form-label" for="reviewUnit">Unit penyusun</label>
    <input class="form-control mb-2" id="reviewUnit" name="fields[unit]" maxlength="110" value="{{ old('fields.unit', $fields['unit'] ?? '') }}">
    <label class="form-label" for="visibility">Visibilitas</label>
    <select class="form-select mb-2" id="visibility" name="visibility">
    @foreach (['Public', 'Private'] as $visibility)
        <option @selected(strcasecmp(old('visibility', $document->visibility ?? 'Private'), $visibility) === 0)>{{ $visibility }}</option>
    @endforeach
    </select>
    @foreach (['definition' => 'Pengertian', 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'procedure' => 'Prosedur', 'related' => 'Unit terkait'] as $field => $label)
    <label class="form-label" for="review-{{ $field }}">{{ $label }}</label>
    <textarea class="form-control mb-2" id="review-{{ $field }}" name="fields[{{ $field }}]" rows="{{ $field === 'procedure' ? 8 : 3 }}" maxlength="30000" @if ($field === 'procedure') required @endif>{{ old('fields.'.$field, $field === 'procedure' ? ($procedure ?? '') : ($fields[$field] ?? '')) }}</textarea>
    @endforeach
    <input type="hidden" name="action" value="edit">
    <x-button variant="primary" type="submit">Simpan perubahan</x-button>
</form>
