<ol class="list-unstyled mb-0">
    @foreach ($reviewSteps as $step)
        <li>
            Reviewer {{ $step->position }} · {{ $step->name }}
            @if ($step->initialed_at)
                <span class="badge bg-success-lt">{{ $editors->containsStrict($step->reviewer_id) ? 'Diedit dan disetujui' : 'Disetujui' }}</span>
            @elseif ($status === 'IN_REVIEW' && $current?->position === $step->position)
                <span class="badge bg-blue-lt">Sedang memeriksa</span>
            @else
                <span class="badge bg-secondary-lt">Menunggu</span>
            @endif
            @if (! $step->initialed_at && $editors->containsStrict($step->reviewer_id))
                <span class="badge bg-yellow-lt">Diedit</span>
            @endif
        </li>
    @endforeach
    @foreach ($establishmentSteps as $step)
        <li>
            Establisher {{ $step->position }} · {{ $step->name }}
            @if ($step->approved_at !== null)
                <span class="badge bg-success-lt">Sudah menyetujui</span>
            @else
                <span class="badge bg-secondary-lt">{{ match ($status) {
                    'WAITING_ESTABLISHMENT' => 'Menunggu penetapan',
                    'NEEDS_REVISION' => 'Menunggu revisi',
                    default => 'Menunggu review',
                } }}</span>
            @endif
        </li>
    @endforeach
</ol>
@if ($status === 'NEEDS_REVISION')
    <span class="badge bg-warning-lt">Perlu revisi oleh Drafter</span>
@elseif ($reviewSteps->isEmpty())
    <span class="text-secondary">Belum ada Reviewer yang ditetapkan</span>
@endif
