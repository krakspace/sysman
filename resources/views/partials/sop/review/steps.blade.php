<ol class="list-unstyled mb-0">
    @foreach ($reviewSteps as $step)
        <li>
            Reviewer {{ $step->position }} · {{ $step->name }}
            @if ($step->initialed_at)
                <x-status-badge tone="success">{{ __($editors->containsStrict($step->reviewer_id) ? 'Diedit dan disetujui' : 'Disetujui') }}</x-status-badge>
            @elseif ($status === 'IN_REVIEW' && $current?->position === $step->position)
                <x-status-badge tone="info">{{ __('Sedang memeriksa') }}</x-status-badge>
            @else
                <x-status-badge>{{ __('Menunggu') }}</x-status-badge>
            @endif
            @if (! $step->initialed_at && $editors->containsStrict($step->reviewer_id))
                <x-status-badge tone="info">{{ __('Diedit') }}</x-status-badge>
            @endif
        </li>
    @endforeach
    @foreach ($establishmentSteps as $step)
        <li>
            Establisher {{ $step->position }} · {{ $step->name }}
            @if ($step->approved_at !== null)
                <x-status-badge tone="success">{{ __('Sudah menyetujui') }}</x-status-badge>
            @else
                <x-status-badge :tone="$status === 'NEEDS_REVISION' ? 'warning' : 'neutral'">{{ __(match ($status) {
                    'WAITING_ESTABLISHMENT' => 'Menunggu penetapan',
                    'NEEDS_REVISION' => 'Menunggu revisi',
                    default => 'Menunggu review',
                }) }}</x-status-badge>
            @endif
        </li>
    @endforeach
</ol>
@if ($status === 'NEEDS_REVISION')
    <x-status-badge tone="warning">{{ __('Perlu revisi oleh Drafter') }}</x-status-badge>
@elseif ($reviewSteps->isEmpty())
    <x-status-badge>{{ __('Belum ada Reviewer yang ditetapkan') }}</x-status-badge>
@endif
