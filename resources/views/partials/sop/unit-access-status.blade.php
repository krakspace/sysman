@if (array_key_exists('active_private_units', $unitAccess) && strcasecmp($document->visibility, 'Private') === 0)
    <section class="mb-4" aria-labelledby="active-private-units">
        <h3 id="active-private-units">{{ __('Akses SOP privat') }}</h3>
        <p class="text-secondary mb-2">{{ __('Drafter di unit pemilik memakai akses unit asal.') }}</p>
        <h4>{{ __('Unit tambahan dengan akses aktif') }}</h4>
        <ul class="list-group">
            @forelse ($unitAccess['active_private_units'] as $name)
                <li class="list-group-item text-break">{{ $name }}</li>
            @empty
                <li class="list-group-item text-secondary">{{ __('Belum ada akses aktif untuk unit tambahan.') }}</li>
            @endforelse
        </ul>
    </section>
@endif

@if (array_key_exists('invitations', $unitAccess))
    <section class="mb-4" aria-labelledby="unit-invitations">
        <h3 id="unit-invitations">{{ __('Undangan unit') }}</h3>
        <ul class="list-group">
            @forelse ($unitAccess['invitations'] as $invitation)
                @php
                    [$label, $tone] = match ($invitation['status']) {
                        'PENDING' => ['Menunggu persetujuan', 'neutral'],
                        'APPROVED' => ['Disetujui · akses aktif', 'success'],
                        'REJECTED' => ['Ditolak', 'danger'],
                        'CANCELLED' => ['Dibatalkan', 'neutral'],
                        default => ['Status belum tersedia', 'neutral'],
                    };
                @endphp
                <li class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <div class="fw-semibold text-break">{{ $invitation['organization_name'] }}</div>
                        <x-status-badge :tone="$tone">{{ $label }}</x-status-badge>
                    </div>
                    @if ($invitation['status'] === 'PENDING' && ($invitation['can_approve'] ?? false) === true && filled($invitation['approve_url'] ?? null))
                        <form method="post" action="{{ $invitation['approve_url'] }}" data-unit-invitation-approval>
                            @csrf
                            <input type="hidden" name="action" value="approve_invitation">
                            <input type="hidden" name="invited_unit_id" value="{{ $invitation['organization_id'] }}">
                            <x-button variant="primary" type="submit" class="btn-sm">
                                Setujui undangan<span class="visually-hidden"> untuk {{ $invitation['organization_name'] }}</span>
                            </x-button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="list-group-item text-secondary">{{ __('Belum ada undangan unit untuk versi ini.') }}</li>
            @endforelse
        </ul>
    </section>
@endif
