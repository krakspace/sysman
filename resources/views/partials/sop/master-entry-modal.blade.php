@php
    $id = $masterEntry ? 'master-edit-'.$masterEntry->id : 'master-create';
    $errorBag = 'master-'.($masterEntry->id ?? 'create');
    $open = $errors->getBag($errorBag)->any();
@endphp

<x-modal :id="$id.'-modal'" :title="$masterEntry ? __('Edit acuan') : __('Tambah acuan SOP')" :open="$open">
    <form id="{{ $id }}-form" method="post"
        action="{{ $masterEntry ? route('sop.master.update', $masterEntry->id) : route('sop.master.store') }}">
        @csrf
        @if ($masterEntry)
            @method('PATCH')
        @endif
        @foreach (['title' => __('Judul acuan'), 'organization_id' => __('Organisasi (opsional)'), 'sop_id' => __('ID SOP (opsional)')] as $field => $label)
            @php($value = $open ? old($field, $masterEntry->{$field} ?? '') : ($masterEntry->{$field} ?? ''))
            <div class="mb-3">
                <label class="form-label @if ($field === 'title') required @endif" for="{{ $id }}-{{ $field }}">{{ $label }}</label>
                <input class="form-control @error($field, $errorBag) is-invalid @enderror" id="{{ $id }}-{{ $field }}"
                    name="{{ $field }}" value="{{ is_scalar($value) ? $value : '' }}"
                    @switch($field)
                        @case('title') maxlength="180" required @break
                        @case('organization_id') maxlength="255" list="master-organization-options" @break
                        @default inputmode="numeric" maxlength="19"
                    @endswitch
                    @error($field, $errorBag) aria-invalid="true" aria-describedby="{{ $id }}-{{ $field }}-error" @enderror>
                @error($field, $errorBag)<div class="invalid-feedback" id="{{ $id }}-{{ $field }}-error">{{ $message }}</div>@enderror
            </div>
        @endforeach
    </form>
    <x-slot:footer>
        <x-button data-bs-dismiss="modal">{{ __('Batal') }}</x-button>
        <x-button :form="$id.'-form'" variant="primary" type="submit">{{ __('Simpan') }}</x-button>
    </x-slot:footer>
</x-modal>
