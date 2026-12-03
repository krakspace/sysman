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
                <x-button data-add-approver="reviewer">Tambah Reviewer</x-button>
            </fieldset>
            <fieldset>
                <legend class="h3">Establisher</legend>
                <div id="submissionEstablishers"></div>
                <x-button data-add-approver="establisher">Tambah Establisher</x-button>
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
                        <x-button variant="danger" data-remove-approver="">Hapus</x-button>
                    </div>
                </template>
                @if ($people->isEmpty())
                    <p class="text-secondary mt-2">Belum ada akun lain yang berwenang sebagai {{ ucfirst($kind) }}. Hubungi administrator untuk mengatur izin.</p>
                @endif
            @endforeach
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <x-button id="cancelSubmission">Batal</x-button>
            <x-button variant="primary" type="submit" aria-haspopup="dialog"
                data-confirm-title="Yakin ingin mengajukan SOP ini?"
                data-confirm-detail="SOP akan diteruskan ke Reviewer sesuai urutan yang dipilih."
                data-confirm-label="Ya, ajukan SOP">Ajukan SOP</x-button>
        </div>
    </form>
</dialog>
