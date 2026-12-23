# To-Do Revisi Hasil Simulasi 3 Sub-Agent (SIMSOP)

Daftar perbaikan berdasarkan temuan simulasi end-to-end **Drafter**, **Reviewer**, **Establisher**, **Other Establisher**, dan **Viewer**.

## 1. Prioritas Tinggi

- [x] **Form revisi Establisher di halaman Detail SOP (`/pustaka/detail/{id}`):**
  - Tambahkan `<textarea name="note" required>`, `require_note=1`, dan konfirmasi SweetAlert2 pada form revisi Establisher di `resources/views/pengelolaan/detail-db.blade.php`.
  - Pastikan form revisi tetap sederhana untuk Drafter/Super Admin agar alur lama tidak terganggu.
- [x] **Redirect pasca-buat revisi untuk Establisher (hindari halaman kosong & auto-fetch `404`):**
  - Pada `SopSubmissionController::startSimsopRevision()`, jika pembuat revisi tidak memiliki akses ke workspace draf (`simsopPending`), redirect ke Daftar SOP dengan notifikasi sukses.
  - Tampilkan banner `session('status')` pada `resources/views/pengelolaan/pustaka-db.blade.php`.
- [x] **Sembunyikan tombol/form revisi di Detail SOP saat revisi sudah berjalan:**
  - Cek apakah sudah ada revisi in-progress untuk nomor SOP yang sama di `SopCatalogController::showSimsop()`.

## 2. Prioritas Sedang

- [x] **Grafik alur pembaca umum (`Viewer`) & pencatatan aktivitas `archived`:**
  - Pada `SimsopWorkflow::decide()`, catat baris aktivitas `'archived'` pada versi lama saat otomatis diarsipkan oleh versi baru.
  - Pada `SopCatalogController::buildSimsopBranchGraph()`, sertakan `'establishment_approved'` dalam filter aktivitas pembaca umum agar tonggak penetapan tetap tampil di grafik.
- [x] **Terjemahan pesan validasi Laravel (`lang/id/validation.php` & `lang/en/validation.php`):**
  - Hapus pesan error mentah seperti `validation.required`, `validation.required_if`, dan `validation.in`.
- [x] **Izinkan `action: "establish"` secara eksplisit di `decideSimsop()`:**
  - Terima `establish` dalam validasi `action` agar API konsisten dengan `SimsopWorkflow::decide()`.
- [x] **Pertahankan panel workspace saat `Simpan perubahan` (`action: "edit"`):**
  - Redirect kembali ke `/pengelolaan/dalam-pengajuan?workspace={id}` agar Drafter/Reviewer tidak perlu membuka ulang kartu SOP.

## 3. Perbaikan UX & Konsistensi

- [x] Izinkan Establisher mengakses `/pustaka/seluruh-sop-terbit` (`EnsurePageAccess::equivalentPages()`).
- [x] Hapus titik pemisah yatim (`· Revisi 1`) saat nomor SOP belum terbit di `resources/views/pengelolaan/draf-sop.blade.php`.
- [x] Tampilkan nama peminta revisi pada kotak kuning `Catatan revisi` di `resources/views/pengelolaan/review-workspace.blade.php`.
- [x] Tambahkan peringatan reset persetujuan saat Reviewer mengedit SOP di `resources/views/partials/sop/review/edit-form.blade.php`.
  - *Temuan tambahan Round 2:* Banner sempat berada di dalam cabang `@else` dari `@if ($partinjau ?? false)` sehingga tidak tampil pada mode Partinjau. Sudah dipindahkan keluar cabang dan diverifikasi ulang live (PASS).
- [x] Rapikan label konfirmasi tombol `Ajukan revisi` (`Ajukan Revisi`, bukan `Ajukan Draft`).
- [x] Ubah label `Paraf` menjadi `Penetapan` untuk Establisher dan tampilkan status `Dikembalikan untuk revisi` pada mode `$progressOnly` di `resources/views/partials/sop/review/approval-steps.blade.php`.
- [x] Terjemahkan badge status `REJECTED` menjadi `Ditolak` di `resources/views/pengelolaan/review-db.blade.php`.
- [x] Tandai notifikasi aktor untuk SOP tersebut sebagai sudah dibaca otomatis setelah menyelesaikan aksi keputusan.
- [x] Sertakan `actor_name` pada payload notifikasi (`SopNotificationController` & `public/sop-notifications.js`).
- [x] Perbaiki typo nama organisasi `ICT`: `Information & Comunication Technologies` → `Information & Communication Technologies`.

## 4. Verifikasi Otomatis & Simulasi Ulang Menyeluruh (All Edge Cases)

- [x] Perbarui & jalankan feature test (`SimsopProcessDetailAndRevisionTest` & seluruh test suite `php artisan test --compact`: **122/122 test lulus**, 2098 assertion).
- [x] Jalankan `php -l`, `node --check`, dan `vendor/bin/pint --test --dirty` (**passed**).
- [x] Reset database simulasi terisolasi dan jalankan ulang simulasi 3 sub-agent (`drafter-qa`, `reviewer-qa`, `establisher-qa` + `other-establisher` & `demo-viewer`) mencakup seluruh skenario dan edge case tanpa ada yang tertinggal (**0 FAIL, 0 REGRESSION**).
