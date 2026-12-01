<dialog id="submissionDialog" aria-labelledby="submissionTitle" class="sop-dialog border-0 rounded p-0">
    <form id="submissionForm" class="card" action="{{ route('sop.submissions.store') }}" method="post">
        @csrf
        <div class="card-header">
            <h2 id="submissionTitle" class="card-title">Pilih Reviewer dan Establisher</h2>
        </div>
        <div class="card-body">
            <div id="submissionError" class="alert alert-danger" role="alert" hidden></div>
            <div class="mb-3">
                <label class="form-label" for="submissionVisibility">Visibilitas</label>
                <select class="form-select" id="submissionVisibility" name="visibility" required>
                    <option value="Private">Private</option>
                    <option value="Public">Public</option>
                </select>
            </div>
            <fieldset class="mb-3">
                <legend class="h3">Reviewer</legend>
                <p class="text-secondary">SOP diperiksa sesuai urutan berikut.</p>
                <div id="submissionReviewers"></div>
                <button class="btn btn-outline-primary" type="button" data-add-approver="reviewer">Tambah Reviewer</button>
            </fieldset>
            <fieldset>
                <legend class="h3">Establisher</legend>
                <div id="submissionEstablishers"></div>
                <button class="btn btn-outline-primary" type="button" data-add-approver="establisher">Tambah Establisher</button>
            </fieldset>
            @foreach (['reviewer' => $reviewers, 'establisher' => $establishers] as $kind => $people)
                <template id="submission-{{ $kind }}-row">
                    <div class="d-flex align-items-end gap-2 mb-2">
                        <label class="form-label flex-grow-1 mb-0">
                            <span data-stage-label></span>
                            <select class="form-select" name="{{ $kind }}s" required>
                                <option value="">Pilih {{ ucfirst($kind) }}</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person['id'] }}">{{ $person['name'] }}@if ($person['organization_id']) · {{ $person['organization_id'] }}@endif</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="btn" type="button" data-remove-approver>Hapus</button>
                    </div>
                </template>
                @if ($people->isEmpty())
                    <p class="text-secondary mt-2">Belum ada akun lain yang berwenang sebagai {{ ucfirst($kind) }}. Hubungi administrator untuk mengatur izin.</p>
                @endif
            @endforeach
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <button class="btn" type="button" id="cancelSubmission">Batal</button>
            <button class="btn btn-primary" type="submit">Ajukan SOP</button>
        </div>
    </form>
</dialog>
