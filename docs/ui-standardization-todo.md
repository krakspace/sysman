# Daftar Tugas Standardisasi UI, i18n, Ikon, SweetAlert, & Tema

Dokumen ini merangkum rencana implementasi modular untuk standardisasi bahasa (i18n), ikon tombol Tabler.io, modal konfirmasi SweetAlert2, serta tombol Light/Dark mode pada aplikasi SIMSOP.

## 1. Internasionalisasi (i18n: Bahasa Indonesia Default & Inggris)

- [x] **Siapkan struktur bahasa Laravel (`lang/`):**
  - Buat file kamus `lang/id.json` (default) dan `lang/en.json` (serta file terjemahan terstruktur bila diperlukan untuk validasi/status).
  - Pastikan `config/app.php` memiliki `locale => 'id'` dan `fallback_locale => 'id'`.
- [x] **Middleware & rute pergantian bahasa:**
  - Buat middleware untuk membaca locale dari session (atau cookie) dengan default `id`, lalu memanggil `app()->setLocale(...)`.
  - Daftarkan rute `POST /locale` (atau endpoint yang aman dengan CSRF) untuk mengganti bahasa antara `id` dan `en`.
  - Perbarui `<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">` di `resources/views/layouts/app.blade.php` dan halaman tamu (`login.blade.php`).
- [x] **Tombol pengalih bahasa di header (`partials/header.blade.php`):**
  - Tambahkan tombol/dropdown modular dengan ikon **globe** (Tabler.io) dan label kode aktif (`ID` / `EN`).
  - Saat diklik, kirim pergantian locale dan muat ulang halaman secara mulus (serta sinkronkan dengan `app-navigation.js` bila perlu).
- [x] **Audit & standardisasi teks UI:**
  - Ganti teks UI yang masih hardcoded di `resources/views/**` (header, sidebar, breadcrumbs, tombol aksi, tabel, pesan konfirmasi, notifikasi) menggunakan helper `__()` secara bertahap.
  - Sediakan kamus pesan JS (misalnya via `window.__i18n` atau atribut `data-*` dari Blade) agar modal SweetAlert dan skrip frontend ikut mengikuti bahasa aktif.

## 2. Standardisasi Ikon Tombol Modular (SVG Tabler.io)

- [x] **Buat helper/komponen ikon terpusat:**
  - Perluas `resources/views/partials/icon.blade.php` atau buat komponen `<x-icon name="..." />` dengan pemetaan nama ikon standar ke path SVG **Tabler.io** (mendukung multi-`<path>` karena beberapa ikon Tabler memiliki lebih dari satu `<path>`):
    - `trash` (tombol Hapus)
    - `pencil` (tombol Edit)
    - `plus` (tombol Buat / Tambah)
    - `x` (tombol Close / Tutup)
    - `globe` (tombol Bahasa)
    - `sun` & `moon` (tombol Light / Dark mode)
- [x] **Integrasikan ke komponen tombol (`resources/views/components/button.blade.php`):**
  - Tambahkan prop opsional seperti `icon` (mis. `<x-button variant="danger" icon="trash">Hapus</x-button>`) agar semua tombol aksi konsisten tanpa menulis ulang markup SVG di tiap view.
- [x] **Terapkan di seluruh view terkait:**
  - Ganti ikon tombol **Hapus**, **Edit**, **Buat**, dan **Close** di halaman administrasi (`pengguna.blade.php`, `daftar-role.blade.php`, `izin-peran.blade.php`, dll.) dan halaman pengelolaan SOP (`draf-sop.blade.php`, `dalam-pengajuan.blade.php`, `master-list.blade.php`, `partials/sop/**`) agar memakai komponen ikon standar.

## 3. Modal SweetAlert2 Modular untuk Tombol Aksi

- [x] **Pasang SweetAlert2 secara lokal:**
  - Tambahkan dependensi `sweetalert2` via npm/Vite (atau aset lokal di `public/`) dan muat melalui layout utama `layouts/app.blade.php`.
- [x] **Buat fungsi modular JS untuk konfirmasi & aksi tombol:**
  - Buat modul terpusat (mis. di `public/app-confirm.js` atau modul Vite) yang menyediakan satu fungsi bersama (mis. `AppConfirm.bind()` / `confirmAction(...)`) berbasis delegasi event dan atribut `data-confirm*` (seperti `data-confirm-title`, `data-confirm-text`, `data-confirm-button`, `data-confirm-variant`, `data-confirm-icon`).
  - Pastikan fungsi yang sama dapat dipakai oleh `<form>` submit maupun `<button>` aksi (termasuk yang dimuat ulang via navigasi parsial `app-navigation.js`).
  - Dukung penyesuaian teks i18n (`ID`/`EN`) dan tampilan Dark Mode pada modal SweetAlert2.
- [x] **Terapkan pada tombol-tombol target:**
  - **Ajukan Draft:** konfirmasi sebelum pengajuan draft SOP.
  - **Setujui Draft:** konfirmasi sebelum persetujuan/penetapan draft SOP.
  - **Buat Akun:** konfirmasi sebelum menyimpan akun baru di form pengguna (`administrasi/form-pengguna.blade.php` / `pengguna.blade.php`).
  - **Hapus Akun:** konfirmasi destruktif (tombol merah / ikon warning) sebelum penghapusan akun di `administrasi/pengguna.blade.php`.
  - Ganti dialog konfirmasi bawaan browser (`confirm()`) atau modal konfirmasi manual yang duplikat agar memakai fungsi SweetAlert modular ini.

## 4. Tombol Light & Dark Mode

- [x] **Inisialisasi tema sebelum render (anti-flicker):**
  - Di `<head>` pada `layouts/app.blade.php` (dan `login.blade.php`), baca preferensi tema dari `localStorage` (default: `light` atau mengikuti `prefers-color-scheme`) dan pasang `data-bs-theme="light|dark"` pada `<html>` sebelum CSS dirender.
- [x] **Tombol toggle Light/Dark mode di header (`partials/header.blade.php`):**
  - Tambahkan tombol ikon modular (`sun` saat dark mode aktif, `moon` saat light mode aktif) dengan label aksesibilitas (`aria-label` & `title`) yang mengikuti i18n.
  - Simpan pilihan tema ke `localStorage` dan perbarui `data-bs-theme` secara instan tanpa reload.
- [x] **Penyesuaian gaya kustom (`theme.css` / `app-shell.css` / SweetAlert2):**
  - Pastikan warna komponen kustom (`sidebar`, `navbar`, card, tabel, dan popup SweetAlert2) tampil kontras dan rapi pada mode `dark` maupun `light`.

## 5. Verifikasi

- [ ] Uji pergantian bahasa `ID` ↔ `EN` dan pastikan preferensi bertahan antar-halaman.
- [ ] Uji seluruh tombol **Hapus**, **Edit**, **Buat**, dan **Close** menampilkan ikon SVG Tabler.io yang sesuai.
- [ ] Uji modal SweetAlert2 pada **Ajukan Draft**, **Setujui Draft**, **Buat Akun**, dan **Hapus Akun** (uji aksi "Batal" tidak mengirim request, dan aksi "Konfirmasi" menjalankan submit/request dengan benar).
- [ ] Uji toggle **Light/Dark mode** di halaman utama, tabel, form, dan saat modal SweetAlert terbuka.
- [ ] Jalankan `php artisan test` untuk memastikan tidak ada regresi pada fitur yang sudah ada.
