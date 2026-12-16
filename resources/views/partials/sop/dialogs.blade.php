@php
    $inlineConfirmation = $inlineConfirmation ?? false;
    $approvalScriptOnly = $approvalScriptOnly ?? false;
@endphp

{{-- Full PDF Preview Dialog --}}
@unless ($inlineConfirmation || $approvalScriptOnly)
<dialog id="large" class="modal-content sop-dialog sop-dialog-lg" aria-label="{{ __('Pratinjau PDF') }}">
    <div class="modal-header flex-wrap justify-content-between gap-2">
        <h2 id="pdfModalTitle" class="modal-title">{{ __('Pratinjau Dokumen PDF') }}</h2>
        <div class="d-flex align-items-center gap-2 flex-shrink-0">
            <x-button id="modalDownloadPdfBtn" variant="primary" class="btn-sm d-inline-flex align-items-center gap-1">
                <i data-icon="download"></i>
                <span>{{ __('Unduh PDF') }}</span>
            </x-button>
            <x-button id="pdfTab" href="#" class="btn-sm" target="_blank" rel="noopener" hidden>
                {{ __('Buka di tab baru') }}
            </x-button>
            @if ($includePreviewApproval ?? false)
                <x-button id="previewApproveBtn" variant="primary" class="btn-sm" aria-haspopup="dialog" hidden>{{ __('Setujui') }}</x-button>
            @endif
            <x-button class="btn-sm sop-dialog-close" icon="x" aria-label="{{ __('Tutup') }}" />
        </div>
    </div>
    <p id="pdfStatus" class="p-4 mb-0 text-muted" role="status"></p>
    @if ($includePreviewApproval ?? false)
        <p id="previewApprovalStatus" class="px-3 pt-2 text-secondary" role="status" hidden></p>
    @endif
    <iframe id="pdfViewer" class="sop-dialog-pdf-viewer" title="{{ __('Dokumen SOP dalam format PDF') }}" hidden></iframe>
</dialog>
@endunless

@if (($includePreviewApproval ?? false) && ! $approvalScriptOnly)
    @php($approvalId = $inlineConfirmation ? 'partinjauApproval' : 'approvalConfirm')
    @if ($inlineConfirmation)
        <section id="partinjauApproval" class="card p-3 mb-3" data-approval-inline aria-labelledby="partinjauApprovalTitle" hidden>
    @else
        <dialog id="approvalConfirmDialog" class="modal-content sop-dialog" data-confirmation-dialog aria-labelledby="approvalConfirmTitle" aria-describedby="approvalConfirmDocument">
    @endif
        <div class="{{ $inlineConfirmation ? 'mb-2' : 'modal-header' }}">
            <h2 id="{{ $approvalId }}Title" class="{{ $inlineConfirmation ? 'h3 mb-0' : 'modal-title' }}">{{ __('Yakin ingin menyetujui SOP ini?') }}</h2>
        </div>
        <form id="{{ $approvalId }}Form" method="post">
            @csrf
            <div class="{{ $inlineConfirmation ? 'mb-3' : 'modal-body' }}">
                <p id="{{ $approvalId }}Document" class="fw-medium text-break" data-approval-document></p>
                <div class="mb-3">
                    <label class="form-label" for="{{ $approvalId }}Method">{{ __('Metode persetujuan') }}</label>
                    <select class="form-select" id="{{ $approvalId }}Method" name="approval_method"
                        @if ($barcodeFromSso ?? false) aria-describedby="{{ $approvalId }}MethodHelp" @endif>
                        <option value="signature">TTD/paraf</option>
                        <option value="qr">QR</option>
                    </select>
                    @if ($barcodeFromSso ?? false)
                        <p class="form-hint mb-0" id="{{ $approvalId }}MethodHelp">{{ __('Barcode QR disediakan oleh SSO.') }}</p>
                    @endif
                </div>
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="confirmed" value="1" required>
                    <span class="form-check-label">{{ __('Saya sudah membaca SOP pada pratinjau.') }}</span>
                </label>
                <p class="text-danger mb-0" data-approval-error role="alert" hidden></p>
            </div>
            <div class="{{ $inlineConfirmation ? 'd-flex flex-wrap gap-2' : 'sop-dialog-actions' }}">
                <x-button data-approval-cancel :autofocus="! $inlineConfirmation">{{ __('Batal') }}</x-button>
                <x-button data-approval-submit variant="primary" type="submit"
                    data-confirm-title="{{ __('Setujui Draft') }}"
                    data-confirm-detail="{{ __('Yakin ingin menyetujui SOP ini?') }}"
                    data-confirm-label="{{ __('Ya, setujui') }}"
                    data-confirm-icon="question">{{ __('Ya, setujui') }}</x-button>
            </div>
        </form>
    @if ($inlineConfirmation)
        </section>
    @else
        </dialog>
    @endif
@endif

@if (($includePreviewApproval ?? false) && ! $inlineConfirmation)
    @pushOnce('scripts')
        <script defer src="{{ asset('modul-sop-pdf/preview-approval.js') }}?v={{ filemtime(public_path('modul-sop-pdf/preview-approval.js')) }}"></script>
    @endPushOnce
@endif

@if (!empty($includeReviewModal))
    <dialog id="decisionDialog" class="modal-content sop-dialog" aria-labelledby="decisionTitle">
        <div class="modal-header flex-wrap justify-content-between gap-2">
            <h2 id="decisionTitle" class="modal-title">{{ __('Keputusan pemeriksaan') }}</h2>
            <x-button class="btn-sm sop-dialog-close" icon="x">{{ __('Tutup') }}</x-button>
        </div>
        <div class="modal-body">
            <p id="decisionSummary"></p>
            <div id="reviewNoteGroup" class="mb-3">
                <label for="reviewNote" class="form-label">{{ __('Catatan pemeriksa') }}</label>
                <textarea id="reviewNote" class="form-control" rows="4" maxlength="3000" aria-describedby="reviewNoteHint"></textarea>
                <p id="reviewNoteHint" class="small text-muted mt-1 mb-0">{{ __('Wajib diisi jika SOP perlu revisi atau ditolak.') }}</p>
                <p id="reviewNoteError" class="small text-danger mt-1 mb-0" role="status" hidden>{{ __('Isi catatan pemeriksa sebelum menyimpan keputusan.') }}</p>
            </div>
            <p id="reviewFeedback" class="small text-danger" role="status" hidden></p>
            <div class="d-flex flex-wrap justify-content-end gap-2">
                <x-button variant="danger" :data-review-decision="\App\Services\Sop\SopReviewStatus::Rejected->value">Tolak</x-button>
                <button type="button" class="btn btn-outline-warning text-dark" data-review-decision="{{ \App\Services\Sop\SopReviewStatus::Revision->value }}">{{ __('Perlu revisi') }}</button>
                <x-button variant="primary" :data-review-decision="\App\Services\Sop\SopReviewStatus::Approved->value">Setujui</x-button>
            </div>
        </div>
    </dialog>
@endif

@unless ($inlineConfirmation)
    <div id="feedback" role="status" class="sop-toast" hidden></div>
@endunless
