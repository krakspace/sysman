<dialog id="submissionDialog" aria-labelledby="submissionTitle" class="sop-dialog border-0 rounded p-0">
    <form id="submissionForm" class="card" action="{{ route('sop.submissions.store') }}" method="post">
        @csrf
        <div class="card-header">
            <h2 id="submissionTitle" class="card-title">{{ __('Pilih Reviewer dan Establisher') }}</h2>
        </div>
        <div class="card-body">
            <div id="submissionError" class="alert alert-danger" role="alert" hidden></div>
            @include('partials.sop.visibility', ['visibility' => 'Public'])
            @include('partials.sop.unit-fields', ['unitAccess' => $unitAccess ?? [], 'prefix' => 'submission', 'visibility' => 'Public'])
            @foreach ([
                'reviewers' => ['Reviewer', $reviewers, 3, 'Urutan tag menentukan giliran pemeriksaan.'],
                'establishers' => ['Establisher', $establishers, 2, ''],
            ] as $field => [$role, $people, $limit, $help])
                <div class="position-relative mb-3">
                    <label class="form-label" for="submission-{{ $field }}">{{ $role }}</label>
                    <select class="form-select" id="submission-{{ $field }}" name="{{ $field }}" multiple required
                        data-submission-approver="{{ $role }}" data-limit="{{ $limit }}" data-placeholder="{{ __('Cari :role', ['role' => $role]) }}"
                        aria-describedby="submission-{{ $field }}-help">
                        @foreach ($people as $person)
                            <option value="{{ $person['id'] }}">{{ $person['name'] }}@if ($person['organization_id']) · {{ $person['organization_id'] }}@endif</option>
                        @endforeach
                    </select>
                    <p class="form-hint mb-0" id="submission-{{ $field }}-help">
                        @if ($people->isEmpty())
                            {{ __('Belum ada akun yang berwenang sebagai :role.', ['role' => $role]) }}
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
