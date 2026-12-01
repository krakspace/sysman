@extends('layouts.app')
@section('title', $document->title)
@section('content')
    <div class="card mb-3"><div class="card-body">
        <dl>
            <dt>ID SOP</dt><dd>{{ $document->sop_id }}</dd>
            <dt>Nomor SOP</dt><dd>{{ $document->number }}</dd>
            <dt>Organisasi</dt><dd>{{ config('organizations')[$document->organization_id] ?? $document->organization_id }}</dd>
            <dt>Status</dt><dd>{{ $document->document_status }}</dd>
            <dt>Tanggal efektif</dt><dd>{{ $document->effective_date }}</dd>
        </dl>
        @php($content = json_decode($document->content, true))
        <h2>Isi SOP</h2>
        @if (is_array($content['ops'] ?? null))
            <div style="white-space: pre-wrap">@foreach ($content['ops'] as $operation)@if (is_string($operation['insert'] ?? null)){{ $operation['insert'] }}@endif @endforeach</div>
        @else
            <pre>{{ json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
        @endif
    </div></div>
    <div class="card"><div class="card-body">
        <h2>Riwayat versi</h2>
        <ul>
            @foreach ($history as $version)
                <li><a href="{{ route('pustaka.detail', $version->id) }}">Revisi {{ $version->revision }} · {{ $version->title }}</a> ({{ $version->document_status }})</li>
            @endforeach
        </ul>
    </div></div>
@endsection
