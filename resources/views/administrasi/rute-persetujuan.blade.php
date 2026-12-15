@extends('layouts.app')

@section('title', __('Rute Persetujuan'))

@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Rute Persetujuan'],
    ]])
@endsection

@section('content')
    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="card" aria-labelledby="approvalSettingsTitle">
        <div class="card-header flex-wrap gap-3 justify-content-between">
            <h2 id="approvalSettingsTitle" class="card-title">{{ __('Pengaturan Persetujuan') }}</h2>
            <form method="GET" action="{{ route('administrasi.rute-persetujuan') }}" class="d-flex flex-column flex-sm-row gap-2 align-items-sm-center mw-100">
                <label for="approvalOrganization" class="form-label mb-0">{{ __('Organisasi') }}</label>
                <div class="d-flex gap-2">
                    <select name="organization" id="approvalOrganization" class="form-select">
                        <option value="">{{ __('Tanpa kode organisasi') }}</option>
                        @foreach ($organizations as $code)
                            <option value="{{ $code }}" @selected($code === $organization)>{{ $code }}</option>
                        @endforeach
                    </select>
                    <x-button type="submit" class="flex-shrink-0">Tampilkan</x-button>
                </div>
            </form>
        </div>

        @if ($drafters->isEmpty())
            <div class="card-body text-secondary">{{ __('Belum ada akun aktif yang bisa dipilih sebagai Drafter untuk organisasi ini.') }}</div>
        @else
            <form method="POST" action="{{ route('administrasi.rute-persetujuan.update') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="organization_code" value="{{ $organization }}">

                @php
                    $reviewerIds = old('reviewer_ids', $settings['reviewer_ids'] ?? []);
                    $establisherIds = old('establisher_ids', $settings['establisher_ids'] ?? []);
                    $establisherCount = (int) old('establisher_count', isset($settings['establisher_ids']) ? count($settings['establisher_ids']) : 1);
                @endphp

                <div class="card-body">
                    <div class="mb-3 row align-items-center">
                        <label for="approvalDrafter" class="col-sm-4 col-lg-3 col-form-label required">Drafter</label>
                        <div class="col-sm-8 col-lg-9">
                            <select name="drafter_id" id="approvalDrafter" class="form-select" required>
                                <option value="">{{ __('Pilih Drafter') }}</option>
                                @foreach ($drafters as $drafter)
                                    <option value="{{ $drafter->id }}" @selected(old('drafter_id', $settings['drafter_id'] ?? '') === $drafter->id)>{{ $drafter->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @foreach (range(1, 3) as $position)
                        <div class="mb-3 row align-items-center">
                            <label for="approvalReviewer{{ $position }}" @class(['col-sm-4 col-lg-3 col-form-label', 'required' => $position === 1])>Reviewer {{ $position }}</label>
                            <div class="col-sm-8 col-lg-9">
                                <select name="reviewer_ids[]" id="approvalReviewer{{ $position }}" class="form-select" @required($position === 1)>
                                    <option value="">{{ $position === 1 ? 'Pilih Reviewer' : 'Opsional' }}</option>
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}" @selected(($reviewerIds[$position - 1] ?? '') === $user->id)>{{ $user->name }}{{ $user->organization_code ? ' · '.$user->organization_code : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endforeach

                    <div class="mb-3 row align-items-center">
                        <label for="approvalEstablisherCount" class="col-sm-4 col-lg-3 col-form-label required">{{ __('Jumlah Establisher') }}</label>
                        <div class="col-sm-8 col-lg-9">
                            <select name="establisher_count" id="approvalEstablisherCount" class="form-select" required>
                                <option value="1" @selected($establisherCount === 1)>1</option>
                                <option value="2" @selected($establisherCount === 2)>2</option>
                            </select>
                        </div>
                    </div>

                    @foreach (range(1, 2) as $position)
                        <div class="mb-3 row align-items-center" @if ($position === 2) id="approvalSecondEstablisher" @endif>
                            <label for="approvalEstablisher{{ $position }}" class="col-sm-4 col-lg-3 col-form-label required">Establisher {{ $position }}</label>
                            <div class="col-sm-8 col-lg-9">
                                <select name="establisher_ids[]" id="approvalEstablisher{{ $position }}" class="form-select" @required($position === 1 || $establisherCount === 2)>
                                    <option value="">{{ __('Pilih Establisher') }}</option>
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}" @selected(($establisherIds[$position - 1] ?? '') === $user->id)>{{ $user->name }}{{ $user->organization_code ? ' · '.$user->organization_code : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="card-footer text-end">
                    <x-button variant="primary" type="submit">{{ __('Simpan pengaturan') }}</x-button>
                </div>
            </form>
        @endif
    </section>
@endsection

@if ($drafters->isNotEmpty())
    @push('scripts')
        <script>
            (() => {
                const count = document.getElementById('approvalEstablisherCount');
                const secondRow = document.getElementById('approvalSecondEstablisher');
                const second = document.getElementById('approvalEstablisher2');
                const updateSecondEstablisher = () => {
                    const enabled = count.value === '2';
                    secondRow.hidden = !enabled;
                    second.disabled = !enabled;
                    second.required = enabled;
                };
                count.addEventListener('change', updateSecondEstablisher);
                updateSecondEstablisher();
            })();
        </script>
    @endpush
@endif
