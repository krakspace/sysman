# Daftar tugas

## Tampilan

- [x] Potong teks yang terlalu panjang dengan elipsis (`…`) dan tampilkan teks lengkap di tooltip.
- [x] Perbaiki warna dropdown agar sesuai dengan tema aplikasi.
- [x] Perbesar logo aplikasi.

## Pengelolaan pengguna, peran, dan izin

- [x] Cegah duplikasi data pengguna, peran, dan izin yang sudah terdaftar.
- [x] Tampilkan notifikasi jika data sudah terdaftar atau berhasil masuk ke sistem.
- [x] Tetapkan status **Aktif** untuk setiap pengguna baru. Status **Nonaktif** hanya dapat diatur melalui halaman **Edit Pengguna**.
- [x] Tampilkan pilihan peran dalam dua kolom di halaman **Edit Pengguna**.

## SSO dan sesi

- [ ] Gunakan NIK atau username dari SSO untuk login.
  - Form login sudah menerima NIK, username, atau email untuk akun lokal. Autentikasi SSO dan sinkronisasi pengguna menunggu spesifikasi serta akses uji SSO RSKM.
- [x] Untuk akun selain **Super Admin**, buat password secara otomatis dan sembunyikan dari UI. Data pengguna akan disinkronkan ke SSO.
- [ ] **Tahap berikutnya** — Tampilkan badge **SSO** pada pengguna yang login melalui SSO.
- [x] Tampilkan hitung mundur 3 detik setelah pengguna mengonfirmasi logout. Pengguna bisa membatalkan logout selama hitung mundur.

## Peningkatan bertahap

- [x] Cari pengguna berdasarkan nama, username, email, atau NIK dan filter peran serta status.
- [x] Tampilkan indikator loading saat menyimpan, mengajukan, dan mengunggah SOP.
- [x] Beri peringatan saat meninggalkan formulir yang belum disimpan.
- [x] Tampilkan durasi menunggu persetujuan Reviewer atau Establisher.
- [x] Hubungkan kartu statistik dasbor dengan daftar SOP sesuai status.
- [x] Periksa konsistensi komponen tabel, tooltip, dropdown dan modal pada mode terang dan gelap.
- [x] Simpan draf ke database agar dapat dilanjutkan dari perangkat lain.
  - Draf SIMSOP baru disimpan otomatis ke akun. Draf browser lama dapat dipindahkan melalui tombol **Simpan ke akun**.
- [x] Kirim pengingat peninjauan SOP melalui notifikasi aplikasi.
  - Pengingat mengikuti tanggal peninjauan yang tercatat pada SOP. Perintah `sop:review-reminders` dijadwalkan setiap hari pukul 08.00 WIB. Scheduler berjalan melalui `composer run dev` di lingkungan pengembangan.
- [x] Tampilkan perbandingan revisi SOP.
- [x] Ekspor laporan SOP ke Excel berdasarkan organisasi dan status.
- [x] Catat audit aktivitas admin saat pengguna, peran, atau izin berubah.
  - Menu **Administrasi > Aktivitas Admin** memerlukan migrasi tabel `admin_activities`.
  - Riwayat juga mencatat login, logout, dan aktivitas Masuk sebagai yang dilakukan admin.
