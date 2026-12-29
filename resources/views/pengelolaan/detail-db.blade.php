@extends('layouts.app')
@section('title', $document->title)
@section('content')
    @include('partials.sop.assets')
    @include('partials.sop.errors')
    @if (session('review_status'))
        <div class="alert alert-success" data-sop-feedback-toast role="status">{{ __(session('review_status')) }}</div>
    @endif
    <div id="sop-module-root" class="card sop-module mb-3" data-page-mode="published-pdf"
        data-pdf-lib-url="{{ asset('modul-sop-pdf/assets/pdf-lib.min.js') }}"><div class="card-body">
        <div class="d-flex flex-wrap gap-2 justify-content-end mb-3">
            <x-button aria-haspopup="dialog" :data-published-preview="route('pustaka.detail', $document->id)">{{ __('Pratinjau PDF') }}</x-button>
            @foreach (['verifikasi.cek-status-sop' => 'Cek Status SOP', 'verifikasi.periksa-pdf' => 'Periksa PDF'] as $verificationRoute => $label)
                @if (\App\Http\Middleware\EnsurePageAccess::allows(request(), $verificationRoute))
                    <x-button :href="route($verificationRoute, ['version' => $document->id])">{{ __($label) }}</x-button>
                @endif
            @endforeach
        </div>
        <dl>
            <dt>{{ __('ID SOP') }}</dt><dd>{{ $document->sop_id }}</dd>
            <dt>{{ __('Nomor SOP') }}</dt><dd>{{ $document->number }}</dd>
            <dt>{{ __('Revisi') }}</dt><dd>{{ $document->revision }}</dd>
            <dt>{{ __('Organisasi') }}</dt><dd>{{ ($document->organization_name ?? null) ?: ($organizationNames[$document->organization_code ?? $document->organization_id] ?? $document->organization_code ?? $document->organization_id) }}</dd>
            <dt>{{ __('Status') }}</dt><dd><x-status-badge :status="$document->document_status" /></dd>
            <dt>{{ __('Tanggal efektif') }}</dt><dd>{{ $document->effective_date }}</dd>
            @if (filled($document->review_date ?? null))
                <dt>{{ __('Tanggal peninjauan') }}</dt><dd>{{ $document->review_date }}</dd>
            @endif
        </dl>
        <h2>{{ __('Isi SOP') }}</h2>
        @forelse ($sections as $heading => $text)
            <section class="mb-3">
                <h3 class="mb-1">{{ __($heading) }}</h3>
                <p class="sop-section-text mb-0">{{ $text }}</p>
            </section>
        @empty
            <p class="text-secondary mb-0">{{ __('Isi SOP belum tersedia.') }}</p>
        @endforelse
    </div></div>
    @if ($comparison ?? null)
        <x-card class="mb-3" :title="__('Perbandingan dengan revisi :revision', ['revision' => $comparison['revision']])" heading-id="revision-comparison">
            <div class="card-body">
                @forelse ($comparison['changes'] as $label => $change)
                    <section class="mb-3 border-bottom pb-3">
                        <h3>{{ __($label) }}</h3>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <h4 class="text-secondary">{{ __('Sebelumnya') }}</h4>
                                <p class="sop-section-text border rounded p-2 mb-0">{{ $change['before'] ?: '—' }}</p>
                            </div>
                            <div class="col-md-6">
                                <h4>{{ __('Sekarang') }}</h4>
                                <p class="sop-section-text border rounded p-2 mb-0">{{ $change['after'] ?: '—' }}</p>
                            </div>
                        </div>
                    </section>
                @empty
                    @unless ($comparison['procedureFormattingChanged'])
                        <p class="text-secondary mb-0">{{ __('Tidak ada perubahan isi SOP.') }}</p>
                    @endunless
                @endforelse
                @if ($comparison['procedureFormattingChanged'])
                    <p class="mb-0">{{ __('Format prosedur berubah.') }}</p>
                @endif
            </div>
        </x-card>
    @endif
    <section class="card mb-3" aria-labelledby="sop-approval-records">
        <div class="card-body">
            <h2 id="sop-approval-records">{{ __('Paraf dan penetapan') }}</h2>
            @if ($approvals->isNotEmpty())
                <ul class="list-group list-group-flush">
                    @foreach ($approvals as $approval)
                        <li class="list-group-item px-0">
                            <x-status-badge tone="success">{{ __($approval['action']) }}</x-status-badge>
                            <strong>{{ $approval['name'] }}</strong>
                            @if (filled($approval['job_title']))
                                &middot; {{ $approval['job_title'] }}
                            @endif
                            <div class="small text-secondary">{{ $approval['role'] }} &middot; {{ $approval['date'] }}</div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-secondary mb-0">{{ __('Belum ada catatan paraf atau penetapan untuk versi ini.') }}</p>
            @endif
        </div>
    </section>
    @if ($canManage || $canRevise || $actions->isNotEmpty())
        <section id="tindak-lanjut" class="card mb-3">
            <div class="card-body">
                <h2>{{ __('Tindak lanjut SOP') }}</h2>
                @foreach ($actions as $action)
                    <p><strong>{{ $action->action === 'request_revision' ? 'Revisi diminta' : 'Dinonaktifkan' }}</strong> {{ $action->note }}</p>
                @endforeach
                @if ($canRevise)
                    @if ($requiresRevisionNote ?? false)
                        <form method="post" action="{{ route('simsop.revisions.start', $document->id) }}" class="mb-3">
                            @csrf
                            <input type="hidden" name="require_note" value="1">
                            <label class="form-label required" for="detailRevisionNote">{{ __('Catatan revisi (wajib)') }}</label>
                            <textarea class="form-control mb-3" id="detailRevisionNote" name="note" rows="4" maxlength="4000" required>{{ old('note') }}</textarea>
                            <x-button variant="danger" type="submit" aria-haspopup="dialog"
                                data-confirm-title="{{ __('Buat Revisi SOP (Versi :next)?', ['next' => ((int) $document->revision) + 1]) }}"
                                data-confirm-detail="{{ __('SOP ini akan dibuatkan cabang revisi Versi :next yang terhubung ke Versi :current dan dikirim ke Drafter beserta catatan revisi.', ['next' => ((int) $document->revision) + 1, 'current' => $document->revision]) }}"
                                data-confirm-label="{{ __('Ya, buat revisi') }}"
                                data-confirm-variant="danger"
                                data-confirm-icon="warning">{{ __('Buat revisi versi berikutnya') }}</x-button>
                        </form>
                    @else
                        <form method="post" action="{{ route(($usesSimsop ?? false) ? 'simsop.revisions.start' : 'sop.versions.revise', $document->id) }}" class="mb-3">
                            @csrf
                            <x-button variant="primary" type="submit">{{ __('Buka draf revisi') }}</x-button>
                        </form>
                    @endif
                @endif
                @if ($canManage)
                    @include('partials.sop.confirmation')
                    <form method="post" action="{{ route('pustaka.lifecycle', $document->id) }}">
                        @csrf
                        <label class="form-label" for="lifecycleNote">Alasan</label>
                        <textarea class="form-control mb-3" name="note" id="lifecycleNote" required maxlength="4000" rows="3">{{ old('note') }}</textarea>
                        @unless ($actions->contains('action', 'request_revision'))
                            <x-button type="submit" name="action" value="request_revision" aria-haspopup="dialog"
                                data-confirm-title="{{ __('Yakin ingin meminta revisi SOP ini?') }}"
                                data-confirm-detail="Permintaan dan catatan revisi akan dicatat untuk Drafter."
                                data-confirm-label="Ya, minta revisi">{{ __('Minta revisi') }}</x-button>
                        @endunless
                        <x-button variant="danger" type="submit" name="action" value="deactivate" aria-haspopup="dialog"
                            data-confirm-title="{{ __('Yakin ingin menonaktifkan SOP ini?') }}"
                            data-confirm-detail="SOP akan dipindahkan ke daftar SOP tidak berlaku."
                            data-confirm-label="Ya, nonaktifkan" data-confirm-variant="danger">{{ __('Nonaktifkan') }}</x-button>
                    </form>
                @endif
            </div>
        </section>
    @endif
    <div class="card"><div class="card-body">
        <h2>{{ __('Riwayat versi') }}</h2>
        <ul>
            @foreach ($history as $version)
                <li><a href="{{ route('pustaka.detail', $version->id) }}">{{ __('Revisi :revision', ['revision' => $version->revision]) }} · {{ $version->title }}</a> <x-status-badge :status="$version->document_status" /></li>
            @endforeach
        </ul>
    </div></div>
    @include('partials.sop.dialogs')
@endsection
