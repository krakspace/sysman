<section class="card" aria-labelledby="previewTitle">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="avatar avatar-sm bg-success-lt">
                <i data-icon="eye"></i>
            </span>
            <h2 id="previewTitle" class="card-title">{{ __('Pratinjau PDF') }}</h2>
        </div>
        <x-button
            id="expand"
            class="btn-sm d-inline-flex align-items-center gap-1"
            aria-label="{{ __('Buka pratinjau PDF') }}"
        >
            <i data-icon="expand"></i>
            <span>{{ __('Buka PDF') }}</span>
        </x-button>
    </div>

    <div class="card-body sop-tray">
        <div id="paper" class="sop-paper"></div>
    </div>

    <div class="card-footer d-flex align-items-center justify-content-between gap-2">
        <span class="small text-muted d-inline-flex align-items-center gap-2">
            <i data-icon="file"></i>
            <span>{{ __('Letter · Potret') }}</span>
        </span>
        <div class="d-inline-flex align-items-center gap-1">
            <x-button class="btn-sm px-2 py-1" data-page="-1" aria-label="{{ __('Halaman sebelumnya') }}">
                <i data-icon="left"></i>
            </x-button>
            <span class="sop-pagecount small fw-semibold text-muted"></span>
            <x-button class="btn-sm px-2 py-1" data-page="1" aria-label="{{ __('Halaman berikutnya') }}">
                <i data-icon="right"></i>
            </x-button>
        </div>
    </div>
</section>
