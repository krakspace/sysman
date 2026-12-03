@php
    $selectedTab = $canEdit ? 'edit' : ($canApproveEstablishment ? 'approval' : 'tracking');
    $actions = [
        'edit' => 'Mengedit SOP',
        'initial' => 'Memberi paraf',
        'return' => 'Mengembalikan SOP dari review',
        'return_establishment' => 'Mengembalikan SOP dari penetapan',
        'establishment_approved' => 'Menyetujui penetapan',
        'resubmit' => 'Mengajukan ulang',
    ];
@endphp

<div class="px-3 py-2 text-secondary flex-shrink-0">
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
        <h3>Tahapan SOP</h3>
        @include('pengelolaan.review-steps', ['status' => $document->workflow_status, 'showDates' => true])

        @if ($canEdit)
            <h3 class="mt-4">Riwayat review</h3>
            <ul class="list-group list-group-flush">
                @forelse ($history as $event)
                    <li class="list-group-item px-0">
                        <div>{{ $event->name }} · {{ $actions[$event->action] }} · Tahap {{ $event->position }}</div>
                        <div class="small text-secondary">{{ $event->created_at }}</div>
                        @if ($event->note)
                            <p class="mt-1 mb-0">{{ $event->note }}</p>
                        @endif
                    </li>
                @empty
                    <li class="list-group-item px-0 text-secondary">Belum ada tindakan.</li>
                @endforelse
            </ul>
        @endif
    </section>

    <section id="workspace-panel-approval" @class(['tab-pane', 'active' => $selectedTab === 'approval']) role="tabpanel" aria-labelledby="workspace-tab-approval" tabindex="0">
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
