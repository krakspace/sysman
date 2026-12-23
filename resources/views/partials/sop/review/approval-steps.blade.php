@php
    $progressOnly = $progressOnly ?? false;
    $groups = [
        'Reviewer' => [$reviewSteps, 'initialed_at', 'reviewer_id', 'return'],
        'Establisher' => [$establishmentSteps, 'approved_at', 'establisher_id', 'return_establishment'],
    ];
@endphp

<h3>{{ __('Persetujuan revisi :revision', ['revision' => $document->revision]) }}</h3>

<div class="row g-3 mb-4">
    @foreach ($groups as $role => [$steps, $timeField, $approverField, $returnAction])
        <div class="col-12 col-md-6">
            <h4>{{ $role }}</h4>
            <ol class="list-group mb-0">
                @forelse ($steps->whereStrict('version_id', $document->id)->sortBy('position') as $step)
                    @php
                        $snapshot = (array) ($step->approval_snapshot ?? [
                            'version_id' => $step->version_id,
                            'name' => $step->signed_name ?? null,
                            'job_title' => $step->signed_job_title ?? null,
                        ]);
                        $snapshotVersion = $snapshot['version_id'] ?? null;
                        $approvedAt = $snapshotVersion === null || $snapshotVersion === $document->id ? $step->{$timeField} : null;
                        $approvedAt = $approvedAt ? \Illuminate\Support\Carbon::parse($approvedAt)->setTimezone('Asia/Jakarta') : null;
                        $paraf = $approvedAt && $snapshotVersion === $document->id && filled($snapshot['name'] ?? null) ? $snapshot : null;
                        $returned = ! $approvedAt && $document->workflow_status === 'NEEDS_REVISION'
                            && $revision?->version_id === $document->id && $revision?->action === $returnAction
                            && $revision?->actor_id === $step->{$approverField};
                        $isCurrentReviewer = ! $approvedAt && $role === 'Reviewer' && $document->workflow_status === 'IN_REVIEW'
                            && ($current?->version_id ?? null) === $document->id && $current?->position === $step->position;
                        $isCurrentEstablisher = ! $approvedAt && $role === 'Establisher'
                            && ($currentApprover['stage'] ?? null) === 'establisher' && $currentApprover['position'] === $step->position;
                        $status = match (true) {
                            $approvedAt !== null => $progressOnly ? 'Sudah disetujui' : 'Disetujui',
                            $returned => 'Dikembalikan untuk revisi',
                            default => $progressOnly ? 'Belum disetujui' : 'Menunggu persetujuan',
                        };
                    @endphp
                    <li class="list-group-item" data-approval-step @if ($isCurrentReviewer || $isCurrentEstablisher) aria-current="step" @endif>
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <span class="fw-semibold text-break">{{ $role }} {{ $step->position }} · {{ $paraf['name'] ?? $step->name }}</span>
                            <x-status-badge :tone="match (true) { $approvedAt !== null => 'success', $returned => 'warning', $isCurrentReviewer || $isCurrentEstablisher => 'info', default => 'neutral' }">
                                {{ __($status) }}
                            </x-status-badge>
                        </div>
                        @if ($isCurrentReviewer || $isCurrentEstablisher)
                            <div class="small text-primary mt-1">{{ __('Giliran saat ini') }}</div>
                        @endif
                        @if ($approvedAt)
                            <div class="small text-secondary mt-2">
                                <time datetime="{{ $approvedAt->toAtomString() }}">{{ $approvedAt->format('d/m/Y H:i') }} WIB</time>
                            </div>
                            @if ($paraf)
                                <div class="small mt-1">
                                    <strong>{{ $role === 'Establisher' ? __('Penetapan') : __('Paraf') }}</strong>
                                    {{ $paraf['name'] }}
                                    @if (filled($paraf['job_title'] ?? null))
                                        &middot; {{ $paraf['job_title'] }}
                                    @else
                                        &middot; {{ __('Jabatan saat persetujuan belum tercatat') }}
                                    @endif
                                </div>
                            @else
                                <div class="small text-secondary mt-1">{{ __('Rekaman nama dan jabatan untuk paraf versi ini belum tersedia.') }}</div>
                            @endif
                        @endif
                    </li>
                @empty
                    <li class="list-group-item text-secondary">{{ __('Belum ada :role pada versi ini.', ['role' => $role]) }}</li>
                @endforelse
            </ol>
        </div>
    @endforeach
</div>
