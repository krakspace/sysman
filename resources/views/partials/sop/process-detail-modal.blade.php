<div class="d-flex flex-column gap-4">
    <section>
        <div class="fw-semibold text-body text-break">{{ $document->title ?? __('SOP tanpa judul') }}</div>
        @if (filled($document->number ?? null))
            <div class="small text-secondary">{{ $document->number }}</div>
        @endif
    </section>

    <section>
        <h3 class="h3 mb-2">{{ __('Daftar Draft & Revisi') }}</h3>
        <ul class="list-group list-group-flush border rounded">
            @foreach ($drafts as $draft)
                <li class="list-group-item d-flex align-items-center justify-content-between gap-2">
                    <div class="text-break">
                        <div class="fw-semibold">{{ $draft['label'] }}</div>
                        @if (filled($draft['meta'] ?? null))
                            <div class="small text-secondary">{{ $draft['meta'] }}</div>
                        @endif
                    </div>
                    @if (filled($draft['preview_url'] ?? null))
                        <x-action-button class="btn-sm flex-shrink-0" icon="file-type-pdf" label="Pratinjau PDF" aria-haspopup="dialog"
                            :data-published-preview="$draft['preview_url']" />
                    @else
                        <span class="badge bg-secondary-lt text-secondary flex-shrink-0">{{ __('Isi draf tidak tercatat') }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    <hr class="my-0">

    <section>
        @include('partials.sop.review.approval-steps', [
            'document' => $document,
            'reviewSteps' => $reviewSteps,
            'establishmentSteps' => $establishmentSteps,
            'current' => $current,
            'currentApprover' => $currentApprover,
            'revision' => $revision,
            'progressOnly' => true,
        ])
    </section>

    <hr class="my-0">

    <section>
        @if (! empty($branchGraph))
            @include('partials.sop.branch-graph', ['branchGraph' => $branchGraph])
        @else
            @include('partials.sop.review.timeline', ['timeline' => $timeline ?? collect(), 'document' => $document])
        @endif
    </section>
</div>
