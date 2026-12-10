# Daftar Tugas Hasil Review Laravel Boost

Review ini berfokus pada rute SOP, alur persetujuan, kueri database, notifikasi, dan pengelolaan pengguna. Laravel Boost MCP 2.10.4 digunakan pada proyek Laravel 13.

## P1 · Perbaiki masalah fungsional

- [x] **Sesuaikan rute lama dengan skema SIMSOP saat ini.** Antarmuka SIMSOP memakai ID numerik untuk detail, keputusan, dan revisi. Tautan browser lama untuk daftar draf, arsip, dan review kini mengarah ke Draf SOP, Pustaka dengan filter Tidak Berlaku, dan Dalam Pengajuan. Permintaan JSON ke daftar lama serta akses ke endpoint versi lama yang tidak punya padanan langsung mendapat HTTP 410. Rute verifikasi paraf tetap menerima token UUID. Pengalihan dan respons 410 dicakup oleh tes skema baru. [Rute](../routes/web.php#L109) · [Penanganan rute lama](../app/Http/Middleware/RetireLegacySopRoute.php#L11) · [Tes skema](../tests/Feature/Sop/SimsopSchemaTest.php#L39)
- [ ] **Tangani penghapusan akun yang memiliki riwayat audit SOP.** Pengelolaan pengguna mencoba menghapus akun secara permanen, sementara foreign key pada tabel audit mencegah penghapusan akun yang tercatat sebagai pelaku aktivitas. Tampilkan pesan yang jelas kepada admin, sediakan opsi penonaktifan, dan uji bahwa riwayat audit tetap tersimpan. [Penghapusan akun](../app/Http/Controllers/User/UserController.php#L80) · [Migrasi tabel audit](../database/migrations/2026_12_07_072129_create_simsop_support_tables.php#L31)
- [ ] **Tentukan dukungan email revisi di SIMSOP.** Alur SIMSOP langsung membuat notifikasi dalam aplikasi. Pengaturan email revisi hanya digunakan oleh alur lama. Jika email masih diperlukan, antrekan pengiriman setelah transaksi berhasil di-commit dan cegah pengiriman ganda saat percobaan ulang. Jika tidak diperlukan, pensiunkan pengaturannya. [Notifikasi SIMSOP](../app/Services/Sop/SimsopWorkflow.php#L410) · [Pengiriman email revisi](../app/Services/Sop/SopNotifications.php#L48)

## P2 · Ukur dan kurangi beban database

- [ ] **Ukur kueri dasbor, katalog, dan daftar pengajuan di PostgreSQL.** Catat jumlah kueri, waktu eksekusi, dan rencana eksekusi dengan data yang representatif. Mulai dari pemeriksaan skema berulang, pencarian revisi penerus lewat `sops.reference_id`, dan pencarian `%kata%` di beberapa kolom. Gunakan hasil pengukuran untuk memilih perubahan kueri dan indeks. [Pemeriksaan skema](../app/Services/Sop/SopQueries.php#L23) · [Kueri pengajuan dan pencarian](../app/Services/Sop/SopQueries.php#L160) · [Kueri dasbor](../app/Services/Sop/SopQueries.php#L258)
- [ ] **Batasi riwayat yang dibaca saat menampilkan daftar pengajuan.** Kode sudah mengambil riwayat secara sekaligus untuk satu halaman, tetapi masih memuat seluruh aktivitas setiap SOP untuk menentukan giliran. Ambil hanya aktivitas penugasan, persetujuan, dan pengaturan ulang persetujuan yang diperlukan. Pertahankan pemeriksaan terhadap aksi dari halaman yang sudah kedaluwarsa dan simpan riwayat audit lengkap. [Perhitungan giliran](../app/Services/Sop/SimsopWorkflow.php#L30) · [Kueri aktivitas](../app/Services/Sop/SimsopWorkflow.php#L244)
- [ ] **Kurangi pemindaian data saat membuat nomor SOP.** Alokasi saat ini memindai kode yang cocok di PHP sambil menahan kunci transaksi PostgreSQL. Evaluasi penghitung per awalan yang diinisialisasi dari kode yang sudah ada. Uji penetapan serentak untuk memastikan nomor tetap unik dan formatnya tetap sesuai. [Alokasi nomor SOP](../app/Services/Sop/SimsopWorkflow.php#L225)

## Hasil verifikasi

- Seluruh 13 tes skema SIMSOP lulus pada SQLite in-memory.
- Pemeriksaan skema melalui Boost mendeteksi PostgreSQL dan tidak menemukan tabel SOP yang cocok pada koneksi yang dikonfigurasi. Usulan optimasi berasal dari pembacaan kode dan masih perlu diukur di PostgreSQL.
- Endpoint pencarian dokumentasi Boost tidak dapat diakses saat review. Acuan yang digunakan adalah kode dependensi terpasang dan panduan proyek.
