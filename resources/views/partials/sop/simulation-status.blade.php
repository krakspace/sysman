@use('App\Services\SopStatus')

@php
    $color = match ($status) {
        SopStatus::InReview => 'info',
        SopStatus::NeedsRevision => 'warning',
        SopStatus::Approved, SopStatus::Signed => 'success',
        SopStatus::Rejected, SopStatus::Revoked => 'danger',
        default => 'secondary',
    };
@endphp

<span class="badge bg-{{ $color }}-lt">{{ $status->label() }}</span>
