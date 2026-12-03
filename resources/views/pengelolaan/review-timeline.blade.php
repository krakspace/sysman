@php
    $activities = [
        'submit' => ['Diajukan', 'SOP diajukan untuk pemeriksaan', 'blue'],
        'edit' => ['Diperbarui', 'Mengedit SOP', 'yellow'],
        'initial' => ['Disetujui', 'Memberi paraf', 'green'],
        'return' => ['Perlu revisi', 'Mengembalikan SOP dari review', 'red'],
        'return_establishment' => ['Perlu revisi', 'Mengembalikan SOP dari penetapan', 'red'],
        'establishment_approved' => ['Disetujui', 'Menyetujui penetapan', 'green'],
        'resubmit' => ['Diajukan ulang', 'Mengajukan ulang', 'blue'],
        'establish' => ['Ditetapkan', 'Menetapkan SOP', 'green'],
        'archive' => ['Diarsipkan', 'Mengarsipkan versi SOP', 'secondary'],
        'approver_changed' => ['Approver diperbarui', 'Mengubah Reviewer atau Establisher', 'yellow'],
        'visibility_changed' => ['Visibilitas diperbarui', 'Mengubah visibilitas SOP', 'blue'],
    ];
    $activities += [
        'submitted' => $activities['submit'],
        'draft_edited' => $activities['edit'],
        'review_approved' => $activities['initial'],
        'returned' => ['Perlu revisi', 'Mengembalikan SOP untuk revisi', 'red'],
        'rejected' => ['Ditolak', 'Mengembalikan SOP untuk revisi', 'red'],
        'resubmitted' => $activities['resubmit'],
        'established' => $activities['establish'],
        'archived' => $activities['archive'],
        'approvers_changed' => $activities['approver_changed'],
        'revision_created' => ['Revisi dibuat', 'Membuat versi revisi', 'blue'],
        'revision_started' => ['Revisi dimulai', 'Memulai revisi SOP', 'blue'],
        'revision_requested' => ['Revisi diminta', 'Meminta revisi SOP', 'red'],
        'shared_units_changed' => ['Akses unit diperbarui', 'Mengubah unit yang diberi akses', 'yellow'],
        'shared_access_approved' => ['Akses disetujui', 'Menyetujui akses unit', 'green'],
        'approvals_invalidated' => ['Persetujuan diulang', 'Mengatur ulang persetujuan', 'yellow'],
    ];
    $visibilityLabels = ['private' => 'Privat', 'public' => 'Publik', 'shared' => 'Dibagikan'];
    $loggedTimeline = ($timeline ?? collect())
        ->map(fn ($events) => $events->reject(fn (array $event): bool => $event['action'] === 'submit' && blank($event['name'] ?? null)))
        ->filter(fn ($events): bool => $events->isNotEmpty());
@endphp

<h3>Tahapan SOP</h3>

@forelse ($loggedTimeline as $date => $events)
    <h4 class="bg-orange-lt rounded px-3 py-2 mb-3">
        <time class="text-body" datetime="{{ $date }}">{{ $events->first()['time']->locale('id')->translatedFormat('l, j F Y') }}</time>
    </h4>
    <ol class="timeline sop-tracking-timeline mb-4 ms-2" role="list">
        @foreach ($events as $event)
            @php
                [$label, $title, $color] = $activities[$event['action']] ?? ['Aktivitas', $event['action'], 'secondary'];
                $visibility = $event['visibility_change'] ?? [];
                $hasVisibilityChange = isset($visibility['before'], $visibility['after']);
                $approverChanges = $event['approver_changes'] ?? [];
                $note = filled($event['note'] ?? null) ? $event['note'] : ($event['rejection_reason'] ?? null);
            @endphp
            <li class="timeline-event">
                <span class="timeline-event-icon bg-{{ $color }}-lt rounded-circle" aria-hidden="true"></span>
                <div class="timeline-event-card">
                    <span class="badge bg-{{ $color }}-lt"><span class="text-body">{{ $label }}</span></span>
                    <div class="fw-semibold mt-1">{{ $title }}</div>
                    <div class="text-secondary small">
                        <time datetime="{{ $event['time']->toAtomString() }}">{{ $event['time']->format('H:i') }} WIB</time>
                        &middot; {{ $event['name'] ?? 'Pelaku tidak tercatat' }}
                        @if (filled($event['actor_role'] ?? null))
                            ({{ $event['actor_role'] }})
                        @endif
                        &middot; Revisi {{ $event['revision'] ?? $document->revision }}
                        @if (filled($event['position'] ?? null))
                            &middot; Tahap {{ $event['position'] }}
                        @endif
                    </div>
                    @if ($hasVisibilityChange)
                        <p class="small text-break mb-0 mt-1">
                            <strong>Visibilitas</strong>
                            {{ $visibilityLabels[strtolower($visibility['before'])] ?? $visibility['before'] }}
                            &rarr;
                            {{ $visibilityLabels[strtolower($visibility['after'])] ?? $visibility['after'] }}
                        </p>
                    @endif
                    @foreach (['added' => 'Ditambahkan', 'removed' => 'Dihapus'] as $change => $changeLabel)
                        @if (!empty($approverChanges[$change]))
                            <p class="small fw-semibold mb-0 mt-1">{{ $changeLabel }}</p>
                            <ul class="small mb-0">
                                @foreach ($approverChanges[$change] as $approver)
                                    <li>{{ $approver['name'] }} @if (filled($approver['role'] ?? null)) ({{ $approver['role'] }}) @endif</li>
                                @endforeach
                            </ul>
                        @endif
                    @endforeach
                    @if (filled($note))
                        <p class="small text-break mb-0 mt-1">{{ $note }}</p>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
@empty
    <p class="text-secondary mb-3">Belum ada riwayat aksi yang tersedia untuk versi SOP ini.</p>
@endforelse
