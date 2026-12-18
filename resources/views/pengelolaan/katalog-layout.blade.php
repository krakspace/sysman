@extends('layouts.app')

@section('title', __($label))

@include('partials.sop.styles')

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
