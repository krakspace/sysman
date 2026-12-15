@extends('layouts.app')

@section('title', __('Verifikasi persetujuan SOP'))

@section('content')
    <section class="card" aria-labelledby="verification-title">
        <div class="card-body">
            <h2 id="verification-title" class="card-title">{{ $verification['title'] ?? 'SOP tanpa judul' }}</h2>
            <p class="text-secondary">{{ $verification['number'] }} &middot; Revisi {{ $verification['revision'] }}</p>
            <x-status-badge tone="success" class="mb-3">{{ __('Persetujuan tercatat') }}</x-status-badge>
            <dl class="mb-0">
                <dt>{{ $verification['stage'] === 'reviewer' ? 'Reviewer' : 'Establisher' }}</dt>
                <dd>{{ $verification['name'] }}</dd>
                @if (filled($verification['job_title']))
                    <dt>{{ __('Jabatan') }}</dt><dd>{{ $verification['job_title'] }}</dd>
                @endif
                <dt>{{ __('Waktu persetujuan') }}</dt>
                <dd>{{ \Illuminate\Support\Carbon::parse($verification['approved_at'])->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</dd>
                <dt>Metode</dt><dd>QR</dd>
            </dl>
        </div>
    </section>
@endsection
