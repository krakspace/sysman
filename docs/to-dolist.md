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
