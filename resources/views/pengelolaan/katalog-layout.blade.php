@extends('layouts.app')

@section('title', __($label))

@push('styles')
    <link rel="stylesheet" href="{{ asset('modul-sop-pdf/blade-sop.css') }}">
@endpush

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => $section],
        ['label' => $label],
    ]])
@endsection

@section('content')
    <div class="sop-module">
        @yield('workspace')
    </div>
@endsection
