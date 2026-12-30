# Catatan Perubahan Kerja (Dev Log)

Dokumen ini mencatat seluruh perubahan yang dikerjakan pada branch `dev`, beserta alasan, mekanisme kerja, file yang diubah, dan cara verifikasinya.

---

## 28 Desember 2026

### 1. Sinkronisasi Branch `dev` (`git pull`) & Penyelesaian Konflik
- **Tujuan:** Menarik 4 commit terbaru dari `origin/dev` (`31a4842..47e457f`) tanpa menghilangkan perubahan lokal (unggah PDF tanpa input judul & ikon `Simpan ke akun`).
- **Mekanisme:**
  - Perubahan lokal disimpan sementara (`git stash`), lalu branch di-update dengan `git pull --ff-only`, kemudian stash diterapkan kembali (`git stash pop`).
  - Konflik pada `resources/views/pengelolaan/unggah-sop.blade.php` diselesaikan dengan tetap mempertahankan tombol **Pratinjau PDF** dan dropzone `app-file-dropzone` dari `origin/dev`, sambil tetap menghilangkan field `#sop-upload-title`.
- **File terkait:**
  - `resources/views/pengelolaan/unggah-sop.blade.php`
  - `app/Http/Controllers/Sop/SopUploadController.php`
  - `public/modul-sop-pdf/blade-sop.js`
  - `resources/views/partials/sop/assets.blade.php`
  - `tests/Feature/Sop/SopUploadTest.php`

---

### 2. Perluasan Log Aktivitas untuk Semua Pengguna (Unggah SOP, Master List, Alur SOP, Draf Akun)
- **Tujuan:** Mengubah cakupan **Aktivitas Admin** menjadi **Log Aktivitas** sehingga seluruh aktivitas penting dari semua user tercatat dalam satu riwayat audit.
- **Mekanisme:**
  - Kolom `admin_activities.target_id` diubah dari `uuid` menjadi `string(100)` lewat migrasi baru agar bisa menampung ID integer (Master List & SIMSOP) serta `draft_key` string (draf akun).
  - Menambahkan pemanggilan `AdminActivity::record(...)` untuk:
    - **Unggah SOP (`sop_upload`)**: `uploaded` (dalam `DB::transaction` bersama insert `sop_uploads`), `previewed`, dan `downloaded`.
    - **Master List (`master_list`)**: `created`, `updated`, `deleted` pada mode SIMSOP.
    - **Dokumen SOP (`sop`)**: `submitted`, `revision_started`, `resubmitted`, `review_edited`, `review_approved`, `approved`, `established`, `returned`, `approvers_changed`.
    - **Draf Akun (`draft`)**: `created` (hanya saat pertama kali disimpan ke akun, bukan setiap autosave) dan `deleted`.
  - Memperbarui nama tampilan sidebar/halaman menjadi **Log Aktivitas** (URL `/administrasi/aktivitas-admin` tetap), menambahkan filter jenis data baru, serta menambahkan format ukuran berkas (`Number::fileSize`) untuk `size_bytes`.
- **File terkait:**
  - `database/migrations/2026_12_28_025541_change_target_id_to_string_on_admin_activities_table.php`
  - `app/Services/AdminActivity.php`
  - `app/Http/Controllers/AdminActivityController.php`
  - `app/Http/Controllers/Sop/SopUploadController.php`
  - `app/Http/Controllers/Sop/SopMasterController.php`
  - `app/Http/Controllers/DraftBackup/DraftBackupController.php`
  - `app/Services/Sop/SimsopSubmission.php`
  - `app/Services/Sop/SimsopWorkflow.php`
  - `config/sidebar.php`
  - `resources/views/administrasi/aktivitas-admin.blade.php`
  - `tests/Feature/Sop/SopUploadTest.php`, `tests/Feature/Sop/SimsopSchemaTest.php`, `tests/Feature/SidebarTest.php`

---

### 3. Notifikasi Toast Revisi, Konsistensi Bahasa, & Redesign UI Notifikasi
- **Tujuan:**
  - Menampilkan notifikasi keberhasilan revisi sebagai toast di pojok kanan atas yang seragam dengan notifikasi SOP lain (tanpa garis progress dan tidak tiba-tiba hilang otomatis).
  - Melengkapi terjemahan bahasa Inggris yang masih terlewat.
  - Memperbarui tampilan dropdown **Notifikasi SOP** dan toast agar lebih modern di mode terang & gelap.
- **Mekanisme:**
  - Menambahkan atribut `data-sop-feedback-toast` pada pesan flash status di halaman review, pustaka, dan detail SOP; `sop-notifications.js` otomatis membacanya saat halaman dimuat maupun saat navigasi SPA (`app:page-changed`), menyembunyikan alert inline, dan menampilkannya ke wadah toast `popover="manual"` di pojok kanan atas.
  - Menghapus garis progress & timer auto-dismiss di `sop-notifications.js` agar seluruh toast konsisten (tetap tampil sampai ditutup tombol `×`).
  - Memperbarui desain dropdown notifikasi (header dengan ikon + counter unread, aksen garis kiri + titik biru untuk item belum dibaca, tombol aksi primary tinted & ghost, scrollbar tipis) dan desain kartu toast.
  - Menambahkan 30+ key terjemahan yang sebelumnya belum ada di `lang/en.json` serta membungkus label hardcoded di `timeline.blade.php` dengan `__()`.
- **File terkait:**
  - `resources/views/partials/sop-notifications.blade.php`
  - `resources/views/pengelolaan/review-db.blade.php`
  - `resources/views/pengelolaan/pustaka-db.blade.php`
  - `resources/views/pengelolaan/detail-db.blade.php`
  - `resources/views/partials/sop/review/timeline.blade.php`
  - `public/sop-notifications.js`
  - `public/modul-sop-pdf/blade-sop.js`
  - `public/app-shell.css`
  - `lang/en.json`

---

### 4. Integrasi Hybrid API Master-Data-v2 (REST V1)
- **Tujuan:** Menghubungkan `sysman` ke server Master-Data-v2 RSKM (`https://dev.rskm.id/master_v2/api/v1/master-data`) untuk menggantikan data organisasi statis dengan data aktual dari API.
- **Mekanisme:**
  - Menambahkan konfigurasi `services.master_data` di `config/services.php` dan template variabel `MASTER_DATA_*` di `.env.example`.
  - Membuat `MasterDataClient` untuk seluruh 17 endpoint REST V1 (`organizations`, `employees`, `positions`, `employee-positions`, `levels`, `companies`, `locations`, `descendants`, `holders`) dengan header `X-Client-Id` & `X-Client-Secret`, timeout, retry aman untuk `ConnectionException`/`5xx`/`429`, paginasi otomatis (`all()`), dan `null` untuk `404` pada `find()`.
  - Membuat `MasterDataCatalog` untuk menyinkronkan 118 organisasi aktif ke cache (`master_data.organizations.v1`, TTL 24 jam) dan menghapus ketergantungan pada `config/organizations.php` yang sebelumnya hardcoded (termasuk mengganti referensi `config('organizations')` di `master-list.blade.php` dan test agar membaca dari cache Master-Data-v2 via `SopQueries::organizationNames()`).
  - Membuat command Artisan `php artisan master-data:sync` (dan opsi `--check` untuk cek koneksi ke 7 resource).
- **File terkait:**
  - `config/services.php`, `.env.example`
  - `app/Services/MasterData/MasterDataClient.php`
  - `app/Services/MasterData/MasterDataCatalog.php`
  - `app/Console/Commands/SyncMasterData.php`
  - `app/Services/Sop/SopQueries.php`
  - `tests/Feature/MasterData/MasterDataClientTest.php`
- **Verifikasi:**
  - `php artisan master-data:sync --check` → 7 resource (`organizations` 118, `employees` 610, `positions` 359, `employee-positions` 652, `levels` 7, `companies` 0, `locations` 15) berstatus **OK**.
  - `php artisan master-data:sync` → 118 organisasi aktif tersimpan ke cache.
  - `php artisan test --compact tests/Feature/MasterData/MasterDataClientTest.php` → 4 tests passed.

---

### 5. Perbaikan UI Form Draf SOP & Kartu Dalam Pengajuan
- **Tujuan:**
  - Memperbaiki tombol **Visibilitas** (`Publik` / `Privat`) yang bertumpuk di pojok kanan akibat `float: left` bawaan `<legend>` Bootstrap 5.
  - Mengubah daftar **Undang unit untuk terlibat** & **Unit tambahan dengan akses privat** dari daftar checkbox panjang (118 unit) menjadi **Select2 multi-select dengan pencarian & tag** seperti **Unit terkait**.
  - Menghilangkan tombol **Detail SOP** pada kartu dokumen di halaman **Dalam Pengajuan**.
- **Mekanisme:**
  - Memindahkan `.sop-segmented` langsung di bawah `<legend>` dan menambahkan `clear: both; inline-size: 100%` di CSS.
  - Mengganti checkbox di `unit-selection.blade.php` dengan `<select multiple data-unit-select>` yang diinisialisasi Select2 di `unit-access.js` (otomatis menyembunyikan unit pemilik dan menyinkronkan event `change` ke draf & pratinjau).
  - Menghapus tombol **Detail SOP** di `review-db.blade.php` dan memperbarui assertion di `SimsopSchemaTest.php`.
- **File terkait:**
  - `resources/views/partials/sop/visibility.blade.php`
  - `resources/views/partials/sop/unit-selection.blade.php`
  - `public/modul-sop-pdf/unit-access.js`
  - `public/modul-sop-pdf/blade-sop.css`
  - `resources/views/pengelolaan/review-db.blade.php`
  - `tests/Feature/Sop/SimsopSchemaTest.php`
  - `lang/en.json`

---

### 6. Penambahan Tabel `establisher_settings`
- **Tujuan:** Menyediakan tabel pengaturan jabatan Establisher per organisasi (mengacu pada ID, kode, dan nama jabatan/organisasi dari Master-Data-v2) lengkap dengan audit kolom `created_by`, `updated_by`, `deleted_by`, timestamps, dan soft delete.
- **Mekanisme:**
  - Membuat migration `create_establisher_settings_table` dengan primary key `biginteger` auto-increment (`$table->id()`), kolom `position_id`, `position_code(50)`, `position_name(255)`, `organization_id`, `organization_code(50)`, `organization_name(255)`, kolom audit `created_by(100)`, `updated_by(100)` nullable, `deleted_by(100)` nullable, `timestamps()`, `softDeletes()`, serta index pada `organization_id` dan `position_id` untuk mempercepat pencarian.
- **File terkait:**
  - `database/migrations/2026_12_28_084733_create_establisher_settings_table.php`
- **Verifikasi:**
  - `php artisan migrate --no-interaction` berhasil membuat tabel `establisher_settings` di PostgreSQL lokal.

---

## 29 Desember 2026

### 7. Penyesuaian Alur Pengembalian Establisher ke Reviewer (Flowchart Terbaru `GitSop KM`)
- **Tujuan:** Menyelaraskan alur pengembalian (revisi) dari **Establisher** agar sesuai dengan flowchart terbaru `GitSop KM`: ketika Establisher memilih `Approve? = Tidak` dan memberikan catatan revisi, dokumen dikembalikan terlebih dahulu ke **Reviewer** (bukan langsung ke Drafter), sehingga Reviewer dapat membaca catatan Establisher lalu memilih **Ubah Sendiri (`Ya`)** atau mengembalikannya ke **Drafter (`Tidak`)**.
- **Mekanisme:**
  - Di `SimsopWorkflow::decide()`: saat `$stage === 'establisher'` dan `$decision === 'return'` (selama daftar Reviewer tersedia), status dikembalikan ke `IN_REVIEW`, paraf sebelumnya otomatis ter-reset (karena `returned` termasuk `APPROVAL_RESET_ACTIONS`), dan notifikasi `return_establishment` dikirim ke Reviewer pertama.
  - Di `SimsopWorkflow::workspace()` & `review-workspace.blade.php`: menampilkan banner **Catatan revisi dari Establisher** pada tab edit milik Reviewer saat `workflow_status === 'IN_REVIEW'` (dan otomatis hilang setelah Reviewer mengedit atau Drafter mengajukan ulang).
  - Di `return-form.blade.php` & `lang/en.json`: menyesuaikan teks & konfirmasi form pengembalian menjadi **Kembalikan ke Reviewer** khusus saat dibuka oleh Establisher, sementara Reviewer tetap **Kembalikan ke Drafter**.
- **File terkait:**
  - `app/Services/Sop/SimsopWorkflow.php`
  - `resources/views/pengelolaan/review-workspace.blade.php`
  - `resources/views/partials/sop/review/return-form.blade.php`
  - `lang/en.json`
  - `tests/Feature/Sop/SimsopSchemaTest.php`

---

## 30 Desember 2026

### 8. Auto-Fill Reviewer & Establisher dari Pohon Organisasi + Auto-Provision Akun & Override `establisher_settings`
- **Tujuan:** Memastikan kolom **Reviewer** dan **Establisher** pada dialog pengajuan SOP otomatis terisi langsung dari pohon struktur organisasi Master-Data-v2 meskipun pegawai tersebut belum memiliki akun lokal di tabel `users`, serta mendukung override Establisher dari tabel `establisher_settings`.
- **Mekanisme:**
  - Di `SopDefaultApprovalResolver`:
    - Menambahkan pengecekan tabel `establisher_settings` (berjalan dari unit terpilih naik ke induknya) sebelum fallback ke aturan standar pohon organisasi (`Direktur Rumah Sakit` untuk cabang RS atau `Direktur PT` untuk non-RS).
    - Menambahkan `option_value`, `option_label`, `auto_reviewers`, dan `auto_establishers` pada respons `/pengelolaan/draf-sop/rute-otomatis` menggunakan format `md:<employee_code>` bila pejabat dari Master-Data-v2 belum memiliki akun lokal (tetap menjaga `reviewer_ids` dan `establisher_ids` kompatibel dengan akun lokal yang sudah ada).
  - Di `MasterDataUserProvisioner`, `SubmitSopDocumentRequest`, dan `SimsopSubmission`:
    - Validasi menerima UUID akun lokal maupun token `md:<employee_code>` saat mode SIMSOP.
    - Saat SOP diajukan, `SimsopSubmission` menarik struktur organisasi Master-Data-v2 sekali di luar transaksi database (bila terdapat token `md:`), lalu `MasterDataUserProvisioner::resolveIds()` memvalidasi kelayakan jabatan pegawai (`Establisher` / `Reviewer` di atas Staff & SPV) sebelum mencari atau membuatkan akun lokal beserta role & izin yang sesuai.
  - Di `public/modul-sop-pdf/blade-sop.js`, `public/modul-sop-pdf/related-units.js`, `public/modul-sop-pdf/unit-access.js`, & `lang/en.json`:
    - Menambahkan opsi dinamis (`data-master-data-option="1"`) ke Select2 `#submission-reviewers` dan `#submission-establishers`, mereset pilihan lama saat konteks draf/unit berubah, mengunci tombol pengajuan selama pemuatan rute otomatis, serta menambahkan pengurutan A-Z, `allowClear`, dan penanganan validasi `required` pada Select2 unit terkait.
- **File terkait:**
  - `app/Services/MasterData/MasterDataUserProvisioner.php`
  - `app/Services/Sop/SopDefaultApprovalResolver.php`
  - `app/Http/Requests/SopSubmission/SubmitSopDocumentRequest.php`
  - `app/Services/Sop/SimsopSubmission.php`
  - `public/modul-sop-pdf/blade-sop.js`
  - `public/modul-sop-pdf/related-units.js`
  - `public/modul-sop-pdf/unit-access.js`
  - `lang/en.json`
  - `tests/Feature/Sop/SopAutoApprovalRouteTest.php`

### 9. Sinkronisasi Massal Pejabat Struktur Organisasi ke Tabel `users` (`master-data:sync --users`)
- **Tujuan:** Memasukkan seluruh pejabat aktif dari struktur organisasi Master-Data-v2 ke tabel `users` lokal agar langsung terdeteksi sebagai **Reviewer**, **Establisher**, atau **Drafter** baik saat auto-fill maupun pencarian manual di dialog pengajuan SOP dan halaman Pengguna.
- **Mekanisme:**
  - Menambahkan `MasterDataUserProvisioner::syncFromOrganizationStructure()` dan flag `--users` pada command `php artisan master-data:sync --users`.
  - Jabatan **Direktur Rumah Sakit**, **Direktur PT**, dan jabatan yang terdaftar di `establisher_settings` otomatis diberi role `Establisher` (`SOP_ESTABLISH`); hanya pejabat struktural **di atas Staff & Supervisor/SPV** (`level_sort` 1–4, mis. Manager/Chief, VP/VD, SEVP) yang diberi role `Reviewer` (`SOP_REVIEW`), sedangkan Staff & SPV disinkronkan dengan role `Drafter` tanpa role Reviewer/Establisher.
  - Otomatis mencabut role lama (`Reviewer` ↔ `Establisher`) bila terjadi mutasi jabatan, menggunakan `$reviewerRole->getKeyName()` (`uuid`) untuk pengecekan role, dan menampilkan **nama organisasi** (bukan kode angka) di dropdown [submission-dialog.blade.php](file:///c:/Maganghub/studikasus/sysman/resources/views/partials/sop/submission-dialog.blade.php).
  - Dioptimalkan (pre-hash password sekali, lookup username/email case-insensitive di memori, batch insert `model_has_roles`) sehingga sinkronisasi selesai dalam hitungan detik dan bersifat idempoten (aman dijalankan ulang tanpa duplikat).
- **File terkait:**
  - `app/Services/MasterData/MasterDataUserProvisioner.php`
  - `app/Console/Commands/SyncMasterData.php`
  - `app/Services/Sop/SopDefaultApprovalResolver.php`
  - `resources/views/partials/sop/submission-dialog.blade.php`
  - `tests/Feature/Sop/SopAutoApprovalRouteTest.php`
