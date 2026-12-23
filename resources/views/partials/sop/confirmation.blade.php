@pushOnce('styles')
    <link rel="stylesheet" href="{{ asset('modul-sop-pdf/dialogs.css') }}?v={{ filemtime(public_path('modul-sop-pdf/dialogs.css')) }}">
@endPushOnce

@pushOnce('scripts')
    <dialog id="sopActionConfirmation" class="modal-content sop-dialog" data-confirmation-dialog aria-labelledby="sopActionQuestion" aria-describedby="sopActionDetail">
        <div class="modal-header">
            <h2 id="sopActionQuestion" class="modal-title"></h2>
        </div>
        <div class="modal-body">
            <p id="sopActionDetail" class="mb-0"></p>
        </div>
        <form class="sop-dialog-actions" method="dialog">
            <x-button type="submit" value="cancel" autofocus>{{ __('Batal') }}</x-button>
            <x-button id="sopConfirmAction" type="submit" value="confirm" variant="primary">{{ __('Ya, lanjutkan') }}</x-button>
        </form>
    </dialog>
    <script defer src="{{ asset('modul-sop-pdf/confirm-action.js') }}?v={{ filemtime(public_path('modul-sop-pdf/confirm-action.js')) }}"></script>
@endPushOnce
