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
                <li class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="text-break">
                        <div class="fw-semibold">{{ $draft['label'] }}</div>
                        @if (filled($draft['meta'] ?? null))
                            <div class="small text-secondary">{{ $draft['meta'] }}</div>
                        @endif
                    </div>
                    <x-button class="btn-sm" icon="file-type-pdf" aria-haspopup="dialog" :data-published-preview="$draft['preview_url']">
                        {{ __('Pratinjau PDF') }}
                    </x-button>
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
        @include('partials.sop.review.timeline', ['timeline' => $timeline, 'document' => $document])
    </section>
</div>
