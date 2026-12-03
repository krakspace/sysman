<form action="{{ $approvalEditor['save_url'] }}" method="post" class="border rounded p-3 mb-4"
    data-approval-editor aria-labelledby="approval-editor-heading">
    @csrf
    <input type="hidden" name="version_id" value="{{ $document->id }}">
    <input type="hidden" name="event_id" value="{{ $approvalEditor['event_id'] ?? $history->first()->id ?? 0 }}">
    <h3 id="approval-editor-heading">Ubah approver untuk pengajuan ulang</h3>
    @foreach (['reviewers' => ['Reviewer', 20], 'establishers' => ['Establisher', 2]] as $key => [$role, $limit])
        @php($group = $approvalEditor[$key] ?? [])
        <fieldset class="mb-3" data-approval-group data-approval-role="{{ $role }}"
            data-approval-limit="{{ $group['limit'] ?? $limit }}"
            data-approval-selected="{{ json_encode(array_values($group['selected'] ?? []), JSON_THROW_ON_ERROR) }}">
            <legend class="h4">{{ $role }}</legend>
            <div data-approval-rows></div>
            <x-button class="btn-sm" data-add-approval-row>Tambah {{ $role }}</x-button>
            <template data-approval-row-template>
                <div class="d-flex align-items-end flex-wrap gap-2 mb-2">
                    <label class="form-label flex-grow-1 mb-0">
                        <span data-approval-row-label></span>
                        <select class="form-select" name="{{ $key }}[]" required>
                            <option value="">Pilih {{ $role }}</option>
                            @foreach ($group['options'] ?? [] as $person)
                                <option value="{{ $person['id'] }}">{{ $person['name'] }}@if (filled($person['job_title'] ?? null)) &middot; {{ $person['job_title'] }}@endif</option>
                            @endforeach
                        </select>
                    </label>
                    <x-button variant="danger" class="btn-sm" data-remove-approval-row>Hapus</x-button>
                </div>
            </template>
        </fieldset>
    @endforeach
    <x-button variant="primary" type="submit">Simpan susunan approver</x-button>
</form>
