<form method="post" action="{{ route('sop.review.update', $document->id) }}">
    @csrf
    <input type="hidden" name="from_submission" value="{{ $inModal ? 1 : 0 }}">
    <input type="hidden" name="event_id" value="{{ $history->first()->id ?? 0 }}">
    <label class="form-label" for="reviewTitle">Judul SOP</label>
    <input class="form-control mb-2" id="reviewTitle" name="fields[title]" required maxlength="180" value="{{ old('fields.title', $document->title) }}">
    <label class="form-label" for="reviewUnit">Unit penyusun</label>
    <input class="form-control mb-2" id="reviewUnit" name="fields[unit]" maxlength="110" value="{{ old('fields.unit', $fields['unit'] ?? '') }}">
    @include('partials.sop.visibility', ['visibility' => old('visibility', $document->visibility)])
    @include('partials.sop.unit-fields', [
        'unitAccess' => $document->workflow_status === 'NEEDS_REVISION' ? ($unitAccess ?? []) : [],
        'prefix' => 'revision',
        'visibility' => old('visibility', $document->visibility),
    ])
    @foreach (['definition' => 'Pengertian', 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'procedure' => 'Prosedur', 'related' => 'Unit terkait'] as $field => $label)
    <label class="form-label" for="review-{{ $field }}">{{ $label }}</label>
    <textarea class="form-control mb-2" id="review-{{ $field }}" name="fields[{{ $field }}]" rows="{{ $field === 'procedure' ? 8 : 3 }}" maxlength="30000" @if ($field === 'procedure') required @endif>{{ old('fields.'.$field, $field === 'procedure' ? $procedure : ($fields[$field] ?? '')) }}</textarea>
    @endforeach
    <input type="hidden" name="action" value="edit">
    <x-button variant="primary" type="submit">Simpan perubahan</x-button>
</form>
