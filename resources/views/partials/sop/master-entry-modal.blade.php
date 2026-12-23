@php
    $id = $masterEntry ? 'master-edit-'.$masterEntry->id : 'master-create';
    $errorBag = 'master-'.($masterEntry->id ?? 'create');
    $open = $errors->getBag($errorBag)->any();
@endphp

<x-modal :id="$id.'-modal'" size="md" :title="$masterEntry ? __('Edit acuan') : __('Tambah acuan SOP')" :open="$open">
    <form id="{{ $id }}-form" method="post"
        action="{{ $masterEntry ? route('sop.master.update', $masterEntry->id) : route('sop.master.store') }}">
        @csrf
        @if ($masterEntry)
            @method('PATCH')
        @endif
        @foreach ([
            'title' => [__('Judul acuan'), __('Contoh: Pedoman Keselamatan Pasien Rumah Sakit')],
            'organization_id' => [__('Organisasi (opsional)'), __('Contoh: Kementerian Kesehatan RI')],
            'sop_id' => [__('ID SOP (opsional)'), __('Contoh: 14')],
        ] as $field => [$label, $placeholder])
            @php($value = $open ? old($field, $masterEntry->{$field} ?? '') : ($masterEntry->{$field} ?? ''))
            <x-form-field @class(['mb-3' => ! $loop->last]) :field-id="$id.'-'.$field" :label="$label" :required="$field === 'title'"
                :error="$errors->getBag($errorBag)->first($field)">
                <input class="form-control @error($field, $errorBag) is-invalid @enderror" id="{{ $id }}-{{ $field }}"
                    name="{{ $field }}" value="{{ is_scalar($value) ? $value : '' }}" placeholder="{{ $placeholder }}"
                    @switch($field)
                        @case('title') maxlength="180" required @break
                        @case('organization_id') maxlength="255" list="master-organization-options" @break
                        @default inputmode="numeric" maxlength="19"
                    @endswitch
                    @error($field, $errorBag) aria-invalid="true" aria-describedby="{{ $id }}-{{ $field }}-error" @enderror>
            </x-form-field>
        @endforeach
    </form>
    <x-slot:footer>
        <x-button data-bs-dismiss="modal">{{ __('Batal') }}</x-button>
        <x-button :form="$id.'-form'" variant="primary" type="submit">{{ __('Simpan') }}</x-button>
    </x-slot:footer>
</x-modal>
