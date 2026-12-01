@extends('layouts.app')

@use('App\Services\SopStatus')

@php($signingQueue = $signingQueue ?? false)
@section('title', $signingQueue ? 'Tanda Tangan SOP' : 'Daftar SOP')
@section('description', $signingQueue ? 'SOP yang sudah disetujui dan menunggu tanda tangan Anda.' : $user->name.' · '.$user->getRoleNames()->implode(', ').' · '.$user->organization_code)

@section('page-actions')
    @if (!$signingQueue && $user->can('sop.draft'))
        <form action="{{ route('sim.create') }}" method="post">
            @csrf
            <button class="btn btn-primary" type="submit">
                @include('partials.icon', ['path' => 'M12 5v14M5 12h14'])
                Buat draf SOP
            </button>
        </form>
    @endif
@endsection

@section('content')
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover table-vcenter card-table">
                <thead>
                    <tr>
                        <th scope="col">Dokumen</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($documents as $doc)
                        <tr>
                            <td>
                                <strong>{{ $doc->sop_title }}</strong>
                                <div class="text-secondary small">{{ $doc->sop_code }}</div>
                            </td>
                            <td>@include('partials.sop.simulation-status', ['status' => SopStatus::from($doc->status)])</td>
                            <td class="text-end">
                                <a class="btn btn-outline-primary btn-sm" href="{{ route('sim.show', $doc->id) }}">{{ $signingQueue ? 'Buka untuk tanda tangan' : 'Buka SOP' }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3"><div class="empty py-4">{{ $signingQueue ? 'Tidak ada SOP yang menunggu tanda tangan.' : 'Belum ada SOP yang tersedia untuk akun ini.' }}</div></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
