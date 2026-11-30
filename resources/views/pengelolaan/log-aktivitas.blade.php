@extends('layouts.app')

@section('title', 'Log Aktivitas')

@push('styles')
    <link rel="stylesheet" href="{{ asset('modul-sop-pdf/blade-sop.css') }}">
@endpush

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        $isSimulation ? ['label' => 'Daftar SOP', 'route' => 'sim.index'] : ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Audit'],
        ['label' => 'Log Aktivitas'],
    ]])
@endsection

@section('content')
    <div class="sop-module">
        <header class="sop-page-header mb-4">
            <h1>Log Aktivitas</h1>
            <p class="text-muted mb-0 mt-1">Riwayat tindakan yang tersimpan di database simulasi SOP.</p>
        </header>

        @if ($activities === null)
            <p class="alert alert-light border" role="status">Database simulasi SOP belum tersedia di lingkungan ini.</p>
        @else
            <section class="card sop-card shadow-sm" aria-label="Riwayat SOP">
                <form class="card-header d-flex flex-wrap align-items-end gap-3" method="get"
                    action="{{ route($isSimulation ? 'sim.audit' : 'audit.log-aktivitas') }}">
                    <div>
                        <label for="activityQuery" class="form-label small">Cari SOP atau pelaku</label>
                        <input id="activityQuery" class="form-control form-control-sm" type="search" name="q"
                            value="{{ $filters['q'] }}" placeholder="Judul, nomor, atau nama" maxlength="100">
                    </div>
                    <div>
                        <label for="activityAction" class="form-label small">Tindakan</label>
                        <select id="activityAction" class="form-select form-select-sm" name="action">
                            <option value="">Semua tindakan</option>
                            @foreach (\App\Services\SimulationActivity::ACTIONS as $value => $label)
                                <option value="{{ $value }}" @selected($filters['action'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 sop-table">
                        <thead>
                            <tr>
                                <th scope="col" class="ps-3">Waktu</th>
                                <th scope="col">Tindakan</th>
                                <th scope="col">SOP</th>
                                <th scope="col">Pelaku</th>
                                <th scope="col">Rincian</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($activities as $activity)
                                <tr>
                                    <td class="ps-3 py-3 text-nowrap small"><time datetime="{{ $activity->date_time }}">{{ $activity->display_time }}</time></td>
                                    <td>{{ \App\Services\SimulationActivity::ACTIONS[$activity->action] ?? $activity->action }}</td>
                                    <td>
                                        <strong>{{ $activity->sop_title }}</strong>
                                        <div class="text-muted small">{{ $activity->sop_code }} · Revisi {{ $activity->revision_number }}</div>
                                    </td>
                                    <td>
                                        {{ $activity->actor_name ?? 'Sistem' }}
                                        @if ($activity->reviewer_role)
                                            <div class="text-muted small">{{ match ($activity->reviewer_role) {
                                                'head_unit' => 'Kepala Unit',
                                                'atasan' => 'Atasan',
                                                'direktur' => 'Direktur',
                                                default => $activity->reviewer_role,
                                            } }}</div>
                                        @endif
                                    </td>
                                    <td class="sop-note small">
                                        @if (filled($activity->note))
                                            {{ $activity->note }}
                                        @elseif ($activity->action === 'revised' && $activity->parent_revision)
                                            Dari Revisi {{ $activity->parent_revision }}
                                        @elseif ($activity->action === 'signed' && $activity->sign_uuid)
                                            <span>ID tanda tangan {{ $activity->sign_uuid }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada aktivitas yang cocok.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($activities->hasPages())
                    <div class="card-footer">{{ $activities->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
                @endif
            </section>
        @endif
    </div>
@endsection
