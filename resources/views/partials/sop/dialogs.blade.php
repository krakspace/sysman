{{-- Full PDF Preview Dialog --}}
<dialog id="large" class="modal-content sop-dialog sop-dialog-lg" aria-label="Pratinjau PDF">
    <div class="modal-header flex-wrap justify-content-between gap-2">
        <h2 id="pdfModalTitle" class="modal-title">Pratinjau Dokumen PDF</h2>
        <div class="d-flex align-items-center gap-2 flex-shrink-0">
            <x-button id="modalDownloadPdfBtn" variant="primary" class="btn-sm d-inline-flex align-items-center gap-1">
                <i data-icon="download"></i>
                <span>Unduh PDF</span>
            </x-button>
            <x-button id="pdfTab" href="#" class="btn-sm" target="_blank" rel="noopener" hidden>
                Buka di tab baru
            </x-button>
            @if ($includePreviewApproval ?? false)
                <x-button id="previewApproveBtn" variant="primary" class="btn-sm" aria-haspopup="dialog" hidden>Setujui</x-button>
            @endif
            <x-button class="btn-sm sop-dialog-close" aria-label="Tutup">
                <i data-icon="x"></i>
            </x-button>
        </div>
    </div>
    <p id="pdfStatus" class="p-4 mb-0 text-muted" role="status"></p>
    @if ($includePreviewApproval ?? false)
        <p id="previewApprovalStatus" class="px-3 pt-2 text-secondary" role="status" hidden></p>
    @endif
    <iframe id="pdfViewer" class="sop-dialog-pdf-viewer" title="Dokumen SOP dalam format PDF" hidden></iframe>
</dialog>

@if ($includePreviewApproval ?? false)
    <dialog id="approvalConfirmDialog" class="modal-content sop-dialog" data-confirmation-dialog aria-labelledby="approvalConfirmTitle" aria-describedby="approvalConfirmDocument">
        <div class="modal-header">
            <h2 id="approvalConfirmTitle" class="modal-title">Yakin ingin menyetujui SOP ini?</h2>
        </div>
        <form id="approvalConfirmForm" method="post">
            @csrf
            <div class="modal-body">
                <p id="approvalConfirmDocument" class="fw-medium text-break"></p>
                <div class="mb-3">
                    <label class="form-label" for="approvalMethod">Metode persetujuan</label>
                    <select class="form-select" id="approvalMethod" name="approval_method"
                        @if ($barcodeFromSso ?? false) aria-describedby="approvalMethodHelp" @endif>
                        <option value="signature">TTD/paraf</option>
                        <option value="qr">QR</option>
                    </select>
                    @if ($barcodeFromSso ?? false)
                        <p class="form-hint mb-0" id="approvalMethodHelp">Barcode QR disediakan oleh SSO.</p>
                    @endif
                </div>
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="confirmed" value="1" required>
                    <span class="form-check-label">Saya sudah membaca SOP pada pratinjau.</span>
                </label>
                <p id="approvalConfirmError" class="text-danger mb-0" role="alert" hidden></p>
            </div>
            <div class="sop-dialog-actions">
                <x-button id="cancelPreviewApproval" autofocus>Batal</x-button>
                <x-button id="submitPreviewApproval" variant="primary" type="submit">Ya, setujui</x-button>
            </div>
        </form>
    </dialog>
    @pushOnce('scripts')
        <script defer src="{{ asset('modul-sop-pdf/preview-approval.js') }}"></script>
    @endPushOnce
@endif

@if (!empty($includeReviewModal))
    <dialog id="decisionDialog" class="modal-content sop-dialog" aria-labelledby="decisionTitle">
        <div class="modal-header flex-wrap justify-content-between gap-2">
            <h2 id="decisionTitle" class="modal-title">Keputusan pemeriksaan</h2>
            <x-button class="btn-sm sop-dialog-close">Tutup</x-button>
        </div>
        <div class="modal-body">
            <p id="decisionSummary"></p>
            <div id="reviewNoteGroup" class="mb-3">
                <label for="reviewNote" class="form-label">Catatan pemeriksa</label>
                <textarea id="reviewNote" class="form-control" rows="4" maxlength="3000" aria-describedby="reviewNoteHint"></textarea>
                <p id="reviewNoteHint" class="small text-muted mt-1 mb-0">Wajib diisi jika SOP perlu revisi atau ditolak.</p>
                <p id="reviewNoteError" class="small text-danger mt-1 mb-0" role="status" hidden>Isi catatan pemeriksa sebelum menyimpan keputusan.</p>
            </div>
            <p id="reviewFeedback" class="small text-danger" role="status" hidden></p>
            <div class="d-flex flex-wrap justify-content-end gap-2">
                <x-button variant="danger" :data-review-decision="\App\Services\Sop\SopReviewStatus::Rejected->value">Tolak</x-button>
                <button type="button" class="btn btn-outline-warning text-dark" data-review-decision="{{ \App\Services\Sop\SopReviewStatus::Revision->value }}">Perlu revisi</button>
                <x-button variant="primary" :data-review-decision="\App\Services\Sop\SopReviewStatus::Approved->value">Setujui</x-button>
            </div>
        </div>
    </dialog>
@endif

<div id="feedback" role="status" class="sop-toast" hidden></div>
