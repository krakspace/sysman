@php
    $ownerId = (string) ($unitAccess['owner_id'] ?? '');
    $private = strcasecmp($visibility, 'Private') === 0;
    $ownerAccess = 'Drafter di unit pemilik memakai akses unit asal. Unit asal tidak perlu dipilih lagi.';
@endphp

<div data-unit-fields data-owner-id="{{ $ownerId }}">
    @if (($unitAccess['can_edit_private'] ?? false) === true)
        @include('partials.sop.unit-selection', [
            'field' => 'private_unit_ids',
            'label' => 'Unit tambahan dengan akses privat',
            'help' => __($ownerAccess),
            'options' => $unitAccess['private_options'] ?? [],
            'selected' => old('private_unit_ids_present') ? old('private_unit_ids', []) : ($unitAccess['private_unit_ids'] ?? []),
            'hidden' => ! $private,
        ])
    @else
        <p class="form-hint mb-3" data-private-units @if (! $private) hidden @endif>{{ __($ownerAccess) }}</p>
    @endif
    @if (($unitAccess['can_invite'] ?? false) === true)
        @include('partials.sop.unit-selection', [
            'field' => 'invited_unit_ids',
            'label' => 'Undang unit untuk terlibat',
            'help' => __($prefix === 'revision' ? 'Simpan perubahan untuk mengirim undangan.' : 'Pilihan di draf dikirim saat SOP diajukan.').' '.__('Undangan yang menunggu persetujuan Reviewer belum memberi akses.'),
            'options' => $unitAccess['invitation_options'] ?? [],
            'selected' => old('invited_unit_ids_present') ? old('invited_unit_ids', []) : ($unitAccess['invited_unit_ids'] ?? []),
            'hidden' => false,
        ])
    @endif
</div>
