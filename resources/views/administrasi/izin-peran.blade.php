<section class="card permission-matrix__panel" aria-labelledby="permissions-heading" data-matrix-filter data-matrix-editor>
    <header class="card-header permission-matrix__editor-header d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <span class="permission-matrix__editor-icon">
                @include('partials.icon', ['path' => 'M12 22s7-3 7-9V5l-7-3-7 3v8c0 6 7 9 7 9M9 12l2 2 4-4'])
            </span>
            <div class="text-break">
                <p class="text-secondary small mb-1">{{ __('Izin Akses') }}</p>
                <h2 class="card-title" id="permissions-heading">{{ $role->name }}</h2>
            </div>
        </div>
        <p class="permission-matrix__summary mb-0"><strong data-matrix-total>{{ count($allowedPages) }}</strong> {{ __('dari :count izin aktif', ['count' => $pageCount]) }}</p>
    </header>

    <search class="permission-matrix__toolbar d-none" aria-label="{{ __('Pencarian izin') }}" data-matrix-search>
        <label class="visually-hidden" for="matrix-permission-search">{{ __('Cari halaman atau kelompok izin') }}</label>
        <div class="input-icon permission-matrix__permission-search">
            <span class="input-icon-addon">@include('partials.icon', ['path' => 'M21 21l-4.35-4.35M19 11a8 8 0 1 1-16 0a8 8 0 0 1 16 0'])</span>
            <input class="form-control" type="search" id="matrix-permission-search" placeholder="{{ __('Cari halaman atau kelompok izin') }}" aria-controls="matrix-permissions">
        </div>
        <p class="text-secondary small mb-0" role="status" data-matrix-results=":count izin ditemukan."></p>
    </search>

    @if ($errors->has('pages') || $errors->has('pages.*'))
        <p class="alert alert-danger mx-3 mt-3" role="alert" data-matrix-validation-error>{{ $errors->first('pages') ?: $errors->first('pages.*') }}</p>
    @endif

    <form method="post" action="{{ route('admin.users.permissions.update', $role) }}" aria-labelledby="permissions-heading" data-matrix-form data-protect-unsaved>
        @csrf
        @method('PUT')
        <div class="permission-matrix__table-wrap">
            <table class="table table-vcenter mb-0 permission-matrix__table" id="matrix-permissions">
                <caption class="visually-hidden">{{ __('Akses halaman untuk peran :role', ['role' => $role->name]) }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('Akses') }}</th>
                        <th scope="col">{{ __('Halaman') }}</th>
                    </tr>
                </thead>
                @foreach ($groups as $section => $items)
                    <tbody data-matrix-group>
                        <tr class="permission-matrix__group">
                            <th scope="rowgroup" colspan="2">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <span>{{ __($section) }}</span>
                                    <span class="permission-matrix__group-count text-nowrap"><span data-matrix-group-count>{{ count(array_intersect($items, $allowedPages)) }}/{{ count($items) }}</span> {{ __('aktif') }}</span>
                                </div>
                            </th>
                        </tr>
                        @foreach ($items as $label => $page)
                            @php($id = 'page-'.$loop->parent->index.'-'.$loop->index)
                            <tr data-matrix-item="{{ __($label) }} {{ __($section) }} {{ $label }} {{ $section }} {{ $page }}">
                                <td>
                                    <label class="permission-matrix__access">
                                        <input class="form-check-input" type="checkbox" name="pages[]" value="{{ $page }}" id="{{ $id }}"
                                            aria-labelledby="{{ $id }}-label" @checked(in_array($page, $allowedPages, true))>
                                        <span class="permission-matrix__access-on" aria-hidden="true">{{ __('Diizinkan') }}</span>
                                        <span class="permission-matrix__access-off" aria-hidden="true">{{ __('Tanpa akses') }}</span>
                                    </label>
                                </td>
                                <th scope="row"><label class="permission-matrix__page-label" for="{{ $id }}" id="{{ $id }}-label">{{ __($label) }}</label></th>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
                <tbody class="d-none" data-matrix-empty>
                    <tr><td colspan="2" class="text-center text-secondary py-4">{{ __('Izin tidak ditemukan.') }}</td></tr>
                </tbody>
            </table>
        </div>

        <footer class="card-footer permission-matrix__footer d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <p class="text-secondary small mb-0 d-none" role="status" data-matrix-changes>{{ __('Belum ada perubahan') }}</p>
                <p @class(['small mb-0', 'text-success' => session('status')]) role="status" data-matrix-save-feedback>{{ session('status') ? __(session('status')) : '' }}</p>
            </div>
            <div class="d-flex flex-wrap gap-2 ms-auto app-form-actions">
                <x-button class="d-none" data-matrix-reset disabled>{{ __('Kembalikan') }}</x-button>
                <x-button variant="primary" type="submit" class="px-3">
                    @include('partials.icon', ['path' => 'm5 12 4 4L19 6'])
                    {{ __('Simpan Izin') }}
                </x-button>
            </div>
        </footer>
    </form>
</section>
