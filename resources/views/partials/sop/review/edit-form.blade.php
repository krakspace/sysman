@php
    $isShared = strcasecmp($document->visibility ?? '', 'Shared') === 0;
    $defaultRelatedUnit = config('sop.related_units_default');
    $savedRelated = trim($fields['related'] ?? '');
    if ($savedRelated === '1. '.$defaultRelatedUnit.'.') {
        $savedRelated = $defaultRelatedUnit;
    }
    $selectedRelatedUnits = array_filter((array) old('related_units', preg_split('/\R/u', $savedRelated, flags: PREG_SPLIT_NO_EMPTY)), 'is_string');
    $selectedRelatedUnits = $selectedRelatedUnits ?: [$defaultRelatedUnit];
    $relatedChoices = array_unique([$defaultRelatedUnit, ...array_values($relatedUnitOptions ?? []), ...$selectedRelatedUnits]);
@endphp
<form method="post" @isset($document) action="{{ $simsopAction ?? route('sop.review.update', $document->id) }}" @endisset>
    @csrf
    <input type="hidden" name="from_submission" value="{{ $inModal ? 1 : 0 }}">
    <input type="hidden" name="event_id" value="{{ $simsopEventId ?? ($history ?? null)?->first()?->id ?? 0 }}">
    @if (isset($simsopAction) && ! ($canResubmit ?? false))
        <div class="alert alert-info py-2 small mb-3" role="note">
            {{ __('Menyimpan perubahan saat pemeriksaan akan mengatur ulang paraf sebelumnya dan mengembalikan giliran ke Reviewer pertama.') }}
        </div>
    @endif
    @if ($partinjau ?? false)
        <input type="hidden" name="action" value="edit">
    @elseif ($canResubmit ?? false)
        @php($isInitialRevisionDraft = isset($simsopAction) && $document->workflow_status === 'DRAFT')
        <div class="d-flex flex-wrap gap-2 mb-3">
            <x-button type="submit" name="action" value="edit">{{ __('Simpan perubahan') }}</x-button>
            <x-button variant="primary" type="submit" name="action" value="resubmit"
                data-confirm-title="{{ $isInitialRevisionDraft ? __('Ajukan Revisi') : __('Ajukan Ulang') }}"
                data-confirm-detail="{{ __('Yakin ingin mengajukan SOP ini?') }}"
                data-confirm-label="{{ $isInitialRevisionDraft ? __('Ajukan Revisi') : __('Ajukan Ulang') }}"
                data-confirm-icon="question">{{ $isInitialRevisionDraft ? __('Ajukan revisi') : __('Ajukan ulang') }}</x-button>
        </div>
    @else
        <input type="hidden" name="action" value="edit">
        <div class="d-flex flex-wrap gap-2 mb-3">
            <x-button variant="primary" type="submit">{{ __('Simpan perubahan') }}</x-button>
        </div>
    @endif
    <label class="form-label required" for="reviewTitle">{{ __('Judul SOP') }}</label>
    <input class="form-control mb-2" id="reviewTitle" name="fields[title]" required maxlength="{{ isset($simsopAction) ? 150 : 180 }}" value="{{ old('fields.title', $document->title ?? '') }}">
    <label class="form-label" for="reviewUnit">{{ __('Unit penyusun') }}</label>
    <input class="form-control mb-2" id="reviewUnit" name="fields[unit]" maxlength="110" value="{{ old('fields.unit', $fields['unit'] ?? '') }}">
    <label class="form-label" for="visibility">{{ __('Visibilitas') }}</label>
    <select class="form-select mb-2" id="visibility" name="visibility">
    @foreach (['Public' => 'Publik', 'Private' => 'Privat', 'Shared' => 'Dibagikan'] as $visibility => $label)
        <option value="{{ $visibility }}" @selected(strcasecmp(old('visibility', $document->visibility ?? 'Private'), $visibility) === 0) @disabled($visibility === 'Shared' && ! $isShared)>{{ __($label) }}</option>
    @endforeach
    </select>
    @foreach (['definition' => 'Pengertian', 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'procedure' => 'Prosedur'] as $field => $label)
    <label @class(['form-label', 'required' => $field === 'procedure']) for="review-{{ $field }}">{{ __($label) }}</label>
    <textarea class="form-control mb-2" id="review-{{ $field }}" name="fields[{{ $field }}]" rows="{{ $field === 'procedure' ? 8 : 3 }}" maxlength="30000" @if ($field === 'procedure') required @endif>{{ old('fields.'.$field, $field === 'procedure' ? ($procedure ?? '') : ($fields[$field] ?? '')) }}</textarea>
    @endforeach
    <div class="mb-2">
        <label class="form-label required" for="review-related">{{ __('Unit terkait') }}</label>
        <select class="form-select" id="review-related" name="related_units[]" data-related-units required multiple>
            @foreach ($relatedChoices as $unit)
                <option value="{{ $unit }}" @selected(in_array($unit, $selectedRelatedUnits, true))>{{ $unit }}</option>
            @endforeach
        </select>
    </div>
</form>
