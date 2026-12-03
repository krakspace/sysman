@php
    $selectedTab = $canEdit ? 'edit' : ($canApproveEstablishment ? 'approval' : 'tracking');
@endphp

<div class="px-3 py-2 text-secondary flex-shrink-0" data-workspace-version="{{ $document->id }}">
    <div class="fw-semibold text-body text-break">{{ $document->title }}</div>
    @if ($document->number)
        <div class="small">{{ $document->number }}</div>
    @endif
</div>

<div class="nav nav-tabs flex-nowrap overflow-auto px-3 flex-shrink-0" role="tablist" aria-label="Detail SOP">
    @foreach (['edit' => 'Edit draf', 'tracking' => 'Tracking', 'approval' => 'Approval'] as $tab => $label)
        <button type="button" id="workspace-tab-{{ $tab }}" role="tab"
            @class(['nav-link text-nowrap flex-shrink-0', 'active' => $selectedTab === $tab])
            data-bs-toggle="tab" data-bs-target="#workspace-panel-{{ $tab }}"
            aria-selected="{{ $selectedTab === $tab ? 'true' : 'false' }}"
            @if ($selectedTab !== $tab) tabindex="-1" @endif>{{ $label }}</button>
    @endforeach
</div>

<div class="tab-content modal-body overflow-auto">
    <section id="workspace-panel-edit" @class(['tab-pane', 'active' => $selectedTab === 'edit']) role="tabpanel" aria-labelledby="workspace-tab-edit" tabindex="0">
        @if ($revision)
            <div class="alert alert-warning">
                <strong>Catatan revisi dari {{ $revision->action === 'return_establishment' ? 'Establisher' : 'Reviewer' }} {{ $revision->position }}</strong>
                <p class="mb-0 text-break">{{ $revision->note }}</p>
            </div>
        @endif
        @if ($canEdit)
            @include('pengelolaan.review-edit-form', ['inModal' => true])
        @else
            <p class="text-secondary mb-0">Draf dapat diedit oleh Reviewer yang sedang mendapat giliran atau penerima revisi.</p>
        @endif
    </section>

    <section id="workspace-panel-tracking" @class(['tab-pane', 'active' => $selectedTab === 'tracking']) role="tabpanel" aria-labelledby="workspace-tab-tracking" tabindex="0">
        @include('pengelolaan.review-timeline', ['timeline' => $timeline, 'document' => $document])
        <details class="border rounded p-3">
            <summary class="fw-medium">Status Reviewer dan Establisher</summary>
            <div class="mt-2">
                @include('pengelolaan.review-steps', ['status' => $document->workflow_status])
            </div>
        </details>
    </section>

    <section id="workspace-panel-approval" @class(['tab-pane', 'active' => $selectedTab === 'approval']) role="tabpanel" aria-labelledby="workspace-tab-approval" tabindex="0">
        @include('pengelolaan.approval-steps', ['document' => $document, 'reviewSteps' => $reviewSteps, 'establishmentSteps' => $establishmentSteps, 'current' => $current])
        @isset($unitAccess)
            @include('partials.sop.unit-access-status', ['unitAccess' => $unitAccess, 'document' => $document])
        @endisset
        @if ($canRevise && $document->workflow_status === 'NEEDS_REVISION')
            @if (($approvalEditor['can_update'] ?? false) === true && filled($approvalEditor['save_url'] ?? null))
                @include('pengelolaan.approval-editor', ['approvalEditor' => $approvalEditor, 'document' => $document, 'history' => $history])
            @else
                <p class="text-secondary mb-3">Perubahan susunan approver belum tersedia untuk versi ini.</p>
            @endif
        @endif
        @if ($canDecide || $canRevise)
            <form method="post" action="{{ route('sop.review.update', $document->id) }}">
                @csrf
                <input type="hidden" name="event_id" value="{{ $history->first()->id ?? 0 }}">
                @if ($canDecide)
                    <x-button variant="primary" type="submit" name="action" value="initial">Setujui</x-button>
                @else
                    <x-button variant="primary" type="submit" name="action" value="resubmit">Ajukan ulang</x-button>
                @endif
            </form>
        @elseif ($canApproveEstablishment)
            <form method="post" action="{{ route('sop.submissions.establish', $document->id) }}" data-establishment-form>
                @csrf
                <input type="hidden" name="event_id" value="{{ $history->first()->id ?? 0 }}">
                <x-button variant="primary" type="submit">Setujui penetapan</x-button>
            </form>
        @else
            <p class="text-secondary mb-0">Belum ada tindakan persetujuan untuk akun Anda pada tahap ini.</p>
        @endif
        @if ($canDecide || $canApproveEstablishment)
            <details class="mt-3">
                <summary class="text-danger">Kembalikan untuk revisi</summary>
                <div class="mt-3">
                    @include('pengelolaan.review-return-form')
                </div>
            </details>
        @endif
    </section>
</div>
