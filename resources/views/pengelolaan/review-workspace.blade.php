@php
    $usesSimsop = $usesSimsop ?? false;
    $progressOnly = request()->query('panel') === 'progress';
    $tabs = $progressOnly ? ['tracking' => 'Tracking', 'approval' => 'Progres Approval']
        : ['edit' => 'Edit draf', 'tracking' => 'Tracking', 'approval' => 'Approval'];
    $selectedTab = match (true) {
        $progressOnly, request()->filled('tracking_page') => 'tracking',
        request()->query('panel') === 'approval' => 'approval',
        ! $usesSimsop => 'tracking',
        $canEdit => 'edit',
        $detail['can_approve'] || ! empty($simsopApproverOptions) => 'approval',
        default => 'tracking',
    };
@endphp

<div class="px-3 py-2 text-secondary flex-shrink-0" data-workspace-version="{{ $document->id }}">
    <div class="fw-semibold text-body text-break">{{ $document->title }}</div>
    @if ($document->number)
        <div class="small">{{ $document->number }}</div>
    @endif
</div>

@if ($returnOnly ?? false)
    <div class="modal-body">
        @include('partials.sop.review.return-form', ['partinjauReturn' => true])
    </div>
@else
<div class="nav nav-tabs flex-nowrap overflow-x-auto overflow-y-hidden px-3 flex-shrink-0" role="tablist" aria-label="{{ __('Detail SOP') }}">
    @foreach ($tabs as $tab => $label)
        <button type="button" id="workspace-tab-{{ $tab }}" role="tab"
            @class(['nav-link text-nowrap flex-shrink-0', 'active' => $selectedTab === $tab])
            data-bs-toggle="tab" data-bs-target="#workspace-panel-{{ $tab }}"
            aria-selected="{{ $selectedTab === $tab ? 'true' : 'false' }}"
            @if ($selectedTab !== $tab) tabindex="-1" @endif>{{ __($label) }}</button>
    @endforeach
</div>

<div class="tab-content modal-body overflow-auto">
    @unless ($progressOnly)
    <section id="workspace-panel-edit" @class(['tab-pane', 'active' => $selectedTab === 'edit'])
        role="tabpanel" aria-labelledby="workspace-tab-edit" tabindex="0">
        @if ($revision && filled($revision->note) && (in_array($document->workflow_status, ['NEEDS_REVISION', 'DRAFT'], true) || ($document->workflow_status === 'IN_REVIEW' && $revision->action === 'return_establishment')))
            @php
                $revisionRole = $revision->action === 'return_establishment' ? 'Establisher' : 'Reviewer';
                $revisionActor = $revision->actor_name ?? null;
                $revisionHeading = match (true) {
                    $revision->action === 'revision_started' && filled($revisionActor) => __('Catatan revisi dari :name', ['name' => $revisionActor]),
                    $revision->action === 'revision_started' => __('Catatan revisi'),
                    filled($revision->position ?? null) && filled($revisionActor) => __('Catatan revisi dari :role :position (:name)', ['role' => $revisionRole, 'position' => $revision->position, 'name' => $revisionActor]),
                    filled($revision->position ?? null) => __('Catatan revisi dari :role :position', ['role' => $revisionRole, 'position' => $revision->position]),
                    filled($revisionActor) => __('Catatan revisi dari :role (:name)', ['role' => $revisionRole, 'name' => $revisionActor]),
                    default => __('Catatan revisi dari :role', ['role' => $revisionRole]),
                };
            @endphp
            <div class="alert alert-warning">
                <strong>{{ $revisionHeading }}</strong>
                <p class="mb-0 text-break">{{ $revision->note }}</p>
            </div>
        @endif
        @if ($detail['can_manage_approvers'])
            <x-button :href="route('sop.review.show', $document->id)">{{ __('Buka draf revisi') }}</x-button>
        @elseif ($canEdit)
            @include('partials.sop.review.edit-form', ['inModal' => true])
        @elseif ($detail['can_revise'])
            @include('partials.sop.open-revision', ['versionId' => $document->id])
        @else
            <p class="text-secondary mb-0">{{ __('Belum ada tindakan edit untuk akun Anda pada tahap ini.') }}</p>
        @endif
    </section>
    @endunless

    <section id="workspace-panel-tracking" @class(['tab-pane', 'active' => $selectedTab === 'tracking'])
        role="tabpanel" aria-labelledby="workspace-tab-tracking" tabindex="0">
        @include('partials.sop.review.timeline', ['timeline' => $timeline, 'document' => $document])
    </section>

    <section id="workspace-panel-approval" @class(['tab-pane', 'active' => $selectedTab === 'approval'])
        role="tabpanel" aria-labelledby="workspace-tab-approval" tabindex="0">
        @include('partials.sop.review.approval-steps', ['document' => $document, 'reviewSteps' => $reviewSteps, 'establishmentSteps' => $establishmentSteps, 'current' => $current])
        @unless ($progressOnly)
        @unless ($usesSimsop)
            @include('partials.sop.unit-access-status', ['unitAccess' => $detail['unit_access']])
        @endunless
        @if (! empty($simsopApproverOptions))
            <form method="post" action="{{ $simsopAction }}" class="border rounded p-3 mb-3" aria-labelledby="assignMissingApproversTitle">
                @csrf
                <h3 id="assignMissingApproversTitle">{{ __('Lengkapi penugasan SOP') }}</h3>
                <input type="hidden" name="action" value="assign_approvers">
                <input type="hidden" name="event_id" value="{{ $simsopEventId }}">
                @foreach ($simsopApproverOptions as $field => $candidates)
                    @php($label = $field === 'reviewer_id' ? 'Reviewer' : 'Establisher')
                    <label class="form-label" for="simsop-{{ $field }}">{{ $label }}</label>
                    <select class="form-select mb-3" id="simsop-{{ $field }}" name="{{ $field }}" required>
                        <option value="">{{ __('Pilih :role', ['role' => $label]) }}</option>
                        @foreach ($candidates as $candidate)
                            <option value="{{ $candidate->id }}">{{ $candidate->name }}</option>
                        @endforeach
                    </select>
                @endforeach
                <x-button variant="primary" type="submit">{{ __('Simpan penugasan') }}</x-button>
            </form>
        @endif
        @if ($detail['can_manage_approvers'])
            <form method="post" action="{{ $detail['actions']['edit_url'] }}" class="border rounded p-3 mb-3" data-approval-editor>
                @csrf
                @method('PATCH')
                <input type="hidden" name="lock_version" value="{{ $detail['lock_version'] }}">
                @include('partials.sop.review.approval-editor')
                <x-button variant="primary" type="submit">{{ __('Simpan approver') }}</x-button>
            </form>
        @endif
        @if ($detail['can_approve'])
            <x-button variant="primary" aria-haspopup="dialog" :data-submission-preview="$detail['actions']['preview_url']">{{ __('Pratinjau PDF dan setujui') }}</x-button>
        @elseif (empty($simsopApproverOptions))
            <p class="text-secondary mb-0">{{ __('Belum ada tindakan persetujuan untuk akun Anda pada tahap ini.') }}</p>
        @endif
        @if ($detail['can_return'])
            <details class="mt-3">
                <summary class="text-danger">{{ __('Kembalikan untuk revisi') }}</summary>
                <div class="mt-3">
                    @include('partials.sop.review.return-form')
                </div>
            </details>
        @endif
        @endunless
    </section>
</div>
@endif
