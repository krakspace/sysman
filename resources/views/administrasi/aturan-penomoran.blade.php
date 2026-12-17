@extends('layouts.app')

@section('title', __('Aturan Penomoran'))
@section('breadcrumbs')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        ['label' => 'Beranda', 'route' => 'dashboard'],
        ['label' => 'Administrasi'],
        ['label' => 'Aturan Penomoran'],
    ]])
@endsection

@section('content')
    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <section class="card h-100" aria-labelledby="number-format-heading">
                <header class="card-header">
                    <h2 class="card-title" id="number-format-heading">{{ __('Format nomor SOP') }}</h2>
                </header>
                <div class="card-body">
                    <div class="bg-primary-lt text-primary rounded p-3 mb-3">
                        <code class="text-reset text-break fw-semibold fs-3">KM_{KODE_UNIT}_{NOMOR_URUT}</code>
                    </div>
                    <p class="mb-2">{{ __('Contoh nomor dokumen') }} <code>KM_ICT_001</code></p>
                    <p class="text-secondary mb-2">{{ __('ICT adalah kode unit. Nomor urut dimulai dari 001 dan bertambah untuk setiap unit.') }}</p>
                    <p class="text-secondary mb-0">
                        {{ $usesSimsop ? __('Nomor SOP baru diberikan saat penetapan akhir.') : __('Nomor SOP baru diberikan saat pengajuan.') }}
                    </p>
                </div>
                <div class="card-footer">
                    <h3 class="h4 mb-1">{{ __('Nomor revisi') }}</h3>
                    <p class="text-secondary mb-0">{{ __('Nomor dokumen tetap sama saat direvisi. Nomor revisi naik dari 01 ke 02, dan seterusnya.') }}</p>
                </div>
            </section>
        </div>

        <div class="col-12 col-lg-7">
            <section class="card h-100" aria-labelledby="number-preview-heading">
                <header class="card-header">
                    <h2 class="card-title" id="number-preview-heading">{{ __('Pratinjau nomor') }}</h2>
                </header>
                <div class="card-body">
                    <form method="GET" action="{{ route('administrasi.aturan-penomoran') }}">
                        <label for="numbering-unit" class="form-label">{{ __('Unit kerja') }}</label>
                        <div class="d-flex flex-wrap gap-2">
                            <select name="unit" id="numbering-unit" class="form-select w-auto mw-100 flex-grow-1" required @disabled($units === [])>
                                <option value="">{{ __('Pilih unit') }}</option>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit['code'] }}" @selected($preview !== null && $preview['code'] === $unit['code'])>
                                        {{ $unit['code'] }}{{ $unit['name'] !== $unit['code'] ? ' · '.$unit['name'] : '' }}
                                    </option>
                                @endforeach
                            </select>
                            <x-button type="submit" variant="primary" :disabled="$units === []">{{ __('Tampilkan') }}</x-button>
                        </div>
                    </form>

                    @if ($preview !== null)
                        <dl class="d-flex flex-wrap gap-2 mt-3 mb-0">
                            <div class="flex-fill border rounded p-3">
                                <dt class="text-secondary fw-normal mb-1">{{ __('Nomor terakhir') }}</dt>
                                <dd class="mb-0 text-break">
                                    @if ($preview['last'] !== null)
                                        <code class="fs-3">{{ $preview['last'] }}</code>
                                    @else
                                        {{ __('Belum ada nomor') }}
                                    @endif
                                </dd>
                            </div>
                            <div class="flex-fill bg-primary-lt text-primary rounded p-3">
                                <dt class="text-reset fw-normal mb-1">{{ __('Perkiraan nomor berikutnya') }}</dt>
                                <dd class="mb-0 text-break fw-semibold">
                                    @if ($preview['next'] !== null)
                                        <code class="text-reset fs-3">{{ $preview['next'] }}</code>
                                    @else
                                        {{ __('Rentang nomor SOP sudah habis.') }}
                                    @endif
                                </dd>
                            </div>
                        </dl>
                        <p class="text-secondary small mb-0 mt-3">{{ __('Perkiraan dapat berubah saat SOP lain mendapat nomor.') }}</p>
                    @else
                        <p class="text-secondary mb-0 mt-3">{{ __('Pilih unit untuk melihat nomor terakhir dan perkiraan nomor berikutnya.') }}</p>
                    @endif
                </div>
            </section>
        </div>

        <div class="col-12">
            <section class="card" aria-labelledby="number-sequence-heading">
                <header class="card-header">
                    <h2 class="card-title" id="number-sequence-heading">{{ __('Urutan nomor per unit') }}</h2>
                </header>
                @if ($units !== [])
                    <div class="table-responsive" tabindex="0" role="region" aria-labelledby="number-sequence-heading">
                        <table class="table table-vcenter card-table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Unit kerja') }}</th>
                                    <th scope="col">{{ __('Kode unit') }}</th>
                                    <th scope="col">{{ __('Nomor terakhir') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($units as $unit)
                                    <tr @class(['table-active' => $preview !== null && $preview['code'] === $unit['code']])>
                                        <th scope="row" class="text-break">{{ $unit['name'] }}</th>
                                        <td><code>{{ $unit['code'] }}</code></td>
                                        <td>
                                            @if ($unit['last'] !== null)
                                                <code>{{ $unit['last'] }}</code>
                                            @else
                                                <span class="text-secondary">{{ __('Belum ada nomor') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="card-body text-secondary mb-0">{{ __('Belum ada unit kerja.') }}</p>
                @endif
            </section>
        </div>
    </div>
@endsection
