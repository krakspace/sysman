<div class="nav-item dropdown me-md-2" data-sop-notifications
    data-inbox-url="{{ route('sop.notifications.index') }}"
    data-toasts-url="{{ route('sop.notifications.toasts') }}"
    data-recipient-id="{{ Auth::guard('web')->id() }}"
    data-csrf-token="{{ csrf_token() }}">
    <button class="nav-link position-relative p-2" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside"
        aria-expanded="false" aria-controls="sop-notification-menu" aria-label="{{ __('Notifikasi SOP') }}" data-notification-toggle>
        @include('partials.icon', ['path' => 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0'])
        <span class="sop-notification-badge badge bg-red text-white d-none" data-notification-badge aria-hidden="true"></span>
    </button>
    <div class="dropdown-menu dropdown-menu-end dropdown-menu-card sop-notification-menu" id="sop-notification-menu" aria-labelledby="sop-notification-heading">
        <section class="card">
            <header class="card-header py-2">
                <h2 class="card-title" id="sop-notification-heading">{{ __('Notifikasi SOP') }}</h2>
            </header>
            <p class="card-body py-2 mb-0 text-secondary" role="status" data-notification-status>{{ __('Memuat notifikasi…') }}</p>
            <ul class="list-group list-group-flush sop-notification-list mb-0" data-notification-list></ul>
            <footer class="card-footer d-none justify-content-between gap-2" data-notification-pages>
                <x-button class="btn-sm" data-notification-prev>{{ __('Sebelumnya') }}</x-button>
                <x-button class="btn-sm" data-notification-next>{{ __('Berikutnya') }}</x-button>
            </footer>
        </section>
    </div>

    <div class="sop-notification-toasts" role="region" aria-label="{{ __('Pemberitahuan baru SOP') }}" popover="manual" data-notification-toasts hidden></div>
    <div class="visually-hidden" role="status" aria-atomic="true" data-notification-announcement></div>

    <template data-notification-item>
        <li class="list-group-item">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="fw-semibold text-break" data-notification-title></div>
                    <x-status-badge tone="info" data-notification-unread>{{ __('Belum dibaca') }}</x-status-badge>
                </div>
                <button class="btn btn-ghost-secondary btn-icon btn-sm flex-shrink-0" type="button" data-notification-close
                    aria-label="{{ __('Tutup notifikasi') }}" title="{{ __('Tutup notifikasi') }}">
                    @include('partials.icon', ['name' => 'x'])
                </button>
            </div>
            <p class="small mb-1 text-break" data-notification-description></p>
            <p class="small text-secondary mb-2" data-notification-date></p>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-sm" data-notification-document>{{ __('Buka SOP') }}</a>
                <x-button class="btn-sm" data-notification-read>{{ __('Tandai sudah dibaca') }}</x-button>
            </div>
        </li>
    </template>
    <template data-notification-toast>
        <div class="toast show">
            <div class="toast-body d-flex gap-2 align-items-start justify-content-between">
                <div>
                    <div class="fw-semibold text-break" data-notification-title></div>
                    <p class="mb-0 text-break" data-notification-description></p>
                </div>
                <button type="button" class="btn btn-ghost-secondary btn-icon btn-sm flex-shrink-0" data-notification-dismiss aria-label="{{ __('Tutup pemberitahuan') }}">
                    @include('partials.icon', ['name' => 'x'])
                </button>
            </div>
            <div class="sop-toast-progress" aria-hidden="true" data-notification-progress></div>
        </div>
    </template>
</div>

@pushOnce('shell-scripts')
    <script defer src="{{ asset('sop-notifications.js') }}?v={{ filemtime(public_path('sop-notifications.js')) }}"></script>
@endPushOnce
