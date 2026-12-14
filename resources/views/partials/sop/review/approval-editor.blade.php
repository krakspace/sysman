<h3>Approver untuk revisi {{ $document->revision }}</h3>
@foreach (['reviewers' => ['reviewer', 'Reviewer', 20], 'establishers' => ['establisher', 'Establisher', 2]] as $key => [$stage, $label, $limit])
    @php
        $field = $stage.'_ids';
        $selected = old($field.'_present') ? old($field, []) : array_column($detail[$key], 'user_id');
        $selected = array_values(array_filter((array) $selected, 'is_string'));
        $candidates = collect($detail['candidates'][$stage])->keyBy('id');
        foreach ($detail[$key] as $savedApprover) {
            if (! $candidates->has($savedApprover['user_id'])) {
                $candidates->put($savedApprover['user_id'], ['id' => $savedApprover['user_id'], 'name' => $savedApprover['name'], 'organization_id' => $savedApprover['organization_id']]);
            }
        }
    @endphp
    <fieldset class="mb-3" data-approval-group data-approval-label="{{ $label }}" data-approval-limit="{{ $limit }}">
        <legend class="h4 float-none">{{ $label }}</legend>
        <input type="hidden" name="{{ $field }}_present" value="1">
        <div data-approval-rows>
            @foreach ($selected as $id)
                <div class="d-flex align-items-end gap-2 mb-2" data-approval-row>
                    <label class="form-label flex-grow-1 w-0 mb-0">
                        <span data-approval-row-label>{{ $label }} {{ $loop->iteration }}</span>
                        <select class="form-select" name="{{ $field }}[]">
                            <option value="">Pilih {{ $label }}</option>
                            @foreach ($candidates as $candidate)
                                <option value="{{ $candidate['id'] }}" @selected($candidate['id'] === $id)>{{ $candidate['name'] }}{{ filled($candidate['organization_id']) ? ' · '.$candidate['organization_id'] : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-action-button icon="trash" label="Hapus" :aria-label="__('Hapus').' '.$label" data-remove-approval-row />
                </div>
            @endforeach
        </div>
        <template data-approval-row-template>
            <div class="d-flex align-items-end gap-2 mb-2" data-approval-row>
                <label class="form-label flex-grow-1 w-0 mb-0">
                    <span data-approval-row-label>{{ $label }}</span>
                    <select class="form-select" name="{{ $field }}[]">
                        <option value="">Pilih {{ $label }}</option>
                        @foreach ($candidates as $candidate)
                            <option value="{{ $candidate['id'] }}">{{ $candidate['name'] }}{{ filled($candidate['organization_id']) ? ' · '.$candidate['organization_id'] : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <x-action-button icon="trash" label="Hapus" :aria-label="__('Hapus').' '.$label" data-remove-approval-row />
            </div>
        </template>
        <x-action-button class="btn-sm" icon="plus" :label="__('Tambah').' '.$label" :icon-only="false" data-add-approval-row />
    </fieldset>
@endforeach
