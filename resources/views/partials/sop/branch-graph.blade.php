@php
    $laneColors = ['#206bc4', '#7048e8', '#0ca678', '#d63939'];
    $activities = [
        'submit' => ['Diajukan', 'SOP diajukan untuk pemeriksaan', 'info'],
        'submitted' => ['Diajukan', 'SOP diajukan untuk pemeriksaan', 'info'],
        'revision_submitted' => ['Diajukan', 'Revisi SOP diajukan untuk pemeriksaan', 'info'],
        'edit' => ['Diperbarui', 'Mengedit SOP', 'info'],
        'draft_edited' => ['Diperbarui', 'Mengedit SOP', 'info'],
        'review_edited' => ['Diperbarui', 'Mengedit SOP', 'info'],
        'initial' => ['Disetujui', 'Memberi paraf', 'success'],
        'review_approved' => ['Disetujui', 'Memberi paraf', 'success'],
        'return' => ['Perlu revisi', 'Mengembalikan SOP untuk revisi', 'warning'],
        'returned' => ['Perlu revisi', 'Mengembalikan SOP untuk revisi', 'warning'],
        'return_establishment' => ['Perlu revisi', 'Mengembalikan SOP dari penetapan', 'warning'],
        'rejected' => ['Ditolak', 'Mengembalikan SOP untuk revisi', 'danger'],
        'resubmit' => ['Diajukan ulang', 'Mengajukan ulang SOP', 'info'],
        'resubmitted' => ['Diajukan ulang', 'Mengajukan ulang SOP', 'info'],
        'establishment_approved' => ['Disetujui', 'Menyetujui penetapan', 'success'],
        'establish' => ['Ditetapkan', 'Menetapkan SOP', 'success'],
        'established' => ['Ditetapkan', 'Menetapkan SOP', 'success'],
        'archive' => ['Diarsipkan', 'Mengarsipkan versi SOP', 'neutral'],
        'archived' => ['Diarsipkan', 'Mengarsipkan versi SOP', 'neutral'],
        'revision_started' => ['Cabang revisi', 'Membuat cabang revisi baru', 'info'],
        'revision_requested' => ['Revisi diminta', 'Membuat cabang revisi versi berikutnya', 'warning'],
        'drafter_assigned' => ['Drafter ditugaskan', 'Menugaskan Drafter', 'info'],
        'approvers_changed' => ['Approver diperbarui', 'Mengubah Reviewer atau Establisher', 'info'],
    ];
    $fieldLabels = ['title' => 'Judul', 'number' => 'Nomor', 'unit' => 'Unit penyusun', 'definition' => 'Pengertian', 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'procedure' => 'Prosedur', 'related' => 'Unit terkait'];
    $maxLanes = $branchGraph['max_lanes'] ?? 1;
    $laneStep = 18;
    $railWidth = max(24, $maxLanes * $laneStep + 8);
    $nodes = $branchGraph['nodes'] ?? [];
    $branches = $branchGraph['branches'] ?? [];
@endphp

<div>
    <h3 class="h3 mb-2">{{ __('Alur Proses & Cabang Revisi') }}</h3>

    @if (count($branches) > 0)
        <div class="d-flex flex-wrap gap-2 mb-3">
            @foreach ($branches as $branch)
                @php
                    $color = $laneColors[$branch['lane'] % count($laneColors)];
                @endphp
                <span class="sop-branch-pill" style="--branch-color: {{ $color }}">
                    <span class="sop-branch-dot" aria-hidden="true"></span>
                    <strong>{{ $branch['label'] }}</strong>
                    @if ($branch['parent_revision'] !== null)
                        <span class="text-secondary">&larr; v{{ $branch['parent_revision'] }}</span>
                    @endif
                    @if (filled($branch['status']))
                        <span class="text-secondary">&middot; {{ $branch['status'] === 'ACTIVE' ? __('Aktif') : __('Arsip') }}</span>
                    @elseif (filled($branch['workflow_status']))
                        <span class="text-secondary">&middot; {{ __('Proses') }}</span>
                    @endif
                </span>
            @endforeach
        </div>
    @endif

    @if (count($nodes) > 0)
        <ol class="sop-git-graph list-unstyled mb-0" role="list">
            @foreach ($nodes as $idx => $node)
                @php
                    [$label, $title, $tone] = $activities[$node['action']] ?? ['Aktivitas', $node['action'], 'neutral'];
                    $lane = $node['lane'];
                    $color = $laneColors[$lane % count($laneColors)];
                    $cx = 10 + $lane * $laneStep;
                    $parentLane = $node['parent_lane'];
                    $px = $parentLane !== null ? (10 + $parentLane * $laneStep) : null;
                    $parentEndsAtFork = $node['parent_ends_at_fork'] ?? false;
                    $changes = $node['changes'] ?? [];
                @endphp
                <li class="sop-git-node">
                    <div class="sop-git-rail" style="width: {{ $railWidth }}px;" aria-hidden="true">
                        <svg width="{{ $railWidth }}" height="100%" class="d-block">
                            @foreach ($node['lanes_before'] as $bLane)
                                @if (! ($parentEndsAtFork && $bLane === $parentLane))
                                    @php
                                        $bx = 10 + $bLane * $laneStep;
                                        $bColor = $laneColors[$bLane % count($laneColors)];
                                    @endphp
                                    <line x1="{{ $bx }}" y1="0" x2="{{ $bx }}" y2="14" stroke="{{ $bColor }}" stroke-width="2" />
                                @endif
                            @endforeach

                            @foreach ($node['lanes_after'] as $aLane)
                                @php
                                    $ax = 10 + $aLane * $laneStep;
                                    $aColor = $laneColors[$aLane % count($laneColors)];
                                @endphp
                                <line x1="{{ $ax }}" y1="14" x2="{{ $ax }}" y2="100%" stroke="{{ $aColor }}" stroke-width="2" />
                            @endforeach

                            @if ($px !== null)
                                <path d="M {{ $px }} 0 C {{ $px }} 9, {{ $cx }} 5, {{ $cx }} 14" fill="none" stroke="{{ $color }}" stroke-width="2" />
                            @endif

                            <circle cx="{{ $cx }}" cy="14" r="4.5" fill="{{ $color }}" stroke="var(--surface, #fff)" stroke-width="2" />
                        </svg>
                    </div>
                    <div class="sop-git-content">
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            <span class="sop-branch-tag" style="--branch-color: {{ $color }}">{{ $node['branch_label'] }}</span>
                            <x-status-badge :tone="$tone">{{ __($label) }}</x-status-badge>
                            @if ($node['is_branch_start'] && filled($node['parent_branch_label']))
                                <span class="small text-secondary">{{ __('cabang dari :parent', ['parent' => $node['parent_branch_label']]) }}</span>
                            @endif
                        </div>
                        <div class="fw-semibold small mt-1">{{ __($title) }}</div>
                        <div class="text-secondary small">
                            <time datetime="{{ $node['time']->toAtomString() }}">{{ $node['time']->format('d/m/Y H:i') }} WIB</time>
                            &middot; {{ $node['name'] ?: __('Pelaku tidak tercatat') }}
                        </div>
                        @if (! empty($changes['document_fields']))
                            <div class="small text-secondary mt-1">
                                <strong>{{ __('Bagian diubah:') }}</strong>
                                {{ implode(', ', array_map(fn ($field) => __($fieldLabels[$field] ?? $field), $changes['document_fields'])) }}
                            </div>
                        @endif
                        @if (filled($node['note'] ?? null))
                            <p class="small text-break mb-0 mt-1">{{ $node['note'] }}</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @else
        <p class="text-secondary mb-0">{{ __('Belum ada riwayat proses untuk SOP ini.') }}</p>
    @endif
</div>
