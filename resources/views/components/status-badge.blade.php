@props(['tone' => null, 'status' => null])

@php($tone ??= match ($status) {
    'ACTIVE', 'Berlaku', 'Tersedia' => 'success',
    'REVOKED', 'Dicabut' => 'danger',
    'Dalam proses' => 'info',
    default => 'neutral',
})

<span {{ $attributes->class('badge app-status-badge')->merge(['data-status-tone' => $tone]) }}>{{ $slot->isEmpty() ? ($status === null ? '' : __($status)) : $slot }}</span>
