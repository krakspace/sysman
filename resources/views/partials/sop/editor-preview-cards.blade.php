<div class="row row-cards align-items-start">
    <div class="col-12 col-xl-6">
        <section id="editorCard" class="card" aria-labelledby="editorTitle">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="avatar avatar-sm bg-primary-lt">
                        <i data-icon="edit"></i>
                    </span>
                    <h2 id="editorTitle" class="card-title">{{ __($editorTitle ?? 'Editor Formulir SOP') }}</h2>
                    <x-status-badge id="activeDocBadge" tone="info">
                        {{ __('Sedang Diedit') }}
                    </x-status-badge>
                </div>
                <span id="save" class="sop-save-status" role="status"></span>
            </div>

            <div class="card-body p-3 p-md-4">
                <nav id="steps" class="nav nav-pills nav-fill gap-2 mb-4" aria-label="{{ __('Bagian formulir') }}">
                    <button class="nav-link d-flex align-items-center justify-content-center gap-2" type="button" data-step="0">
                        <i data-icon="id"></i>
                        <span>{{ __('Identitas') }}</span>
                    </button>
                    <button class="nav-link d-flex align-items-center justify-content-center gap-2" type="button" data-step="1">
                        <i data-icon="list"></i>
                        <span>{{ __('Isi SOP') }}</span>
                    </button>
                </nav>

                <form id="fields" novalidate></form>
            </div>

            <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span id="stepLabel" class="small text-muted fw-medium"></span>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    @if ($saveRevision ?? false)
                        <x-button id="saveRevisionBtn" class="btn-sm">{{ __('Simpan revisi') }}</x-button>
                    @endif
                    <x-button id="prevStep" class="btn-sm px-3" hidden>
                        {{ __('Kembali') }}
                    </x-button>
                    <x-button id="next" variant="primary" class="btn-sm px-3" />
                    @isset($submitLabel)
                        <x-button id="submitSopBtn" variant="primary" class="btn-sm px-3" hidden>{{ __($submitLabel) }}</x-button>
                    @endisset
                </div>
            </div>
        </section>
    </div>

    <div class="col-12 col-xl-6">
        @include('partials.sop.preview-card')
    </div>
</div>
