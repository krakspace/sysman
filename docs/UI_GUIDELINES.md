# Pedoman UI Sysman

Sysman menggunakan Tabler v1.7.5 dengan Laravel Blade dan JavaScript. Aset Tabler dimuat dari `public/tabler/`. Tema aplikasi didefinisikan di `public/theme.css`, sedangkan layout utama tersedia di `resources/views/layouts/app.blade.php`.

## Design tokens

Gunakan variabel CSS `--tblr-*` sebagai dasar. Tabler menyediakan tipografi, skala spacing, radius, shadow, serta state interaksi. Seluruh override nilai tema diletakkan di `public/theme.css`.

### Warna

| Token | Light | Dark |
| --- | --- | --- |
| `--tblr-primary` | `#1D55A2` | `#8AB9F8` |
| `--tblr-success` | `#216A45` | `#78DBA2` |
| `--tblr-warning` | `#8A5500` | `#F5C66A` |
| `--tblr-danger` | `#B42318` | `#FF9B96` |
| `--tblr-info` | `#17618C` | `#8CCCF1` |
| `--tblr-body-bg` | `#F3F6FB` | `#151C27` |
| `--tblr-bg-surface` | `#FFFFFF` | `#202936` |
| `--tblr-bg-surface-secondary` | `#F3F6FB` | `#151C27` |
| `--tblr-bg-surface-tertiary` | `#F6F8FC` | `#263344` |
| `--tblr-body-color` | `#14233A` | `#E7EDF5` |
| `--tblr-secondary-color` | `#52627A` | `#ACBBCE` |
| `--tblr-border-color` | `#DCE4EE` | `#3A485B` |
| `--tblr-control-border-color` | `#7C8BA0` | `#71839B` |
| `--tblr-focus-ring-color` | `#4C88BC` | `#84B6FA` |
| `--tblr-primary-bg-subtle` | `#EEF5FC` | `#263952` |
| `--tblr-primary-text-emphasis` | `#133C78` | `#A9CBFA` |
| `--tblr-success-bg-subtle` | `#EDF7EF` | `#1D3C32` |
| `--tblr-success-text-emphasis` | `#175235` | `#97DFB3` |

Gunakan token `--tblr-*-fg` untuk teks dan ikon pada tombol atau latar warna solid. Pasangkan varian `--tblr-*-bg-subtle` dengan `--tblr-*-text-emphasis` untuk badge dan informasi berwarna lembut. Untuk CSS kustom yang memerlukan warna fokus atau border input global, alias `--blue-ring` dan `--control-line` mempertahankan nilai tema ketika komponen memiliki variabel lokal.

### Tipografi

Gunakan font system UI bawaan Tabler.

| Elemen | Ukuran | Weight | Class |
| --- | --- | --- | --- |
| Judul halaman | 20 px | 600 | `page-title` |
| Judul card | 16 px | 500 | `card-title` |
| Judul bagian formulir | 16 px | 600 | `h3` |
| Teks utama | 14 px | 400 | `text-body` |
| Label form | 14 px | 500 | `form-label` |
| Tombol | 14 px | 500 | `btn` |
| Teks pendukung | 12 px | 400 | `fs-5`, `text-body-secondary` |

Pilih tingkat heading berdasarkan struktur konten. Gunakan class ukuran untuk menyesuaikan tampilan heading. Gunakan label `.required` pada field dengan aturan required yang sudah berlaku.

### Spacing, radius, dan shadow

| Token | Nilai |
| --- | --- |
| `--tblr-spacer-0` | 0 px |
| `--tblr-spacer-1` | 4 px |
| `--tblr-spacer-2` | 8 px |
| `--tblr-spacer-3` | 16 px |
| `--tblr-spacer-4` | 24 px |
| `--tblr-spacer-5` | 32 px |
| `--tblr-spacer-6` | 40 px |
| `--tblr-border-radius-sm` | 4 px |
| `--tblr-border-radius-md` | 6 px |
| `--tblr-border-radius-lg` | 8 px |
| `--tblr-border-radius-xl` | 16 px |
| `--tblr-border-radius-pill` | 100 rem |

Gunakan utility seperti `p-3`, `gap-2`, `mb-3`, `row g-3`, dan `row-cards` sesuai kebutuhan. Card menggunakan padding standar Tabler 20 px. Modal menggunakan padding 24 px. Gunakan `--tblr-shadow-card`, `--tblr-shadow-input`, `--tblr-shadow-dropdown`, atau `--tblr-shadow-lg` sesuai jenis komponen.

## Komponen reusable

| Komponen | Penggunaan |
| --- | --- |
| PageHeader | `@extends('layouts.app')`, `@section('title')`, `@section('description')`, `@section('breadcrumbs')`, dan `@section('page-actions')` |
| Button | `<x-button>` dengan variant `default`, `primary`, `danger`, `warning`, `outline-danger`, atau `link` |
| ActionButton | `<x-action-button>` untuk aksi tabel. Tambahkan label spesifik ketika diperlukan. |
| FormField | `<x-form-field>` dengan `field-id`, `label`, `required`, `error`, dan `hint` |
| Card | `<x-card>` dengan `title`, `heading-id`, serta slot `actions` jika diperlukan |
| DataTable | `<x-data-table>` dengan `label` atau `labelledby`. Gunakan `:hover="false"` untuk tabel baca-saja dan `:card="false"` untuk tabel di dalam card-body. |
| Modal | `<x-modal>` untuk modal Tabler. Gunakan slot `footer` untuk aksi. Dialog native SOP memakai `sop-dialog` dan bagian `modal-header`, `modal-body`, `sop-dialog-actions`. |
| Badge | `<x-status-badge>` dengan tone `neutral`, `info`, `success`, `warning`, atau `danger` |
| EmptyState | `<x-empty-state>` dengan pesan singkat yang sesuai konteks |
| Alert | `alert alert-success`, `alert alert-info`, `alert alert-warning`, atau `alert alert-danger` |
| Pagination | `{{ $items->links() }}` di `card-footer`. Template Bootstrap 5 dikonfigurasi terpusat di `AppServiceProvider`. |

### Contoh yang dianjurkan

```blade
@extends('layouts.app')

@section('title', __('Daftar SOP'))
@section('page-actions')
    <x-button variant="primary" icon="plus" :href="route('pengelolaan.draf-sop')">
        {{ __('Buat draf SOP') }}
    </x-button>
@endsection

@section('content')
    <x-card :title="__('Daftar SOP')" heading-id="documents-heading">
        <x-data-table labelledby="documents-heading">
            <thead><tr><th scope="col">{{ __('Judul') }}</th></tr></thead>
            <tbody>
                @forelse ($documents as $document)
                    <tr><th scope="row">{{ $document->title }}</th></tr>
                @empty
                    <tr><td colspan="1" class="p-0"><x-empty-state>{{ __('Dokumen tidak ditemukan.') }}</x-empty-state></td></tr>
                @endforelse
            </tbody>
        </x-data-table>
        @if ($documents->hasPages())
            <div class="card-footer">{{ $documents->links() }}</div>
        @endif
    </x-card>
@endsection
```

```blade
<x-form-field field-id="title" :label="__('Judul SOP')" required :error="$errors->first('title')">
    <input id="title" name="title" required
        class="form-control @error('title') is-invalid @enderror"
        value="{{ old('title') }}"
        @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
</x-form-field>
```

Gunakan `role="status"` untuk feedback keberhasilan dan proses loading, serta `role="alert"` untuk pesan kesalahan. Selama request berjalan, pertahankan state `disabled` yang sesuai dan gunakan `btn-loading` pada tombol yang sedang memproses. Lepas state loading saat request selesai.

### Contoh yang perlu dihindari

```html
<div style="background: #fff; color: #000; padding: 17px; border-radius: 13px;">
    <button style="background: #1d55a2; color: white;">Simpan</button>
</div>
```

Pola yang mengikuti tema dan utility Tabler:

```html
<div class="card card-body">
    <button type="button" class="btn btn-primary">Simpan</button>
</div>
```

### Ikon

Gunakan ikon outline Tabler berukuran konsisten melalui `partials.icon` dan `<x-action-icon>`. UI SOP yang dirender JavaScript menggunakan `public/modul-sop-pdf/icons.js`. Ikon dekoratif diberi `aria-hidden="true"` dan tombol khusus ikon memiliki nama aksesibel.

## Light mode, dark mode, dan CSS modul

Pemilihan tema menggunakan `data-bs-theme` pada elemen `html` melalui `public/app-theme.js`. Gunakan `bg-surface`, `bg-surface-secondary`, `text-body`, dan `text-body-secondary` untuk elemen umum. Gunakan warna status Tabler sesuai maknanya.

`public/app-shell.css` menangani geometri navbar, sidebar, tab halaman, dan layout khusus. `public/modul-sop-pdf/blade-sop.css` menangani workspace SOP, preview, dan Quill. `dialogs.css` menyesuaikan dialog native. `style.css` pada halaman standalone mengatur tinggi area pratinjau responsif. Aset standalone memuat Tabler, tema, ikon, dan gaya SOP yang sama.

Area pratinjau mengikuti tema aktif. Lembar PDF menggunakan kertas putih untuk mempertahankan hasil dokumen.

## Checklist halaman baru

- [ ] Menggunakan layout utama, judul, dan breadcrumb yang sesuai.
- [ ] Warna, radius, spacing, tipografi, dan shadow memakai token atau utility Tabler.
- [ ] Button, form field, card, table, modal, badge, dan empty state memakai pola reusable.
- [ ] Field memiliki label yang terhubung, indikator required, pesan validasi, dan hint bila diperlukan.
- [ ] Aksi ikon mempunyai nama aksesibel. Focus indicator terlihat saat navigasi keyboard.
- [ ] State hover, disabled, loading, empty, success, dan error tampil konsisten.
- [ ] Tabel memakai header kolom dan wrapper responsif yang dapat difokuskan.
- [ ] Tampilan diperiksa pada lebar 375, 768, dan 1440 px dalam kedua tema.
- [ ] Locale Indonesia dan Inggris serta alur navigasi parsial diperiksa.
- [ ] Route, name input, data attribute, dan mekanisme bisnis yang sudah ada dipertahankan saat refactor UI.
- [ ] Jalankan pengujian fitur terkait dan periksa kembali diff.
