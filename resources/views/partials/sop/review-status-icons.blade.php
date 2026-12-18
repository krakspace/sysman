{{-- Tabler outline icons, MIT. See public/tabler/icons/LICENSE. --}}
<template id="reviewStatusIcons">
    <svg data-status="{{ \App\Services\Sop\SopReviewStatus::Approved->value }}" class="icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M5 12l4 4l10 -10"/>
    </svg>
    <svg data-status="{{ \App\Services\Sop\SopReviewStatus::Revision->value }}" class="icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M9 14l-4 -4l4 -4M5 10h11a4 4 0 1 1 0 8h-1"/>
    </svg>
    <svg data-status="{{ \App\Services\Sop\SopReviewStatus::Rejected->value }}" class="icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M18 6l-12 12M6 6l12 12"/>
    </svg>
</template>
