<form method="post" @isset($document) action="{{ route('sop.review.update', $document->id) }}" @endisset>
    @csrf
    <input type="hidden" name="event_id" value="{{ ($history ?? null)?->first()?->id ?? 0 }}">
    <p>Draf dan catatan revisi akan dikembalikan ke Drafter.</p>
    <label class="form-label" for="note">Catatan revisi (wajib)</label>
    <textarea class="form-control mb-2" id="note" name="note" rows="4" maxlength="4000" required>{{ old('note') }}</textarea>
    <input type="hidden" name="action" value="return">
    <x-button variant="danger" type="submit">Kembalikan ke Drafter</x-button>
</form>
