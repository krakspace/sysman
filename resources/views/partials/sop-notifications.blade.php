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
    <div class="dropdown-menu dropdown-menu-end dropdown-menu-card sop-notification-menu p-0" id="sop-notification-menu" aria-labelledby="sop-notification-heading">
        <section class="card sop-notification-card border-0 mb-0">
            <header class="card-header sop-notification-header d-flex align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="sop-notification-header-icon" aria-hidden="true">
                        @include('partials.icon', ['path' => 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0'])
                    </span>
                    <h2 class="card-title mb-0 text-truncate" id="sop-notification-heading">{{ __('Notifikasi SOP') }}</h2>
                </div>
                <span class="sop-notification-header-count d-none" data-notification-header-count aria-hidden="true"></span>
            </header>
            <p class="card-body sop-notification-empty py-4 mb-0 text-secondary text-center small" role="status" data-notification-status>{{ __('Memuat notifikasi…') }}</p>
            <ul class="list-group list-group-flush sop-notification-list mb-0" data-notification-list></ul>
            <footer class="card-footer sop-notification-footer d-none justify-content-between align-items-center gap-2" data-notification-pages>
                <x-button class="btn-sm sop-notif-page-btn" data-notification-prev>{{ __('Sebelumnya') }}</x-button>
                <x-button class="btn-sm sop-notif-page-btn" data-notification-next>{{ __('Berikutnya') }}</x-button>
            </footer>
        </section>
    </div>

    <div class="sop-notification-toasts" role="region" aria-label="{{ __('Pemberitahuan baru SOP') }}" popover="manual" data-notification-toasts hidden></div>
    <div class="visually-hidden" role="status" aria-atomic="true" data-notification-announcement></div>

    <template data-notification-item>
        <li class="list-group-item sop-notification-item" data-unread="false">
            <div class="sop-notification-item-top">
                <div class="sop-notification-item-heading">
                    <span class="sop-notification-dot" aria-hidden="true"></span>
                    <div class="sop-notification-item-title text-break" data-notification-title></div>
                    <span class="sop-notification-unread-pill" data-notification-unread>{{ __('Belum dibaca') }}</span>
                </div>
                <button class="btn btn-ghost-secondary btn-icon btn-sm sop-notification-close flex-shrink-0" type="button" data-notification-close
                    aria-label="{{ __('Tutup notifikasi') }}" title="{{ __('Tutup notifikasi') }}">
                    @include('partials.icon', ['name' => 'x'])
                </button>
            </div>
            <p class="sop-notification-item-desc text-break" data-notification-description></p>
            <div class="sop-notification-item-meta">
                <time class="sop-notification-item-date" data-notification-date></time>
                <div class="sop-notification-item-actions">
                    <a class="btn btn-sm sop-notif-btn-primary" data-notification-document>{{ __('Buka SOP') }}</a>
                    <x-button class="btn-sm sop-notif-btn-ghost" data-notification-read>{{ __('Tandai sudah dibaca') }}</x-button>
                </div>
            </div>
        </li>
    </template>
    <template data-notification-toast>
        <div class="toast show sop-notification-toast">
            <div class="toast-body sop-notification-toast-body">
                <span class="sop-toast-icon sop-toast-icon--info" data-toast-icon="info" aria-hidden="true">
                    @include('partials.icon', ['path' => 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0'])
                </span>
                <span class="sop-toast-icon sop-toast-icon--success" data-toast-icon="success" aria-hidden="true" hidden>
                    @include('partials.icon', ['path' => 'M5 12l5 5l10 -10'])
                </span>
                <div class="sop-notification-toast-copy">
                    <div class="sop-notification-toast-title text-break" data-notification-title></div>
                    <p class="sop-notification-toast-desc mb-0 text-break" data-notification-description></p>
                </div>
                <button type="button" class="btn btn-ghost-secondary btn-icon btn-sm sop-notification-close flex-shrink-0" data-notification-dismiss aria-label="{{ __('Tutup pemberitahuan') }}">
                    @include('partials.icon', ['name' => 'x'])
                </button>
            </div>
            <div class="sop-toast-progress" aria-hidden="true" data-notification-progress hidden></div>
        </div>
    </template>
</div>

@pushOnce('shell-scripts')
    <script defer src="{{ asset('sop-notifications.js') }}?v={{ filemtime(public_path('sop-notifications.js')) }}"></script>
@endPushOnce
