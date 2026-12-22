@extends('layouts.app')

@section('title', __('Daftar SOP'))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Pustaka SOP'],
        ['label' => 'Daftar SOP'],
    ]])
@endsection

@section('content')
    @php
        $pageAccess = \App\Http\Middleware\EnsurePageAccess::class;
        $viewingMasterList ??= false;
    @endphp
    @if ($pageAccess::allows(request(), $pageAccess::SOP_LIBRARY) && $pageAccess::allows(request(), $pageAccess::SOP_MASTER_LIST))
        <nav class="nav nav-tabs mb-3" aria-label="{{ __('Pustaka SOP') }}">
            <a @class(['nav-link', 'active' => !$viewingMasterList])
                href="{{ route($pageAccess::SOP_LIBRARY) }}" @unless ($viewingMasterList) aria-current="page" @endunless data-app-navigate>
                {{ __('Daftar SOP') }}
            </a>
            <a @class(['nav-link', 'active' => $viewingMasterList])
                href="{{ route($pageAccess::SOP_LIBRARY, ['tab' => 'master-list']) }}" @if ($viewingMasterList) aria-current="page" @endif data-app-navigate>
                {{ __('Master List SOP') }}
            </a>
        </nav>
    @endif

    @yield('library-content')
@endsection
