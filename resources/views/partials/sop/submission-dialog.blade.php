@php($optionalAssignments = $usesSimsop ?? false)
<dialog id="submissionDialog" aria-labelledby="submissionTitle" class="sop-dialog border-0 rounded p-0">
    <form id="submissionForm" class="card" action="{{ route('sop.submissions.store') }}" method="post">
        @csrf
        <div class="card-header">
            <h2 id="submissionTitle" class="card-title">Pilih Reviewer dan Establisher</h2>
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
                    <select class="form-select" id="submission-{{ $field }}" name="{{ $field }}" multiple @required(! $optionalAssignments)
                        data-submission-approver="{{ $role }}" data-limit="{{ $limit }}" data-placeholder="Cari {{ $role }}"
                        aria-describedby="submission-{{ $field }}-help">
                        @foreach ($people as $person)
                            <option value="{{ $person['id'] }}">{{ $person['name'] }}@if ($person['organization_id']) · {{ $person['organization_id'] }}@endif</option>
                        @endforeach
                    </select>
                    <p class="form-hint mb-0" id="submission-{{ $field }}-help">
                        @if ($optionalAssignments && $people->isEmpty())
                            Belum ada akun yang berwenang sebagai {{ $role }}. Kolom ini boleh dikosongkan.
                        @elseif ($optionalAssignments)
                            Opsional, maksimal {{ $limit }} akun. {{ $help }}
                        @elseif ($people->isEmpty())
                            Belum ada akun yang berwenang sebagai {{ $role }}.
                        @else
                            Pilih 1–{{ $limit }} akun. {{ $help }}
                        @endif
                    </p>
                </div>
            @endforeach
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <x-button id="cancelSubmission">Batal</x-button>
            <x-button variant="primary" type="submit" aria-haspopup="dialog"
                data-confirm-title="Yakin ingin mengajukan SOP ini?"
                data-confirm-detail="{{ $optionalAssignments ? 'SOP akan masuk ke Dalam Pengajuan. Jika belum ada Reviewer yang dipilih, SOP menunggu penugasan.' : 'SOP akan diteruskan ke Reviewer sesuai urutan yang dipilih.' }}"
                data-confirm-label="Ya, ajukan SOP">Ajukan SOP</x-button>
        </div>
    </form>
</dialog>
