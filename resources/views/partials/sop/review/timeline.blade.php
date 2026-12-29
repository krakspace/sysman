@php
    $activities = [
        'submit' => ['Diajukan', 'SOP diajukan untuk pemeriksaan', 'info'],
        'edit' => ['Diperbarui', 'Mengedit SOP', 'info'],
        'initial' => ['Disetujui', 'Memberi paraf', 'success'],
        'return' => ['Perlu revisi', 'Mengembalikan SOP dari review', 'warning'],
        'return_establishment' => ['Perlu revisi', 'Mengembalikan SOP dari penetapan', 'warning'],
        'establishment_approved' => ['Disetujui', 'Menyetujui penetapan', 'success'],
        'resubmit' => ['Diajukan ulang', 'Mengajukan ulang', 'info'],
        'establish' => ['Ditetapkan', 'Menetapkan SOP', 'success'],
        'archive' => ['Diarsipkan', 'Mengarsipkan versi SOP', 'neutral'],
        'approver_changed' => ['Approver diperbarui', 'Mengubah Reviewer atau Establisher', 'info'],
        'visibility_changed' => ['Visibilitas diperbarui', 'Mengubah visibilitas SOP', 'info'],
    ];
    $activities += [
        'submitted' => $activities['submit'],
        'revision_submitted' => $activities['submit'],
        'draft_edited' => $activities['edit'],
        'review_edited' => $activities['edit'],
        'review_approved' => $activities['initial'],
        'returned' => ['Perlu revisi', 'Mengembalikan SOP untuk revisi', 'warning'],
        'rejected' => ['Ditolak', 'Mengembalikan SOP untuk revisi', 'danger'],
        'resubmitted' => $activities['resubmit'],
        'established' => $activities['establish'],
        'archived' => $activities['archive'],
        'approvers_changed' => $activities['approver_changed'],
        'revision_created' => ['Revisi dibuat', 'Membuat versi revisi', 'info'],
        'revision_started' => ['Revisi dimulai', 'Memulai revisi SOP', 'info'],
        'revision_requested' => ['Revisi diminta', 'Meminta revisi SOP', 'warning'],
        'draft_created' => ['Draf dibuat', 'Membuat draf SOP', 'info'],
        'draft_saved' => ['Draf disimpan', 'Menyimpan perubahan draf SOP', 'info'],
        'drafter_assigned' => ['Drafter ditugaskan', 'Menugaskan Drafter untuk mengerjakan revisi', 'info'],
        'shared_units_changed' => ['Akses unit diperbarui', 'Mengubah unit yang diberi akses', 'info'],
        'shared_access_approved' => ['Akses disetujui', 'Menyetujui akses unit', 'success'],
        'unit_access_changed' => ['Akses dan undangan diperbarui', 'Memperbarui akses privat atau undangan unit', 'info'],
        'unit_invitation_approved' => ['Undangan disetujui', 'Mengaktifkan akses unit undangan', 'success'],
        'approvals_invalidated' => ['Persetujuan diulang', 'Mengatur ulang persetujuan', 'info'],
    ];
    $visibilityLabels = ['private' => 'Privat', 'public' => 'Publik', 'shared' => 'Dibagikan'];
    $loggedTimeline = ($timeline ?? collect())
        ->map(fn ($events) => $events->reject(fn (array $event): bool => $event['action'] === 'submit' && blank($event['name'] ?? null)))
        ->filter(fn ($events): bool => $events->isNotEmpty());
@endphp

<h3>{{ __('Tahapan SOP') }}</h3>

@forelse ($loggedTimeline as $date => $events)
    <h4 class="bg-orange-lt rounded px-3 py-2 mb-3">
        <time class="text-body" datetime="{{ $date }}">{{ $events->first()['time']->locale(app()->getLocale())->translatedFormat('l, j F Y') }}</time>
    </h4>
    <ol class="timeline sop-tracking-timeline mb-4 ms-2" role="list">
        @foreach ($events as $event)
            @php
                [$label, $title, $tone] = $activities[$event['action']] ?? ['Aktivitas', $event['action'], 'neutral'];
                $visibility = $event['visibility_change'] ?? [];
                $hasVisibilityChange = isset($visibility['before'], $visibility['after']);
                $approverChanges = $event['approver_changes'] ?? [];
                $changes = $event['changes'] ?? [];
                $fieldLabels = ['title' => 'Judul', 'number' => 'Nomor', 'unit' => 'Unit penyusun', 'definition' => 'Pengertian', 'purpose' => 'Tujuan', 'policy' => 'Kebijakan', 'procedure' => 'Prosedur', 'related' => 'Unit terkait'];
                $note = filled($event['note'] ?? null) ? $event['note'] : ($event['rejection_reason'] ?? null);
            @endphp
            <li class="timeline-event">
                <span class="timeline-event-icon app-status-badge rounded-circle" data-status-tone="{{ $tone }}" aria-hidden="true"></span>
                <div class="timeline-event-card">
                    <x-status-badge :tone="$tone">{{ __($label) }}</x-status-badge>
                    <div class="fw-semibold mt-1">{{ __($title) }}</div>
                    <div class="text-secondary small">
                        <time datetime="{{ $event['time']->toAtomString() }}">{{ $event['time']->format('H:i') }} WIB</time>
                        &middot; {{ $event['name'] ?? __('Pelaku tidak tercatat') }}
                        @if (filled($event['actor_role'] ?? null))
                            ({{ $event['actor_role'] }})
                        @endif
                        &middot; {{ __('Revisi :revision', ['revision' => $event['revision'] ?? $document->revision]) }}
                        @if (filled($event['position'] ?? null))
                            &middot; {{ __('Tahap :position', ['position' => $event['position']]) }}
                        @endif
                    </div>
                    @if ($hasVisibilityChange)
                        <p class="small text-break mb-0 mt-1">
                            <strong>{{ __('Visibilitas') }}</strong>
                            {{ __($visibilityLabels[strtolower($visibility['before'])] ?? $visibility['before']) }}
                            &rarr;
                            {{ __($visibilityLabels[strtolower($visibility['after'])] ?? $visibility['after']) }}
                        </p>
                    @endif
                    @foreach (['added' => 'Ditambahkan', 'removed' => 'Dihapus'] as $change => $changeLabel)
                        @if (!empty($approverChanges[$change]))
                            <p class="small fw-semibold mb-0 mt-1">{{ __($changeLabel) }}</p>
                            <ul class="small mb-0">
                                @foreach ($approverChanges[$change] as $approver)
                                    <li>{{ $approver['name'] }} @if (filled($approver['role'] ?? null)) ({{ $approver['role'] }}) @endif</li>
                                @endforeach
                            </ul>
                        @endif
                    @endforeach
                    @if (! empty($approverChanges['order']))
                        <p class="small mb-0 mt-1"><strong>{{ __('Urutan baru') }}</strong> {{ implode(' → ', $approverChanges['order']) }}</p>
                    @endif
                    @if (! empty($changes['document_fields']))
                        <p class="small mb-0 mt-1"><strong>{{ __('Bagian diubah') }}</strong>
                            {{ implode(', ', array_map(fn ($field) => __($fieldLabels[$field] ?? $field), $changes['document_fields'])) }}
                        </p>
                    @endif
                    @if ($event['action'] === 'unit_invitation_approved' && isset($changes['organization_id']))
                        <p class="small mb-0 mt-1"><strong>{{ __('Unit') }}</strong> {{ $changes['organization_id'] }}</p>
                    @endif
                    @if ($event['action'] === 'unit_access_changed')
                        @foreach (['private_unit_ids' => 'Akses privat', 'invited_unit_ids' => 'Undangan'] as $field => $label)
                            @if (($changes['before'][$field] ?? []) !== ($changes['after'][$field] ?? []))
                                <p class="small mb-0 mt-1"><strong>{{ __($label) }}</strong>
                                    {{ implode(', ', $changes['before'][$field]) ?: __('Kosong') }}
                                    &rarr; {{ implode(', ', $changes['after'][$field]) ?: __('Kosong') }}
                                </p>
                            @endif
                        @endforeach
                    @endif
                    @if (filled($note))
                        <p class="small text-break mb-0 mt-1">{{ $note }}</p>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
@empty
    <p class="text-secondary mb-3">{{ __('Belum ada riwayat aksi yang tersedia untuk versi SOP ini.') }}</p>
@endforelse

@if (isset($tracking) && $tracking->hasPages())
    <nav class="d-flex gap-2" aria-label="{{ __('Halaman riwayat') }}">
        @if ($tracking->previousPageUrl())
            <x-button :href="$tracking->previousPageUrl()" data-review-tracking-page>{{ __('Riwayat lebih baru') }}</x-button>
        @endif
        @if ($tracking->nextPageUrl())
            <x-button :href="$tracking->nextPageUrl()" data-review-tracking-page>{{ __('Riwayat lebih lama') }}</x-button>
        @endif
    </nav>
@endif
