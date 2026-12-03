# Product Requirements Document (PRD)

## System Management — Pengelolaan SOP Rumah Sakit

## 1. Ringkasan Produk

**System Management** adalah aplikasi web internal rumah sakit untuk membuat, merevisi, menyetujui, menandatangani, menerbitkan, dan mengarsipkan dokumen Standar Operasional Prosedur (SOP) berdasarkan template resmi.

Aplikasi digunakan oleh seluruh unit sesuai hak akses, secara *on-demand* ketika terdapat kebutuhan pembuatan atau revisi SOP. Penggunaan diperkirakan jarang; beberapa unit tetap dapat mengakses sistem secara bersamaan tanpa pembatasan giliran. Identitas pegawai berasal dari *existing* SSO rumah sakit, sedangkan berkas disimpan pada *existing bucket* RustFS.

## 2. Permasalahan dan Tujuan

| Permasalahan | Tujuan Produk |
| --- | --- |
| Persetujuan manual sulit dipantau | Menyediakan proses approval digital dengan status dan catatan revisi. |
| Riwayat perubahan dan versi berlaku sulit diketahui | Mengendalikan revisi, pengesahan, distribusi, dan arsip SOP. |
| Penggunaan tanda tangan scan berisiko disalahgunakan | Membatasi penggunaan tanda tangan pada pihak berwenang dan mencatat tindakan. |
| Keaslian salinan dokumen sulit diperiksa | Menyediakan QR verifikasi dan pemeriksaan integritas PDF. |

## 3. Pengguna dan Peran

| Peran | Kebutuhan Utama |
| --- | --- |
| **User (Drafter)** | Membuat, mengubah, melihat *preview*, mengajukan SOP, dan memperbaiki draft yang ditolak. |
| **User (Viewer)** | Melihat SOP yang dapat diakses berdasarkan permission |
| **User (Supervisor)** | Memeriksa, menyetujui, menandatangani atau menolak draft SOP |
| **Administrator** | Mengelola template, pemetaan hak akses, dan konfigurasi aplikasi. |

## 4. Ruang Lingkup dan Prioritas Fitur

- **P0** = Kebutuhan wajib MVP
- **P1** = Penyempurnaan setelah MVP
- **P2** = Pengembangan lanjutan

*(Kebutuhan yang disetujui untuk MVP dijabarkan pada [SRS v1.3](SRS.md)).*

| ID | Fitur | Prioritas | Kebutuhan Produk |
| --- | --- | --- | --- |
| P-01 | SSO dan akses | P0 | Masuk memakai SSO *existing*; identitas, unit, dan jabatan dari sumber resmi; izin berdasarkan peran dan penugasan. |
| P-02 | Template SOP | P0 | Template berversi dengan kop, *layout*, *field* dinamis, dan slot tanda tangan yang ditentukan. |
| P-03 | Draft dan editor | P0 | Pengisian data, Quill.js, *autosave*, validasi, dan *preview*. |
| P-04 | Approval | P0 | Draft SOP yang sudah dibuat mendapatkan sebuah set of user yang harus mengapprove SOP tersebut |
| P-05 | Penandatanganan | P0 | Setelah semua *approval*, gambar hasil scan/crop, QR, atau keduanya sesuai izin dan slot; UUID setiap tindakan *sign*. |
| P-06 | PDF dan integritas | P0 | PDF final mengikuti template, nomor unik, SHA-256. |
| P-07 | Verifikasi QR | P0 | URL UUID dokumen menampilkan status dan riwayat tandatangan; pemeriksaan *hash* PDF. |
| P-08 | Arsip dan pengendalian SOP | P0 | Pencarian, unduhan berizin, riwayat revisi, tanggal berlaku, pencabutan, dan versi terdahulu. |
| P-09 | RustFS dan audit | P0 | Memanfaatkan *bucket existing* dengan *prefix* privat; mencatat tindakan penting dan pemulihan berkas. |
| P-10 | Notifikasi lanjutan | P1 | Pengingat *review* melalui email atau kanal yang disetujui; ekspor metadata dan laporan tambahan. (SMTP) |

## 5. Alur Bisnis dan Aturan Produk

### 5.1 Alur Approval

1. User (Drafter) menyusun draft, melihat *preview*, dan mengajukan SOP.
2. Draft yang telah jadi akan diberikan status harus ditanda tangani oleh beberapa User (Supervisor)
3. Jika salah satu menolak maka Draft dikembalikan lagi ke User (Drafter) dengan notes apa yang harus diperbaiki (notifikasi bisa lewat email)
4. Setelah semua menyetujui versi yang sama, QR yang berisikan TTE/ tandatangan/paraf ditempelkan di field Sign.
5. Sistem menghasilkan PDF final, menghitung SHA-256, menyimpan berkas ke RustFS, lalu menerbitkan dokumen dan mencatat audit.

### 5.2 Aturan Pengendalian SOP

- SOP yang diterbitkan tidak dapat diedit langsung; perubahan memerlukan versi dan persetujuan baru.
- SOP lama tetap berlaku selama revisi belum diterbitkan dan belum mencapai tanggal efektif, kecuali dicabut secara sah. Saat pengganti mulai berlaku, versi lama ditandai dan tetap dapat ditelusuri.
- Penomoran, masa berlaku, retensi, klasifikasi akses, dan pejabat pengganti mengikuti kebijakan rumah sakit.

## 6. Indikator Keberhasilan dan Penerimaan

| Ukuran | Target Usulan MVP |
| --- | --- |
| **Alur bisnis** | Seluruh skenario kritis SSO, draft, *approve/reject*, revisi, *sign*, publikasi, dan versi berlaku lulus UAT. |
| **Kesesuaian layout** | Template yang dibuat dari hasil isi form draft harus sesuai dengan template yang sedang/sudah di gunakan. |
| **Audit dan verifikasi** | Seluruh aksi dalam skenario tercatat; setiap QR menampilkan status dan identitas yang sesuai. |
| **Akses** | Setiap user memiliki akses yang bisa di kustomisasi untuk apa saja yang dapat dilihat atau Draft diberikan status publik/privat |

## 7. Rencana Implementasi, Dependensi, dan Risiko

### Tahapan Implementasi

| Tahap | Hasil |
| --- | --- |
| **1. Persiapan** | Template, hierarki, aturan nomor, akses, kontrak SSO, dan RustFS dikonfirmasi. |
| **2. Fondasi** | Laravel Fullstack, PostgreSQL, SSO, RustFS, template, dan draft berfungsi. |
| **3. Workflow** | *Approval*, revisi, penandatanganan, QR, PDF, dan arsip terintegrasi. Drafting, Revision, Approval, Generate PDF, Generate QR, Publish (Privat/Publik), Archived |
| **4. Pengujian** | Pengujian fungsionalitas aplikasi |
