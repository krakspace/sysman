# Product Requirements Document (PRD)

## System Management — Pengelolaan SOP Rumah Sakit

**Organisasi:** RS Krakatau Medika (RSKM)  
**Status:** Draft — beberapa aturan bisnis masih memerlukan konfirmasi

## 1. Ringkasan Produk

System Management adalah aplikasi web internal rumah sakit untuk mengelola pembuatan, revisi, persetujuan, penetapan, publikasi, dan pengarsipan dokumen Standar Operasional Prosedur (SOP) berdasarkan template resmi rumah sakit.

Aplikasi digunakan oleh pegawai sesuai hak akses secara *on-demand*, terutama ketika terdapat kebutuhan pembuatan atau revisi SOP. Beberapa organisasi dapat menggunakan aplikasi secara bersamaan.

Identitas pegawai, organisasi, dan jabatan bersumber dari existing SSO RSKM. Penyimpanan berkas menggunakan existing bucket RustFS rumah sakit.

## 2. Permasalahan dan Tujuan

| Permasalahan | Tujuan Produk |
|---|---|
| Pembuatan SOP masih dilakukan secara manual menggunakan Microsoft Word. | Menyediakan editor SOP berdasarkan template resmi rumah sakit. |
| Penyimpanan SOP tersebar di Google Drive Quality Management dan masing-masing organisasi. | Menyediakan pusat pengelolaan dan pencarian SOP yang terintegrasi. |
| Sulit mengetahui SOP yang sudah tersedia dan yang belum dimiliki setiap organisasi. | Menyediakan Master List SOP dan dashboard untuk memantau kelengkapan SOP. |
| Riwayat revisi dan versi SOP yang berlaku sulit diketahui. | Menyediakan pengendalian versi, tanggal berlaku, dan arsip SOP. |

## 3. Pengguna dan Hak Akses

### 3.1 Struktur Pengguna

Hak akses aplikasi mempertimbangkan tiga komponen:

- **Organisasi:** unit kerja pegawai, seperti ICT, Human Capital (HC), dan Quality Management.
- **Jabatan:** posisi pegawai dalam organisasi, seperti Supervisor, Assistant Manager, Manager, dan Direktur.
- **Role aplikasi:** kewenangan pengguna dalam System Management.

Data organisasi dan jabatan mengikuti sumber resmi melalui integrasi SSO. Role aplikasi diatur melalui konfigurasi hak akses. Seorang pengguna dapat memiliki lebih dari satu role sesuai kewenangan dan penugasannya pada SOP tertentu.

### 3.2 Role Pengguna

| Role | Hak Akses dan Tanggung Jawab |
|---|---|
| Viewer | Melihat dan mencari SOP yang telah diterbitkan sesuai hak akses. |
| Drafter | Membuat dan mengubah draft, memilih template, menentukan visibilitas, memilih Reviewer dan Establisher, mengajukan SOP, serta memperbaiki draft yang dikembalikan. Contoh jabatan: Supervisor atau Assistant Manager. |
| Reviewer | Memeriksa dan mengubah isi maupun visibilitas draft yang menjadi tanggung jawabnya, memberikan paraf, atau mengembalikan draft dengan catatan revisi. |
| Establisher | Memeriksa, mengubah draft, mengembalikan draft untuk revisi, dan menetapkan SOP melalui tanda tangan. Contoh jabatan: Direktur PT. |
| Admin | Mengelola pemetaan role dan permission, template SOP, konfigurasi workflow, serta pengaturan aplikasi. Identitas pegawai tetap bersumber dari SSO. |

### 3.3 Visibilitas SOP

| Visibilitas | Ketentuan | Prioritas |
|---|---|---|
| Public | Dapat dilihat oleh seluruh pegawai internal yang memiliki akses aplikasi. | P0 |
| Private | Dapat dilihat oleh pengguna dalam organisasi pemilik SOP sesuai hak akses. | P0 |
| Shared | Dapat dilihat oleh jabatan tertentu yang diberikan akses. | P1 |

Drafter menentukan visibilitas saat membuat SOP. Reviewer dan Establisher yang ditugaskan dapat mengakses draft meskipun berada di luar organisasi pemilik. Reviewer dapat mengubah visibilitas selama proses review; kewenangan Establisher mengikuti pengaturan hak akses yang disepakati.

Visibilitas berlaku untuk SOP yang diterbitkan dan tidak menjadikan draft terbuka bagi seluruh Viewer. Struktur database disiapkan untuk mendukung nilai `PUBLIC`, `PRIVATE`, dan `SHARED` sejak MVP, tetapi pilihan Shared belum diaktifkan sampai fiturnya tersedia.

Akses khusus Quality Management terhadap SOP privat masih perlu dikonfirmasi.

## 4. Ruang Lingkup dan Prioritas Fitur

- **P0:** kebutuhan wajib MVP.
- **P1:** penyempurnaan setelah MVP.
- **P2:** pengembangan lanjutan.
- **TBC:** membutuhkan konfirmasi sebelum ditetapkan dalam ruang lingkup implementasi.

| ID | Fitur | Prioritas | Kebutuhan Produk |
|---|---|---|---|
| P-01 | SSO dan hak akses | P0 | Login menggunakan existing SSO serta pemetaan organisasi, jabatan, role, dan permission. |
| P-02 | Dashboard | P0 | Menampilkan jumlah SOP, SOP aktif, SOP dalam proses approval, SOP yang perlu ditinjau, serta kelengkapan SOP per organisasi sesuai hak akses. |
| P-03 | Master List SOP | P0 | Mengelola daftar SOP yang diperlukan setiap organisasi dan memantau status ketersediaannya. |
| P-04 | Template Management | P0 | Mengelola template resmi SOP, termasuk kop, layout, field dinamis, slot paraf dan tanda tangan, serta versi template. |
| P-05 | Draft dan editor | P0 | Membuat dan mengubah SOP menggunakan Quill.js, autosave, validasi field, dan preview dokumen. |
| P-06 | Approval Settings | P0 | Mengatur konfigurasi Reviewer berjenjang dan Establisher. Drafter dapat memilih pihak yang terlibat sesuai kewenangan. |
| P-07 | Sequential Review | P0 | Review dan paraf dilakukan secara berurutan; Reviewer dapat mengedit atau mengembalikan draft dengan catatan. |
| P-08 | SOP Establishment | P0 | Establisher melakukan penetapan setelah seluruh tahapan review selesai. |
| P-09 | Publikasi dan pencarian SOP | P0 | Menerbitkan, menampilkan, dan mencari SOP berdasarkan judul, nomor, organisasi, status, dan visibilitas. |
| P-10 | Versioning dan arsip | P0 | Membuat revisi dari SOP sebelumnya, mengendalikan versi yang berlaku, dan menyimpan riwayat versi terdahulu. |
| P-11 | RustFS Integration | P0 | Memanfaatkan existing bucket RustFS untuk penyimpanan berkas pendukung dan berkas historis sesuai hak akses. |
| P-12 | Activity History | P0 | Mencatat aktivitas pembuatan, perubahan, pengajuan, pengembalian, paraf, penetapan, dan publikasi pada detail SOP. |
| P-13 | In-App Notification | P0 | Memberikan notifikasi ketika SOP membutuhkan review, revisi, atau penetapan, tanpa halaman Inbox/My Task khusus. |
| P-14 | Review Date Reminder | P1 | Memberikan pengingat otomatis ketika SOP mendekati tanggal rencana peninjauan. |
| P-15 | Email Notification | P1 | Mengirimkan notifikasi melalui SMTP rumah sakit apabila tersedia. |
| P-16 | Shared Visibility | P1 | Memberikan akses SOP kepada jabatan tertentu. |
| P-17 | Export Report | P2 | Mengekspor laporan atau metadata SOP sesuai kebutuhan. |
| P-18 | QR Code | TBC | Menyediakan QR apabila diperlukan untuk metode paraf, tanda tangan, atau informasi SOP. |
| P-19 | Pencabutan SOP | TBC | Mencabut SOP melalui mekanisme dan pihak berwenang yang disepakati. |

### Di Luar Ruang Lingkup

- Generate PDF dan pemeriksaan integritas PDF menggunakan SHA-256.
- Fitur import SOP existing atau migrasi dokumen melalui aplikasi.
- Halaman Inbox, My Task, dan My Submission yang berdiri sendiri. Status dan aktivitas tetap dapat dilihat pada daftar serta detail SOP.

## 5. Alur Bisnis dan Aturan Produk

### 5.1 Dashboard dan Master List SOP

Dashboard menampilkan ringkasan SOP sesuai organisasi dan hak akses pengguna. Informasi yang disediakan meliputi jumlah SOP, SOP aktif, SOP dalam proses approval, SOP yang mendekati tanggal peninjauan, dan kelengkapan SOP per organisasi.

Master List SOP berfungsi sebagai daftar acuan SOP yang seharusnya dimiliki setiap organisasi. Setiap entri dapat dikaitkan dengan SOP yang dibuat dalam sistem.

| Status Ketersediaan | Keterangan |
|---|---|
| Belum tersedia | Belum terdapat SOP aktif maupun SOP baru yang sedang diproses untuk entri tersebut. |
| Dalam proses | SOP sedang dibuat atau diajukan, tetapi belum terdapat versi aktif. |
| Tersedia | Terdapat versi SOP yang sedang berlaku, meskipun revisi baru sedang diproses. |

Daftar SOP yang sudah tidak berlaku tidak dihitung sebagai tersedia apabila belum memiliki pengganti aktif. Penanggung jawab pengelolaan Master List SOP dan sumber daftar acuannya perlu dikonfirmasi.

### 5.2 Konfigurasi Approval

- Admin dapat mengatur konfigurasi Reviewer dan Establisher, termasuk workflow default yang dapat digunakan oleh organisasi.
- Drafter memilih Reviewer, menentukan urutannya, dan memilih Establisher secara terpisah sebelum mengajukan SOP.
- Pemilihan pihak yang berwenang mengikuti konfigurasi aplikasi.
- Reviewer bekerja secara berjenjang. Reviewer berikutnya baru dapat memberikan paraf setelah tahapan sebelumnya selesai.
- Nama dan jabatan penetap berasal dari Establisher yang dipilih saat pengajuan. Sistem mencatat tanggal penetapan saat persetujuan terakhir selesai. Ketiga informasi ini tidak diisi di form draf.
- Konfigurasi yang dipilih untuk suatu pengajuan dicatat agar perubahan pengaturan tidak otomatis mengubah workflow yang sedang berlangsung.
- Mekanisme pemilihan berdasarkan nama pegawai atau jabatan, serta batas kebebasan Drafter dalam mengubah workflow default, masih perlu dikonfirmasi.

### 5.3 Alur Pembuatan dan Approval SOP

1. Drafter membuat SOP, memilih template, dan mengisi informasi dokumen serta isi SOP.
2. Drafter menentukan visibilitas, tanggal berlaku, rencana peninjauan (opsional), tanggal berakhir (opsional), urutan Reviewer, dan Establisher.
3. Drafter melihat preview dan mengajukan SOP setelah seluruh field wajib terisi.
4. Sistem mengirimkan pengajuan kepada Reviewer pertama.
5. Reviewer memeriksa draft dan dapat mengedit isi atau visibilitas, memberikan paraf, atau mengembalikannya untuk revisi dengan catatan.
6. Jika disetujui, pengajuan dilanjutkan kepada Reviewer berikutnya. Jika dikembalikan, Drafter atau Reviewer sebelumnya melakukan perbaikan sesuai tujuan pengembalian.
7. Setelah seluruh Reviewer memberikan paraf, SOP diteruskan kepada Establisher.
8. Establisher memeriksa draft dan dapat mengedit, mengembalikan untuk revisi, atau menetapkan SOP melalui tanda tangan.
9. SOP yang telah ditetapkan dapat diterbitkan dan mulai berlaku sesuai tanggal efektif. Mekanisme publikasi otomatis atau manual masih perlu dikonfirmasi.
10. Sistem menyimpan versi final, riwayat approval, dan aktivitas terkait. Sistem tidak menghasilkan file PDF.

### 5.4 Aturan Pengembalian dan Revisi Draft

- Pengembalian draft wajib disertai catatan revisi dan mencatat pihak yang mengembalikan serta pihak yang harus melakukan perbaikan.
- Mengikuti catatan awal, Reviewer yang telah memberikan paraf tidak perlu mengulang paraf ketika draft diperbaiki. Namun, aturan ini masih perlu dikonfirmasi khususnya apabila isi SOP berubah secara substantif.
- Perubahan draft oleh Reviewer maupun Establisher dicatat dalam Activity History. Aturan review ulang setelah perubahan substantif masih TBC.
- Establisher dapat mengembalikan draft untuk revisi; tujuan pengembalian (Drafter saja atau Reviewer sebelumnya) masih TBC.

### 5.5 Status SOP

Status workflow dan status keberlakuan dokumen dipisahkan agar revisi baru tidak memengaruhi SOP lama yang masih berlaku.

**Workflow Status**

| Status | Keterangan |
|---|---|
| DRAFT | SOP sedang disusun. |
| IN_REVIEW | SOP sedang melalui review berjenjang. |
| NEEDS_REVISION | SOP dikembalikan untuk diperbaiki. |
| WAITING_ESTABLISHMENT | Seluruh review selesai dan menunggu penetapan. |
| ESTABLISHED | SOP sudah ditetapkan. |

**Document Status** (untuk versi yang telah ditetapkan)

| Status | Keterangan |
|---|---|
| PENDING | SOP belum diterbitkan atau belum mencapai tanggal efektif. |
| ACTIVE | SOP telah diterbitkan dan sedang berlaku. |
| ARCHIVED | SOP telah digantikan versi yang lebih baru. |
| EXPIRED | SOP telah mencapai tanggal berakhir, jika kebijakan kedaluwarsa diterapkan. |
| REVOKED | SOP dicabut secara resmi (TBC). |

### 5.6 Pengendalian Tanggal SOP

| Field | Keterangan | Ketentuan |
|---|---|---|
| Established Date | Tanggal penetapan oleh Establisher. | Otomatis saat penetapan. |
| Effective Date | Tanggal SOP mulai berlaku. | Wajib sebelum penetapan. |
| Review Date | Rencana peninjauan atau pembaruan SOP. | Opsional. |
| Expired Date | Tanggal SOP berhenti berlaku. | Opsional (nullable), penerapan TBC. |

Tanggal peninjauan tidak otomatis mengakhiri keberlakuan SOP. Pengingat otomatis tanggal peninjauan merupakan fitur P1; tanggalnya tetap dapat dicatat dan ditampilkan sejak MVP.

Sebagai aturan awal, SOP menjadi aktif setelah ditetapkan, diterbitkan, dan mencapai tanggal efektif. Aturan terkait tanggal berlaku dan kedaluwarsa mengikuti kebijakan rumah sakit yang akan dikonfirmasi.

### 5.7 Version Control dan Arsip

- SOP yang telah ditetapkan tidak dapat diedit langsung.
- Perubahan setelah penetapan dilakukan dengan membuat draft revisi dari versi sebelumnya dan menjalani proses approval baru.
- SOP lama tetap aktif selama versi pengganti belum diterbitkan dan belum mulai berlaku, kecuali SOP tersebut telah kedaluwarsa atau dicabut sesuai kebijakan rumah sakit.
- Setelah versi pengganti aktif, versi sebelumnya diarsipkan. Hanya satu versi dari SOP yang sama yang berstatus ACTIVE pada satu waktu.
- Versi terdahulu tetap dapat ditelusuri oleh pengguna berwenang. Tidak diperlukan fitur perbandingan perubahan per kata.
- Aturan penomoran SOP, nomor revisi, retensi arsip, dan penggantian pejabat mengikuti kebijakan rumah sakit.

### 5.8 Activity History dan Notifikasi

Pada detail SOP, sistem menampilkan riwayat aktivitas secara kronologis yang mencakup identitas pengguna, waktu, tindakan, tahapan review, dan catatan revisi jika ada.

Notifikasi dalam aplikasi diberikan kepada pihak terkait saat diperlukan review, revisi, atau penetapan. Notifikasi tidak memerlukan modul Inbox/My Task tersendiri. Pengguna dapat membuka detail SOP dari notifikasi atau daftar SOP sesuai hak akses.

## 6. Rekomendasi Struktur Menu

| Menu | Fungsi |
|---|---|
| Dashboard | Ringkasan SOP dan kelengkapan SOP per organisasi. |
| All SOP | Pencarian dan daftar SOP berdasarkan hak akses, termasuk filter status bagi pengguna berwenang. |
| Master List SOP | Daftar acuan dan status ketersediaan SOP. |
| Create SOP | Membuat SOP baru. |
| My Draft | Mengelola draft yang dibuat pengguna. |
| Archive | Melihat versi SOP terdahulu sesuai hak akses. |
| Template Management | Mengelola template SOP. |
| Approval Settings | Mengelola konfigurasi Reviewer dan Establisher. |
| Role & Permission | Mengelola pemetaan hak akses pengguna. |
| General Settings | Mengelola konfigurasi umum aplikasi. |

Menu ditampilkan sesuai role dan permission pengguna. Activity History berada pada detail SOP, bukan menu audit terpisah.

## 7. Indikator Keberhasilan dan Penerimaan

| Aspek | Kriteria Penerimaan |
|---|---|
| SSO dan hak akses | Pengguna dapat login dan hanya mengakses menu, SOP, serta berkas yang sesuai kewenangannya. |
| Dashboard dan Master List | Ringkasan dan status ketersediaan SOP sesuai dengan data dan hak akses pengguna. |
| Template dan editor | Hasil preview mengikuti template resmi; draft dapat disimpan, dimuat ulang, dan divalidasi. |
| Approval | Reviewer melakukan paraf secara berurutan; Establisher hanya dapat menetapkan setelah seluruh review yang diwajibkan selesai. |
| Revisi draft | Draft dapat dikembalikan dengan catatan dan diproses kembali berdasarkan aturan yang telah disepakati. |
| Publikasi dan pencarian | SOP yang telah diterbitkan dapat ditemukan oleh pengguna yang berhak. SOP privat tidak muncul bagi pengguna tanpa izin. |
| Versioning | Revisi baru tidak menonaktifkan versi lama sebelum pengganti mulai berlaku, kecuali sesuai kebijakan pencabutan atau kedaluwarsa. |
| Activity History | Aktivitas penting dan identitas pelakunya tercatat serta dapat ditelusuri oleh pihak berwenang. |
| Penyimpanan | Berkas tersimpan pada existing bucket RustFS dan tidak dapat diakses tanpa izin. |
| Notifikasi | Pihak terkait menerima notifikasi saat perlu melakukan review, revisi, atau penetapan. |

Seluruh skenario P0 harus lulus User Acceptance Test (UAT) sebelum aplikasi digunakan secara operasional. Fitur TBC tidak menjadi kriteria kelulusan MVP sebelum ruang lingkupnya disepakati.

## 8. Rencana Implementasi

| Tahap | Hasil |
|---|---|
| 1. Persiapan | Konfirmasi template, Master List, struktur organisasi, workflow, penomoran, kebijakan tanggal, SSO, dan RustFS. |
| 2. Fondasi | Integrasi SSO, database, hak akses, template, editor, penyimpanan, dan Master List. |
| 3. Workflow | Review berjenjang, revisi, penetapan, publikasi, notifikasi, pencarian, dashboard, dan arsip. |
| 4. Pengujian | Pengujian fungsi, hak akses, penyimpanan, integrasi, dan UAT. |

### 8.1 Teknologi

| Komponen | Teknologi |
|---|---|
| Aplikasi | Laravel Fullstack |
| Database | PostgreSQL |
| UI Template | Tabler.io |
| Rich Text Editor | Quill.js |
| Asset Bundler | Vite.js |
| Asynchronous Request | Fetch API atau Axios |
| Authentication | Existing SSO RSKM |
| Object Storage | Existing RustFS Bucket dengan prefix privat |
| Email Notification | Existing SMTP (jika tersedia, P1) |

Detail struktur database, API, format penyimpanan konten, dan konfigurasi infrastruktur akan dibahas pada SRS.

### 8.2 Dependensi dan Risiko

| Dependensi atau Risiko | Penanganan |
|---|---|
| Ketersediaan data organisasi dan jabatan melalui SSO. | Konfirmasi kontrak integrasi dan sumber data resmi sebelum implementasi hak akses. |
| Master List belum tersedia atau belum lengkap. | Tetapkan pihak pengelola dan daftar acuan sebelum mengukur kelengkapan SOP. |
| Pergantian pejabat saat approval berlangsung. | Tentukan aturan penggantian Reviewer atau Establisher tanpa menghilangkan riwayat tindakan. |
| Perubahan isi setelah Reviewer memberikan paraf. | Konfirmasi aturan review ulang untuk perubahan substantif. |
| Draft diubah oleh lebih dari satu pengguna. | Batasi pengeditan pada pihak yang berwenang dan cegah penimpaan perubahan tanpa disadari. |
| Akses atau gangguan penyimpanan RustFS. | Gunakan akses berizin dan penanganan kegagalan penyimpanan; ikuti mekanisme pemulihan existing. |
| SOP lama tidak dimigrasikan melalui aplikasi. | Dashboard hanya mencerminkan data yang tercatat di sistem. Tentukan penanganan SOP existing di luar scope fitur import agar kelengkapan tidak disalahartikan. |

## 9. Open Issues (To Be Confirmed)

| ID | Hal yang Perlu Dikonfirmasi |
|---|---|
| OI-01 | Apakah Quality Management dapat melihat seluruh SOP termasuk SOP privat? Apakah Private mencakup seluruh pegawai organisasi pemilik? |
| OI-02 | Apakah daftar acuan Master List SOP sudah tersedia dan siapa yang berhak mengelolanya? Bagaimana pencatatan kelengkapan SOP existing tanpa fitur import? |
| OI-03 | Apakah Reviewer dan Establisher dipilih berdasarkan nama pegawai, jabatan, atau kombinasi keduanya? |
| OI-04 | Apakah Drafter bebas mengubah urutan Reviewer atau wajib mengikuti workflow default tertentu? Bagaimana jika pejabat berganti saat proses berlangsung? |
| OI-05 | Apakah paraf sebelumnya tetap berlaku apabila Reviewer, Drafter, atau Establisher mengubah isi SOP secara substantif? |
| OI-06 | Apakah Establisher hanya dapat mengembalikan draft kepada Drafter atau juga kepada Reviewer sebelumnya? |
| OI-07 | Metode paraf dan tanda tangan yang digunakan: approval melalui SSO, QR, tanda tangan basah, atau mekanisme lain yang disetujui. |
| OI-08 | Format SOP final pada website, kebutuhan print/unduh, serta jenis berkas historis yang perlu disimpan di RustFS mengingat tidak ada generate PDF dan fitur import. |
| OI-09 | Mekanisme penomoran SOP dan nomor revisi: manual, oleh Quality Management, atau otomatis. |
| OI-10 | Apakah SOP otomatis diterbitkan setelah ditetapkan atau memerlukan publikasi terpisah? Siapa yang berhak menerbitkan? |
| OI-11 | Apakah SOP memiliki tanggal kedaluwarsa atau hanya tanggal peninjauan? Konfirmasi juga aturan tanggal efektif dan retensi arsip. |
| OI-12 | Apakah SOP dapat dicabut dan siapa pihak yang berwenang mengajukan atau menyetujui pencabutan? |

---

Dokumen ini berfokus pada kebutuhan produk. Keputusan pada Open Issues belum dianggap sebagai aturan final sampai dikonfirmasi oleh pihak terkait.
