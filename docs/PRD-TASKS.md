# Checklist implementasi SOP RSKM

Gunakan PRD ringkas revisi sebagai acuan untuk penomoran otomatis dan dukungan satu atau dua Establisher. Kerjakan satu tugas per tahap dan tandai setelah pemeriksaan lulus.

## MVP

- [x] **01. Fondasi data SOP.** Pisahkan identitas SOP dan versi di database. Simpan kepemilikan organisasi, visibilitas, tanggal, dan dua jenis status. Database menolak nomor SOP duplikat, nomor revisi duplikat pada SOP yang sama, dan dua versi aktif sekaligus.
- [ ] **02. Identitas dan otorisasi.** Petakan identitas, organisasi, serta jabatan dari SSO RSKM. Tambahkan role Viewer, Drafter, Reviewer, Establisher, dan Admin dengan dukungan multi-role. Uji izin server per daftar, dokumen, tahap, dan berkas. SOP Public hanya untuk pegawai internal yang berizin, Private untuk organisasi pemilik, dan draf untuk pihak berwenang termasuk Reviewer atau Establisher yang ditugaskan.
- [x] **03. Pengelolaan template.** Admin mengelola versi template resmi, kop, layout, field, dan slot paraf serta tanda tangan. Draf menyimpan referensi ke versi template yang dipilih.
- [ ] **04. Editor dan My Draft.** Hubungkan Quill, validasi server, pratinjau, autosave dan pembukaan ulang draf ke PostgreSQL. Dukung visibilitas, tanggal efektif otomatis saat penetapan akhir, tanggal tinjau opsional, dan kolom tanggal berakhir opsional. Cegah penimpaan pada pengeditan bersamaan.
- [ ] **05. Approval Settings.** Admin mengatur pihak berwenang dan workflow default organisasi. Drafter memilih Reviewer berurutan dan satu atau dua Establisher. Tampilkan slot kedua hanya jika dua dipilih. Simpan konfigurasi pengajuan agar perubahan default berikutnya tidak mengubah proses yang sedang berjalan.
- [ ] **06. Pengajuan dan nomor SOP.** Admin mengonfigurasi format. Saat pengajuan pertama, server menetapkan nomor unik secara atomik dan tahan percobaan ulang. Nomor terkunci, tidak digunakan ulang, dan diwarisi revisi. Uji pengajuan bersamaan dan duplikasi. Format resmi dan penanganan duplikasi lama masih TBC.
- [x] **07. Review berjenjang.** Server memastikan hanya Reviewer yang sedang mendapat giliran dapat memberi paraf. Reviewer berwenang dapat mengedit isi dan visibilitas atau mengembalikan dengan catatan kepada Drafter atau Reviewer sebelumnya. Simpan riwayat dan uji pengajuan ulang.
- [ ] **08. Penetapan.** Setelah seluruh Reviewer memberi paraf, Establisher dapat memeriksa, mengedit, mengembalikan, atau menyetujui. Jika ada dua Establisher, keduanya harus menyetujui. Simpan tanggal otomatis saat persetujuan terakhir. Urutan, tujuan pengembalian, dan metode tanda tangan menunggu keputusan bisnis.
- [ ] **09. Publikasi, revisi, dan arsip.** Kunci versi yang ditetapkan. Buat revisi baru dari versi sebelumnya dan jalankan approval lagi. Aktifkan dan terbitkan versi baru saat persetujuan Establisher terakhir, lalu arsipkan versi lama secara atomik. Tanggal tinjau tidak mengakhiri SOP. Terapkan kedaluwarsa atau pencabutan sesuai keputusan yang disepakati.
- [x] **10. Pustaka dan pencarian.** Cari SOP berdasarkan judul, nomor, organisasi, dan status sesuai izin. Tampilkan detail dan riwayat versi untuk pengguna berwenang.
- [x] **11. Master List.** Kelola daftar acuan per organisasi. Hitung status tersedia jika ada versi aktif, dalam proses jika ada versi yang sedang diproses tanpa versi aktif, dan belum tersedia jika keduanya tidak ada.
- [x] **12. Dashboard.** Hitung total, aktif, dalam proses, perlu ditinjau, dan kelengkapan per organisasi dari database dan Master List sesuai izin.
- [ ] **13. Riwayat aktivitas dan notifikasi.** Simpan tindakan, pelaku, waktu, tahapan, dan catatan revisi bersama perubahan status. Tampilkan riwayat di detail SOP. Kirim notifikasi dalam aplikasi untuk review, revisi, dan penetapan dengan tautan ke detail.
- [ ] **14. RustFS.** Simpan berkas pendukung dan historis di bucket existing dengan prefix privat. Periksa izin setiap akses dan uji kegagalan penyimpanan.
- [ ] **15. Alihkan UI dan uji penerimaan.** Ganti katalog dan workflow simulasi dengan data operasional. Pertahankan pratinjau web. Keluarkan generate PDF, pemeriksaan SHA-256, dan verifikasi publik dari alur MVP. Uji lintas akun dan organisasi hingga versi pengganti aktif, serta uji SSO dan RustFS di lingkungan integrasi.

Task 02 ditunda sampai akses SSO RSKM tersedia.

Pengajuan dari editor SOP menyimpan pilihan Reviewer berurutan dan satu atau dua Establisher ke database. Pilihan akun mengikuti izin lokal. Nomor SOP dibuat otomatis saat pengajuan pertama dalam format `KM_Organisasi_Nomor` dengan urutan per organisasi. Konfigurasi format oleh admin belum tersedia. Administrator lokal dapat menetapkan Reviewer untuk pengajuan database lama yang belum memiliki urutan. Halaman review menyediakan form edit isi SOP dan pengembalian dengan alasan.

## Keputusan bisnis yang masih terbuka

- [ ] Konfirmasi pemilik, daftar acuan, dan cara mencatat kelengkapan SOP lama pada Master List, serta akses khusus Quality Management.
- [ ] Konfirmasi format penomoran, penanganan duplikasi lama, dan aturan nomor revisi.
- [ ] Konfirmasi pilihan pejabat berdasarkan nama atau jabatan, batas pengubahan workflow default, pergantian pejabat, serta urutan dua Establisher.
- [ ] Konfirmasi metode paraf, tanda tangan atau QR, tujuan pengembalian Establisher, dan aturan paraf ulang setelah perubahan substantif.
- [ ] Konfirmasi mekanisme publikasi, tanggal kedaluwarsa, retensi arsip, dan pencabutan.
- [ ] Konfirmasi tampilan final di web, kebutuhan cetak atau unduh, serta jenis berkas historis.

## Setelah MVP

- [ ] Shared Visibility untuk jabatan yang ditentukan.
- [ ] Pengingat otomatis tanggal peninjauan.
- [ ] Notifikasi email melalui SMTP RSKM jika tersedia.
- [ ] Ekspor laporan atau metadata SOP sesuai prioritas PRD repo.

Impor SOP lama melalui aplikasi serta halaman Inbox dan My Task tersendiri berada di luar ruang lingkup.
