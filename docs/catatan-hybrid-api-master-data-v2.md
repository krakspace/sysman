# Catatan Integrasi Master-Data-v2 RSKM

Panduan praktis untuk mengambil data induk pegawai, jabatan, unit kerja, perusahaan, dan lokasi melalui Hybrid API.

Sumber yang diakses pada 23 Desember 2026:

- [Panduan Hybrid API](https://dev.rskm.id/master_v2/docs/api/guide)
- [Dokumentasi OpenAPI/Scramble](https://dev.rskm.id/master_v2/docs/api#/)
- Ekspor `document.json` (OpenAPI 3.1.2, versi API 0.0.1)

## 1. Pilihan metode integrasi

| Aspek | Internal SSO (batch terenkripsi) | RESTful V1 |
| --- | --- | --- |
| Endpoint | `GET /api/get_data` | `GET /api/v1/master-data/{resource}` |
| Kegunaan | Komunikasi antar-aplikasi SSO internal | Integrasi baru atau eksternal |
| Permintaan | Satu atau beberapa model dalam satu request | Satu resource per request |
| Autentikasi | `client_crypt_check`, melalui `ApiHelper` | Kredensial aplikasi `client_apps` |
| Kredensial | `SSO_CLIENT_ID`, `SSO_CLIENT_SECRET`, `APP_KEY_ENC` | `X-Client-Id`, `X-Client-Secret` |
| Hasil | Properti berdasarkan model dan label | JSON dengan `data` dan paginasi untuk endpoint daftar |

REST V1 menyediakan operasi baca (`GET`). Batch terenkripsi digunakan oleh aplikasi internal yang sudah memiliki `ApiHelper`, seperti `sso-office`, `sso-asset`, `sso-surat`, dan `sso-auth`.

## 2. Akses REST V1

Base URL API

```text
https://dev.rskm.id/master_v2/api
```

Kirim kedua header autentikasi pada setiap request REST.

- `X-Client-Id`
- `X-Client-Secret`

Panduan juga mendukung query `client_id` dan `client_secret`. Penggunaan header menghindari penyertaan kredensial pada URL. Nilai kredensial berasal dari konfigurasi server aplikasi.

### Contoh Laravel

```php
use Illuminate\Support\Facades\Http;

$base = 'https://dev.rskm.id/master_v2/api/v1/master-data';
$headers = [
    'X-Client-Id' => $clientId,
    'X-Client-Secret' => $clientSecret,
];

$response = Http::withHeaders($headers)->get("$base/employee-positions", [
    'employee_id' => $employeeId,
    'include' => 'position,organization',
    'status' => 'active',
    'per_page' => 100,
])->throw();

$assignments = $response->json('data', []);
```

Contoh tersebut mengambil riwayat penempatan berdasarkan ID pegawai dengan relasi jabatan dan unit.

## 3. Daftar resource

Seluruh path REST di bawah ini relatif terhadap `/api/v1/master-data`. Ketujuh resource menyediakan endpoint daftar dan detail `/{id}` menurut ekspor OpenAPI.

| Model | Resource REST | Filter REST utama |
| --- | --- | --- |
| `EmployeePosition` (riwayat dan jabatan aktif pegawai) | `/employee-positions` | `employee_id`, `position_id`, `organization_id` untuk pencocokan ID integer. `include_descendants` dan `max_level_down` untuk hierarki. `include` untuk relasi. |
| `Organization` (unit kerja, bagian, departemen) | `/organizations` | `search` mencari kode, nama atau `cost_center`. `code` untuk kode persis. `asset_control_center` dan `ticket_control_center` berupa filter boolean. |
| `Position` (jabatan) | `/positions` | `organization_id` membatasi unit kerja. `include_descendants=1` menyertakan bawahan. `level_id` membatasi tingkatan jabatan dan `search` mencari teks. |
| `Employee` (pegawai) | `/employees` | `search`, `code`, `username` untuk pencarian identitas pegawai. |
| `Level` (tingkatan jabatan) | `/levels` | `search` untuk pencarian tingkatan. |
| `Company` (perusahaan, vendor, customer) | `/companies` | `search` mencari kode, nama atau NPWP. `code` mencocokkan kode persis. `is_supplier` serta `is_customer` merupakan filter boolean. |
| `Location` (lokasi atau ruangan) | `/locations` | `search` mencari kode atau nama. `code` mencocokkan kode persis. `organization_id`, `parent_id`, `location_kind_id` mencocokkan ID integer. |

Filter daftar yang berulang dalam panduan meliputi `active` untuk status, `sort_by` dan `sort_dir` untuk pengurutan, serta `per_page` untuk paginasi. Contoh filter boolean REST menggunakan `1` atau `0`. Parameter `include` pada EmployeePosition dapat memuat `employee`, `position`, dan `organization`. Parameter `include_descendants` berupa boolean dan `max_level_down` berupa integer untuk membatasi kedalaman hierarki bawahan.

### Endpoint hierarki dan relasi

| Endpoint GET | Keterangan |
| --- | --- |
| `/organizations/{id}/descendants` | Mengambil unit-unit bawahan |
| `/positions/{id}/descendants` | Mengambil jabatan bawahan |
| `/positions/{id}/holders` | Mengambil pemegang jabatan aktif serta riwayat jabatan |

## 4. Batch terenkripsi

Susun parameter sebagai array JSON. Setiap elemen berisi:

- `model` untuk nama model.
- `method` dengan nilai `get` untuk daftar atau `find` untuk satu rekaman.
- `parameter` untuk filter model.
- `label` opsional untuk membedakan permintaan pada model yang sama.

### Filter internal per model

| Model | Parameter yang dicantumkan dalam panduan |
| --- | --- |
| `EmployeePosition` | `search_by` dan `search_value` (contoh `employee_id`, `position_id`, `organization_id`), `search_by_array`, `where_in_by` dan `value_get_lower` untuk turunan unit atau jabatan, `max_level_down` |
| `Organization` | `search_by` dan `search_value` (ID, kode, `parent_id`), `asset_control_center=true` untuk unit pengendali aset, `ticket_control_center=true` untuk unit pengendali tiket |
| `Position` | `search_by` dan `search_value` (ID, `organization_id`, `level_id`), `search_by_array`, `where_in_by` atau `where_not_in_by` bersama `value_get_lower` untuk hierarki unit |
| `Employee` | `search_by` dan `search_value` (ID, kode, username, email) |
| `Level` | `id` opsional, hasil diurutkan ascending berdasarkan `sort` |
| `Company` | `search_by` dan `search_value` (ID, kode), `is_supplier=true` untuk vendor, `is_customer=true` untuk customer |
| `Location` | `search_by` dan `search_value` (ID, kode, `organization_id`) |

`search_by` menentukan kolom dan `search_value` menentukan nilai persis yang dicari. `search_by_array` menerima associative array untuk beberapa kolom. Kombinasi `where_in_by` dan `value_get_lower` menelusuri ke bawah pada kolom hierarki terkait. `where_not_in_by` dipakai pada Position untuk mengecualikan hierarki tersebut. `max_level_down` membatasi kedalaman penelusuran EmployeePosition.

Pada model Position, panduan menyebut bahwa `get` dan `find` memuat relasi level secara otomatis.

### Contoh mengambil beberapa model dalam satu request

```php
$payload = json_encode([
    [
        'model' => 'EmployeePosition',
        'method' => 'get',
        'parameter' => [
            'search_by' => 'employee_id',
            'search_value' => $employeeId,
        ],
    ],
    [
        'model' => 'Organization',
        'method' => 'get',
        'label' => 'All',
        'parameter' => [],
    ],
    [
        'model' => 'Organization',
        'method' => 'find',
        'label' => 'Detail',
        'parameter' => [
            'search_by' => 'id',
            'search_value' => $organizationId,
        ],
    ],
    [
        'model' => 'Level',
        'method' => 'get',
        'parameter' => [],
    ],
]);

$result = ApiHelper::get_data($payload);

$assignments = $result->EmployeePosition ?? [];
$units = $result->OrganizationAll ?? [];
$unit = $result->OrganizationDetail ?? null;
$levels = $result->Level ?? [];
```

Properti hasil memakai pola `model + label`, sehingga permintaan terhadap model yang sama dapat dibedakan dalam satu batch.

## 5. Permintaan REST paralel

Gunakan `Http::pool()` jika beberapa resource perlu diambil secara bersamaan. Contoh memakai `$base` dan `$headers` dari bagian 2.

```php
$responses = Http::pool(fn ($pool) => [
    $pool->as('assignments')->withHeaders($headers)
        ->get("$base/employee-positions", [
            'employee_id' => $employeeId,
            'status' => 'active',
            'per_page' => 100,
        ]),
    $pool->as('units')->withHeaders($headers)
        ->get("$base/organizations", [
            'status' => 'active',
            'per_page' => 100,
        ]),
    $pool->as('levels')->withHeaders($headers)
        ->get("$base/levels", [
            'status' => 'active',
            'per_page' => 100,
        ]),
]);

$assignments = $responses['assignments']->throw()->json('data', []);
$units = $responses['units']->throw()->json('data', []);
$levels = $responses['levels']->throw()->json('data', []);
```

Setiap response memiliki status dan paginasi tersendiri. Proses halaman berikutnya jika seluruh data diperlukan.

## 6. Contoh pengambilan data per model

Berikut seluruh skenario contoh per model dari guide, disusun kembali memakai `$base` dan `$headers` pada bagian 2. Contoh batch membutuhkan `ApiHelper` dari lingkungan SSO. Query `status=active` dan `per_page=100` mengikuti contoh pada guide. Perbedaan `status` dan `active` dijelaskan pada bagian 9.

### 6.1 EmployeePosition

Mengambil penempatan dan jabatan pegawai berdasarkan ID pegawai.

**Batch SSO**

```php
$batch = json_encode([[
    'model' => 'EmployeePosition',
    'method' => 'get',
    'parameter' => [
        'search_by' => 'employee_id',
        'search_value' => $employeeId,
    ],
]]);

$assignments = ApiHelper::get_data($batch)->EmployeePosition ?? [];
```

**REST V1**

```php
$assignments = Http::withHeaders($headers)
    ->get("$base/employee-positions", [
        'employee_id' => $employeeId,
        'include' => 'position,organization',
        'status' => 'active',
        'per_page' => 100,
    ])
    ->throw()->json('data', []);
```

### 6.2 Organization

Mengambil daftar unit yang berperan sebagai pengendali aset.

**Batch SSO**

```php
$batch = json_encode([[
    'model' => 'Organization',
    'method' => 'get',
    'parameter' => ['asset_control_center' => true],
]]);

$units = ApiHelper::get_data($batch)->Organization ?? [];
```

**REST V1**

```php
$units = Http::withHeaders($headers)
    ->get("$base/organizations", [
        'asset_control_center' => 1,
        'status' => 'active',
        'per_page' => 100,
    ])
    ->throw()->json('data', []);
```

### 6.3 Position

Mengambil jabatan dalam suatu unit kerja dengan menyertakan hierarki unit bawahannya.

**Batch SSO**

```php
$batch = json_encode([[
    'model' => 'Position',
    'method' => 'get',
    'parameter' => [
        'where_in_by' => 'organization_id',
        'value_get_lower' => $organizationId,
    ],
]]);

$positions = ApiHelper::get_data($batch)->Position ?? [];
```

**REST V1**

```php
$positions = Http::withHeaders($headers)
    ->get("$base/positions", [
        'organization_id' => $organizationId,
        'include_descendants' => 1,
        'status' => 'active',
        'per_page' => 100,
    ])
    ->throw()->json('data', []);
```

### 6.4 Employee

Mengambil detail satu pegawai menggunakan ID.

**Batch SSO**

```php
$batch = json_encode([[
    'model' => 'Employee',
    'method' => 'find',
    'parameter' => [
        'search_by' => 'id',
        'search_value' => $employeeId,
    ],
]]);

$employee = ApiHelper::get_data($batch)->Employee ?? null;
```

**REST V1**

```php
$employee = Http::withHeaders($headers)
    ->get("$base/employees/{$employeeId}")
    ->throw()->json('data');
```

### 6.5 Level

Mengambil daftar tingkatan jabatan.

**Batch SSO**

```php
$batch = json_encode([[
    'model' => 'Level',
    'method' => 'get',
    'parameter' => [],
]]);

$levels = ApiHelper::get_data($batch)->Level ?? [];
```

**REST V1**

```php
$levels = Http::withHeaders($headers)
    ->get("$base/levels", [
        'status' => 'active',
        'per_page' => 100,
    ])
    ->throw()->json('data', []);
```

### 6.6 Company

Mengambil daftar pemasok atau vendor.

**Batch SSO**

```php
$batch = json_encode([[
    'model' => 'Company',
    'method' => 'get',
    'parameter' => ['is_supplier' => true],
]]);

$suppliers = ApiHelper::get_data($batch)->Company ?? [];
```

**REST V1**

```php
$suppliers = Http::withHeaders($headers)
    ->get("$base/companies", [
        'is_supplier' => 1,
        'status' => 'active',
        'per_page' => 100,
    ])
    ->throw()->json('data', []);
```

### 6.7 Location

Mengambil lokasi atau ruangan milik unit kerja tertentu.

**Batch SSO**

```php
$batch = json_encode([[
    'model' => 'Location',
    'method' => 'get',
    'parameter' => [
        'search_by' => 'organization_id',
        'search_value' => $organizationId,
    ],
]]);

$locations = ApiHelper::get_data($batch)->Location ?? [];
```

**REST V1**

```php
$locations = Http::withHeaders($headers)
    ->get("$base/locations", [
        'organization_id' => $organizationId,
        'status' => 'active',
        'per_page' => 100,
    ])
    ->throw()->json('data', []);
```

## 7. Respons dan paginasi

Ekspor OpenAPI mencantumkan struktur respons daftar berikut.

| Properti | Keterangan |
| --- | --- |
| `success` | Status keberhasilan |
| `message` | Pesan respons |
| `data` | Data hasil permintaan |
| `meta.current_page` | Halaman saat ini |
| `meta.per_page` | Jumlah item per halaman |
| `meta.total` | Total item |
| `meta.last_page` | Halaman terakhir |
| `links` | Tautan `first`, `last`, `prev`, dan `next` |

OpenAPI mencatat HTTP `429` untuk pembatasan permintaan dan HTTP `404` pada endpoint detail Employee, Position, dan Location.

## 8. Referensi lengkap OpenAPI/Scramble

Bagian ini berdasarkan spesifikasi yang dimuat oleh [halaman dokumentasi API](https://dev.rskm.id/master_v2/docs/api#/). Spesifikasi tersebut cocok dengan ekspor lokal `document.json`.

### 8.1 Informasi API dan autentikasi

| Properti | Nilai |
| --- | --- |
| Judul | Master-Data-v2 |
| Versi API | `0.0.1` |
| Versi spesifikasi | OpenAPI `3.1.2` |
| Server | `https://dev.rskm.id/master_v2/api` |
| Prefix resource | `/v1/master-data` |
| Jumlah operasi | 17 |
| Metode HTTP | `GET` pada seluruh operasi |
| Format respons | `application/json` |

Skema keamanan yang dideklarasikan di OpenAPI:

| Nama skema | Tipe | Lokasi | Nama header |
| --- | --- | --- | --- |
| `clientId` | `apiKey` | `header` | `X-Client-Id` |
| `clientSecret` | `apiKey` | `header` | `X-Client-Secret` |

Spesifikasi menuliskan kedua skema sebagai entri keamanan terpisah. Panduan integrasi mengharuskan kedua header pada request REST, sehingga contoh di catatan ini mengirim keduanya. Perilaku autentikasi server perlu dikonfirmasi dengan kredensial aplikasi yang valid.

### 8.2 Seluruh operasi REST

Semua path pada tabel relatif terhadap base URL `https://dev.rskm.id/master_v2/api/v1/master-data`. Seluruh operasi berikut menggunakan `GET`. Kolom parameter mengikuti deklarasi formal OpenAPI, sedangkan filter tambahan dari guide terdapat pada bagian 3 dan 6.

| Path | Operation ID | Parameter formal | Tipe `data` saat 200 | Status lain |
| --- | --- | --- | --- | --- |
| `/employee-positions` | `v1.master_data.employee-positions.index` | — | `string`, berpaginasi | 429 |
| `/employee-positions/{id}` | `v1.master_data.employee-positions.show` | `id` | `array` | 429 |
| `/employees` | `v1.master_data.employees.index` | — | `string`, berpaginasi | 429 |
| `/employees/{id}` | `v1.master_data.employees.show` | `id` | `array` | 404, 429 |
| `/levels` | `v1.master_data.levels.index` | — | `string`, berpaginasi | 429 |
| `/levels/{id}` | `v1.master_data.levels.show` | `id` | `array` | 429 |
| `/organizations` | `v1.master_data.organizations.index` | `asset_control_center`, `ticket_control_center` | `string`, berpaginasi | 429 |
| `/organizations/{id}` | `v1.master_data.organizations.show` | `id` | `array` | 429 |
| `/organizations/{id}/descendants` | `v1.master_data.organizations.descendants` | `id` | `array` | 429 |
| `/positions` | `v1.master_data.positions.index` | — | `string`, berpaginasi | 429 |
| `/positions/{id}` | `v1.master_data.positions.show` | `id` | `array` | 404, 429 |
| `/positions/{id}/descendants` | `v1.master_data.positions.descendants` | `id` | `array` | 429 |
| `/positions/{id}/holders` | `v1.master_data.positions.holders` | `id` | `object` | 429 |
| `/companies` | `v1.master_data.companies.index` | — | `string`, berpaginasi | 429 |
| `/companies/{id}` | `v1.master_data.companies.show` | `id` | `array` | 429 |
| `/locations` | `v1.master_data.locations.index` | — | `string`, berpaginasi | 429 |
| `/locations/{id}` | `v1.master_data.locations.show` | `id` | `array` | 404, 429 |

Pengelompokan operasi pada dokumentasi:

| Tag | Tag API |
| --- | --- |
| Master Data - Employee Positions | `EmployeePositionApi` |
| Master Data - Employees | `EmployeeApi` |
| Master Data - Levels | `LevelApi` |
| Master Data - Organizations | `OrganizationApi` |
| Master Data - Positions | `PositionApi` |
| Reference Data - Companies | `CompanyApi` |
| Reference Data - Locations | `LocationApi` |

### 8.3 Parameter request yang dideklarasikan

| Nama | Lokasi | Tipe | Wajib | Keterangan |
| --- | --- | --- | --- | --- |
| `id` | Path | `integer` | Ya | Berlaku pada setiap path yang memuat `{id}`. |
| `asset_control_center` | Query | `string` | Tidak | Dideklarasikan pada `GET /organizations`. Guide mencontohkan nilai `1` atau `0`. |
| `ticket_control_center` | Query | `string` | Tidak | Dideklarasikan pada `GET /organizations`. Guide mencontohkan nilai boolean `1` atau `0`. |

Seluruh operasi menggunakan GET dan tidak mendeklarasikan request body. Banyak filter yang dijelaskan oleh guide, termasuk `search`, `per_page`, dan `include`, belum muncul pada daftar parameter formal OpenAPI ini.

### 8.4 Respons sukses daftar (HTTP 200)

Ketujuh endpoint daftar menggunakan skema yang sama. Seluruh properti berikut dideklarasikan wajib pada respons.

| Properti | Tipe OpenAPI | Nilai atau keterangan |
| --- | --- | --- |
| `success` | `boolean` | Status keberhasilan |
| `message` | `string` | Konstanta `Daftar data berhasil diambil.` |
| `data` | `string` | Tipe sebagaimana dideklarasikan spesifikasi |
| `meta` | `object` | Informasi paginasi |
| `meta.current_page` | `integer` | Halaman saat ini |
| `meta.per_page` | `integer` | Jumlah item dalam satu halaman |
| `meta.total` | `integer` | Total item |
| `meta.last_page` | `integer` | Halaman terakhir |
| `links` | `object` | URL paginasi |
| `links.first` | `string` | URL halaman pertama |
| `links.last` | `string` | URL halaman terakhir |
| `links.prev` | `string` atau `null` | URL halaman sebelumnya jika tersedia |
| `links.next` | `string` atau `null` | URL halaman berikutnya jika tersedia |

Contoh struktur berdasarkan tipe OpenAPI. Nilai ilustratif, bukan hasil request ke server.

```json
{
  "success": true,
  "message": "Daftar data berhasil diambil.",
  "data": "<data sesuai spesifikasi>",
  "meta": {
    "current_page": 1,
    "per_page": 100,
    "total": 0,
    "last_page": 1
  },
  "links": {
    "first": "<URL halaman pertama>",
    "last": "<URL halaman terakhir>",
    "prev": null,
    "next": null
  }
}
```

Guide memperlakukan `data` sebagai daftar dalam contoh Laravel. Periksa tipe respons aktual sebelum menerapkan kontrak data yang ketat.

### 8.5 Respons sukses detail dan descendants (HTTP 200)

Tujuh endpoint `/{id}` dan dua endpoint `/descendants` memiliki struktur respons bersama:

| Properti | Tipe | Wajib | Keterangan |
| --- | --- | --- | --- |
| `success` | `boolean` | Ya | Status keberhasilan |
| `message` | `string` | Ya | Konstanta `OK` |
| `data` | `array` | Ya | Daftar atau hasil detail, dengan `items` yang belum mendefinisikan skema elemen |

```json
{
  "success": true,
  "message": "OK",
  "data": []
}
```

### 8.6 Respons pemegang jabatan (HTTP 200)

Khusus `GET /positions/{id}/holders`, `data` berupa object dengan dua properti wajib:

- `active` bertipe array untuk pemegang jabatan aktif.
- `history` bertipe array untuk riwayat pemegang jabatan.

OpenAPI belum menentukan skema masing-masing elemen dari kedua array.

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "active": [],
    "history": []
  }
}
```

Contoh pemanfaatan hasil pada Laravel:

```php
$holders = Http::withHeaders($headers)
    ->get("$base/positions/{$positionId}/holders")
    ->throw()->json('data');

$activeHolders = $holders['active'] ?? [];
$holderHistory = $holders['history'] ?? [];
```

### 8.7 Respons kesalahan

| Status HTTP | Cakupan dalam OpenAPI | Penjelasan |
| --- | --- | --- |
| `200` | Seluruh 17 operasi | Respons berhasil |
| `404` | `/employees/{id}`, `/positions/{id}`, `/locations/{id}` | Model tidak ditemukan. Mengacu pada `components.responses.ModelNotFoundException`. |
| `429` | Seluruh 17 operasi | Jumlah permintaan melebihi pembatasan API. |

Kedua skema error mendokumentasikan sebuah object dengan properti wajib `message` bertipe string. Pesan aktual tergantung respons API.

```json
{
  "message": "<pesan kesalahan>"
}
```

### 8.8 Cara menggunakan dokumentasi interaktif

1. Buka [OpenAPI/Scramble](https://dev.rskm.id/master_v2/docs/api#/).
2. Pilih resource dan operasi GET yang dibutuhkan di daftar endpoint.
3. Gunakan `X-Client-Id` serta `X-Client-Secret` dari aplikasi yang berwenang pada autentikasi request.
4. Isi `id` untuk endpoint detail, descendants, atau holders. Gunakan parameter query sesuai kebutuhan dan guide.
5. Jalankan request melalui panel Try It dan periksa status HTTP serta isi JSON.

Contoh request GET daftar menggunakan `curl` dengan variabel lingkungan dan ID contoh:

```bash
curl --get 'https://dev.rskm.id/master_v2/api/v1/master-data/organizations' \
  --header "X-Client-Id: $MASTER_CLIENT_ID" \
  --header "X-Client-Secret: $MASTER_CLIENT_SECRET" \
  --data-urlencode 'asset_control_center=1'
```

Ganti path resource untuk mengambil endpoint detail, misalnya `/employees/123`, atau endpoint relasi seperti `/positions/123/holders`. Gunakan ID dari data yang berwenang diakses.

## 9. Catatan implementasi

- **Filter status.** Tabel guide menuliskan `active`, sedangkan beberapa contoh mengirim `status=active`. Konfirmasi parameter yang berlaku melalui dokumentasi interaktif atau pengujian resmi.
- **Tipe data.** Ekspor `document.json` mendefinisikan `data` sebagai string pada endpoint daftar, sementara contoh guide mengolahnya sebagai daftar. Periksa bentuk respons aktual sebelum menetapkan tipe data aplikasi.
- **Kelengkapan OpenAPI.** Parameter formal dan tipe item di dalam array belum mencakup seluruh filter dan struktur data yang dijelaskan guide. Gunakan kedua referensi serta respons aktual untuk memastikan kontrak integrasi.
- **Paginasi.** Sesuaikan `per_page` dengan aturan endpoint dan ambil halaman lanjutan jika memerlukan seluruh data.
- **Kredensial.** Simpan client secret serta kunci enkripsi pada konfigurasi server atau penyimpanan rahasia aplikasi.

Contoh di atas menggunakan Laravel dan variabel placeholder untuk kredensial. Endpoint data belum diuji menggunakan kredensial aplikasi.
