@php($returnToReviewer = isset($simsopAction) && ($currentApprover['stage'] ?? null) === 'establisher')
<form method="post" @isset($document) action="{{ $simsopAction ?? route('sop.review.update', $document->id) }}" @endisset
    @if ($partinjauReturn ?? false) data-partinjau-return @endif>
    @csrf
    <input type="hidden" name="event_id" value="{{ $simsopEventId ?? ($history ?? null)?->first()?->id ?? 0 }}">
    <p>{{ __($returnToReviewer ? 'Draf dan catatan revisi akan dikembalikan ke Reviewer.' : 'Draf dan catatan revisi akan dikembalikan ke Drafter.') }}</p>
    <label class="form-label" for="note">{{ __('Catatan revisi (wajib)') }}</label>
    <textarea class="form-control mb-2" id="note" name="note" rows="4" maxlength="4000" required>{{ old('note') }}</textarea>
    <input type="hidden" name="action" value="return">
    @if ($partinjauReturn ?? false)
        <p class="partinjau-feedback" data-partinjau-return-error role="alert" hidden></p>
    @endif
    <div class="d-flex justify-content-center mt-3">
        <x-button variant="danger" type="submit" aria-haspopup="dialog"
            data-confirm-title="{{ __($returnToReviewer ? 'Yakin ingin mengembalikan SOP ke Reviewer?' : 'Yakin ingin mengembalikan SOP ke Drafter?') }}"
            data-confirm-detail="{{ __($returnToReviewer ? 'Catatan revisi dikirim ke Reviewer.' : (isset($simsopAction) ? 'Catatan revisi dikirim ke Drafter.' : 'Versi ini akan diarsipkan dan catatan revisi dikirim ke Drafter.')) }}"
            data-confirm-label="{{ __('Ya, kembalikan') }}" data-confirm-variant="danger">{{ __($returnToReviewer ? 'Kembalikan ke Reviewer' : 'Kembalikan ke Drafter') }}</x-button>
    </div>
</form>
