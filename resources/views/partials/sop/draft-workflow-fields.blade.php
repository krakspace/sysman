<template id="draftWorkflowFields">
    <fieldset class="mt-4 pt-3 border-top">
        <legend class="h6 mb-3">{{ __('Pengaturan SOP') }}</legend>
        <div class="row g-3">
            <div class="col-sm-6">
                <label for="sopTemplate" class="form-label">Template</label>
                <select id="sopTemplate" class="form-select" data-sop-setting="template">
                    <option value="standard">{{ __('SOP Standar') }}</option>
                </select>
            </div>
            <div class="col-sm-6">
                <label for="sopVisibility" class="form-label">Visibilitas</label>
                <select id="sopVisibility" class="form-select" data-sop-setting="visibility">
                    <option value="private">Internal</option>
                    <option value="public">{{ __('Publik') }}</option>
                </select>
            </div>
            @foreach (['effective_date' => 'Tanggal berlaku', 'review_date' => 'Tanggal tinjau', 'expiry_date' => 'Tanggal berakhir'] as $key => $label)
                <div class="col-sm-4">
                    <label for="{{ $key }}" class="form-label">{{ $label }}</label>
                    <input id="{{ $key }}" type="date" class="form-control" data-sop-setting="{{ $key }}">
                </div>
            @endforeach
        </div>
    </fieldset>

    @if ($approvalSettings !== null)
        <fieldset class="mt-4 pt-3 border-top">
            <legend class="h6 mb-3">{{ __('Pengaturan Persetujuan') }}</legend>
            <div class="row g-3">
                @unless ($approvalSettings['can_submit'])
                    <p class="text-secondary mb-0">{{ __('Pengajuan dilakukan oleh Drafter yang ditetapkan untuk organisasi ini.') }}</p>
                @endunless
                <div class="col-12">
                    <label for="sopDrafter" class="form-label">Drafter</label>
                    <input id="sopDrafter" class="form-control" value="{{ $approvalSettings['drafter'] }}" readonly>
                </div>
                @foreach (range(1, 3) as $position)
                    <div class="col-12">
                        <label for="sopReviewer{{ $position }}" class="form-label">Reviewer {{ $position }}</label>
                        <select id="sopReviewer{{ $position }}" class="form-select" data-reviewer @disabled($position > count($approvalSettings['reviewers']))>
                            <option value="">{{ __('Pilih Reviewer') }}</option>
                            @foreach ($approvalSettings['reviewers'] as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="col-12">
                    <label for="sopEstablisherCount" class="form-label">{{ __('Jumlah Establisher') }}</label>
                    <select id="sopEstablisherCount" class="form-select">
                        <option value="1">1</option>
                        <option value="2">2</option>
                    </select>
                </div>
                @foreach (range(1, 2) as $position)
                    <div class="col-12">
                        <label for="sopEstablisher{{ $position }}" class="form-label">Establisher {{ $position }}</label>
                        <select id="sopEstablisher{{ $position }}" class="form-select" data-establisher>
                            <option value="">{{ __('Pilih Establisher') }}</option>
                            @foreach ($approvalSettings['establishers'] as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
        </fieldset>
    @endif
</template>
