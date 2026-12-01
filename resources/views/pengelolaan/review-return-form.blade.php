<form method="post" action="{{ route('sop.review.update', $document->id) }}">
    @csrf
    <input type="hidden" name="event_id" value="{{ $history->first()->id ?? 0 }}">
    <input type="hidden" name="target" value="{{ $previous ? 'previous' : 'drafter' }}">
    <p>Dikembalikan ke {{ $previous ? 'Reviewer tahap '.$previous->position : 'Drafter' }}.</p>
    <label class="form-label" for="note">Alasan penolakan atau catatan revisi</label>
    <textarea class="form-control mb-2" id="note" name="note" rows="4" maxlength="4000" required>{{ old('note') }}</textarea>
    <input type="hidden" name="action" value="return">
    <button class="btn btn-danger">Kirim alasan dan kembalikan</button>
</form>
