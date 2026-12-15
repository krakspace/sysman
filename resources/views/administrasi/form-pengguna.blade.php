@php
    $editing = $user->exists;
    $mode = $editing ? 'edit' : 'create';
    $formId = 'user-'.$mode.'-form';
    $errorBag = $editing ? 'default' : 'userCreate';
    $userErrors = $errors->getBag($errorBag);
@endphp

<x-modal :id="'user-'.$mode.'-modal'" :title="$editing ? __('Edit Pengguna') : __('Tambah Pengguna')" :open="$open">
    <form id="{{ $formId }}" method="post" action="{{ $editing ? route('admin.users.update', $user) : route('admin.users.store') }}">
        @include('administrasi.field-pengguna')
    </form>
    <x-slot:footer>
        <x-button data-bs-dismiss="modal">{{ __('Batal') }}</x-button>
        <x-button variant="primary" type="submit" :form="$formId"
            :data-confirm-title="$editing ? null : __('Buat Akun')"
            :data-confirm-detail="$editing ? null : __('Pastikan data akun dan peran pengguna sudah benar.')"
            :data-confirm-label="$editing ? null : __('Buat Akun')"
            :data-confirm-icon="$editing ? null : 'question'">{{ __('Simpan') }}</x-button>
    </x-slot:footer>
</x-modal>
