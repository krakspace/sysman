@extends('layouts.app')

@php($title = __('Edit Pengguna'))

@section('title', $title)

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Pengguna', 'route' => 'admin.users.index'],
        ['label' => $title],
    ]])
@endsection

@section('content')
    <form class="card" method="post" action="{{ route('admin.users.update', $user) }}">
        <div class="card-body">
            @include('administrasi.field-pengguna')
        </div>
        <div class="card-footer app-form-actions">
            <div class="btn-list justify-content-end">
                <x-button :href="route('admin.users.index')">{{ __('Batal') }}</x-button>
                <x-button variant="primary" type="submit">{{ __('Simpan') }}</x-button>
            </div>
        </div>
    </form>
@endsection
