@props(['id', 'title', 'open' => false])

<div {{ $attributes->class('modal')->merge(['id' => $id, 'tabindex' => '-1', 'aria-labelledby' => $id.'-title']) }}
    data-app-modal @if ($open) data-modal-open @endif>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="{{ $id }}-title">{{ $title }}</h2>
                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="{{ __('Tutup') }}"></button>
            </div>
            <div class="modal-body">{{ $slot }}</div>
            @isset($footer)
                <div class="modal-footer">{{ $footer }}</div>
            @endisset
        </div>
    </div>
</div>
