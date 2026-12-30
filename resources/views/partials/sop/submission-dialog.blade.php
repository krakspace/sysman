<dialog id="submissionDialog" aria-labelledby="submissionTitle" class="sop-dialog border-0 rounded p-0">
    <form id="submissionForm" class="card" action="{{ route('sop.submissions.store') }}" method="post">
        @csrf
        <div class="card-header d-flex align-items-center justify-content-between gap-2">
            <h2 id="submissionTitle" class="card-title mb-0">{{ __('Pilih Reviewer dan Establisher') }}</h2>
            <button class="btn-close" type="button" data-submission-close aria-label="{{ __('Tutup') }}"></button>
        </div>
        <div class="card-body">
            <div id="submissionError" class="alert alert-danger" role="alert" hidden></div>

            @include('partials.sop.visibility', ['visibility' => 'Public'])
            @include('partials.sop.unit-fields', ['unitAccess' => $unitAccess ?? [], 'prefix' => 'submission', 'visibility' => 'Public'])
            @foreach ([
                'reviewers' => ['Reviewer', $reviewers, 10, 'Terisi otomatis dari atasan berjenjang (jabatan vacant dilewati). Anda dapat menambah, menghapus, atau mengubah urutan Reviewer secara manual.'],
                'establishers' => ['Establisher', $establishers, ($usesSimsop ?? true) ? 1 : 2, ($usesSimsop ?? true) ? 'Otomatis Direktur RS (turunan Direktur RS) atau Direktur PT.' : ''],
            ] as $field => [$role, $people, $limit, $help])
                <div @class(['position-relative', 'mb-3' => ! $loop->last])>
                    <label class="form-label required" for="submission-{{ $field }}">{{ $role }}</label>
                    <select class="form-select" id="submission-{{ $field }}" name="{{ $field }}" multiple required
                        data-submission-approver="{{ $role }}" data-limit="{{ $limit }}" data-placeholder="{{ __('Cari :role', ['role' => $role]) }}"
                        aria-describedby="submission-{{ $field }}-help">
                        @php
                            $orgLookup = $relatedUnitOptions ?? $organizations ?? [];
                        @endphp
                        @foreach ($people as $person)
                            @php
                                $orgCode = ($person['organization_code'] ?? null) ?: ($person['organization_id'] ?? null);
                                $orgLabel = $orgCode ? ($orgLookup[$orgCode] ?? $orgCode) : null;
                            @endphp
                            <option value="{{ $person['id'] }}">{{ $person['name'] }}@if ($orgLabel) · {{ $orgLabel }}@endif</option>
                        @endforeach
                    </select>
                    <p class="form-hint mb-0" id="submission-{{ $field }}-help">
                        @if ($people->isEmpty())
                            {{ __('Belum ada akun yang berwenang sebagai :role.', ['role' => $role]) }}
                        @elseif ($limit === 1)
                            {{ __('Pilih 1 akun.') }} {{ $help ? __($help) : '' }}
                        @else
                            {{ __('Pilih 1–:limit akun.', ['limit' => $limit]) }} {{ $help ? __($help) : '' }}
                        @endif
                    </p>
                </div>
            @endforeach
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <x-button id="cancelSubmission">{{ __('Batal') }}</x-button>
            <x-button variant="primary" type="submit" aria-haspopup="dialog"
                data-confirm-title="{{ __('Yakin ingin mengajukan SOP ini?') }}"
                data-confirm-detail="{{ __('SOP akan diteruskan ke Reviewer sesuai urutan yang dipilih.') }}"
                data-confirm-label="{{ __('Ajukan Draft') }}">{{ __('Ajukan SOP') }}</x-button>
        </div>
    </form>
</dialog>
