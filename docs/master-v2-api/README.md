# Dokumentasi Offline API — Master-Data-v2

Dokumentasi ini disusun dari sumber resmi **Master-Data-v2** agar dapat dipelajari secara offline dari rumah tanpa terhubung ke jaringan lokal/ethernet kantor.

## Informasi Umum

| Properti | Nilai |
| --- | --- |
| **Judul API** | `Master-Data-v2` |
| **Versi Spec** | `0.0.1` |
| **OpenAPI** | `3.1.2` |
| **Base URL (RESTful V1)** | `https://dev.rskm.id/master_v2/api` |
| **Total Endpoint RESTful** | `17` endpoint (semuanya `GET` / read-only) |
| **Total Model / Resource** | `7` model (`EmployeePosition`, `Organization`, `Position`, `Employee`, `Level`, `Company`, `Location`) |
| **Sumber Guide** | `https://dev.rskm.id/master_v2/docs/api/guide` |
| **Sumber OpenAPI UI** | `https://dev.rskm.id/master_v2/docs/api#/` |
| **Sumber OpenAPI JSON** | `https://dev.rskm.id/master_v2/docs/api.json` |
| **Tanggal Snapshot** | `2026-12-23` |

> **Catatan Jaringan:** Server `https://dev.rskm.id` hanya dapat diakses dari jaringan lokal/ethernet kantor. Pemanggilan endpoint live (`curl`, Postman, atau tombol *Try It*) tidak akan berfungsi dari rumah kecuali menggunakan jaringan/akses resmi kantor.

## Isi Folder Dokumentasi

| File | Kegunaan |
| --- | --- |
| [README.md](./README.md) | Panduan lengkap berbahasa Indonesia (arsitektur hybrid, autentikasi, format response, tabel 17 endpoint, referensi 7 model, dan contoh kode). |
| [viewer.html](./viewer.html) | Salinan halaman interaktif OpenAPI (**Stoplight Elements**) yang sudah dibersihkan dari script devtools `dev.rskm.id`, sehingga bisa dibuka langsung di browser dari rumah. |
| [openapi.json](./openapi.json) | Spesifikasi mentah **OpenAPI 3.1.2** untuk di-import ke Postman, Insomnia, Bruno, atau generator client lainnya. |

### Cara Mempelajari dari Rumah

1. **Baca cepat / referensi kode:** buka `README.md` di editor Markdown atau preview VS Code.
2. **Eksplorasi tampilan OpenAPI interaktif:** buka `viewer.html` langsung di browser (memerlukan internet umum untuk memuat aset CDN `@stoplight/elements@8.4.2`, namun tidak melakukan request ke `dev.rskm.id`).
3. **Import ke API client:** import `openapi.json` ke Postman / Insomnia / Bruno untuk melihat struktur semua path, parameter, dan schema.

---

## Arsitektur Hybrid API

Master-Data-v2 menyediakan dua mode integrasi:

| Aspek | Internal SSO — Batch Encrypted (`GET /api/get_data`) | RESTful V1 — Resource API (`GET /api/v1/master-data/*`) |
| --- | --- | --- |
| **Pengguna** | Antar-aplikasi SSO internal (`sso-office`, `sso-asset`, `sso-surat`, `sso-auth`) melalui `ApiHelper::get_data($parameters)` | Integrasi baru/eksternal dengan standar RESTful, pagination, dan dokumentasi interaktif di `/docs/api` |
| **Pola Request** | Bisa mengambil 1 model maupun banyak model sekaligus dalam **1 HTTP request** | **1 endpoint = 1 resource** (read-only `GET`) dengan query filter & `per_page` |
| **Multi-Model** | Gabungkan beberapa objek di array `$parameters`; gunakan properti `label` jika memanggil model yang sama lebih dari 1 kali dalam satu batch | Gunakan `Http::pool()` di Laravel client untuk memanggil banyak resource secara paralel |
| **Autentikasi** | Middleware `client_crypt_check` (`SSO_CLIENT_ID`, `SSO_CLIENT_SECRET`, `APP_KEY_ENC`) | Seragam via `client_apps`: header `X-Client-Id` & `X-Client-Secret` (atau query `client_id` & `client_secret`) |

---

## Autentikasi RESTful V1

Sesuai `openapi.json` (`components.securitySchemes`), setiap request ke endpoint RESTful V1 menggunakan skema API key di header:

| Security Scheme | Lokasi | Nama Header | Alternatif Query Param (dari Guide) |
| --- | --- | --- | --- |
| `clientId` | `header` | `X-Client-Id` | `client_id` |
| `clientSecret` | `header` | `X-Client-Secret` | `client_secret` |

Contoh request dengan `curl`:

```bash
curl -X GET "https://dev.rskm.id/master_v2/api/v1/master-data/employees?per_page=10" \
  -H "Accept: application/json" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET"
```

> **Catatan:** Pada `openapi.json`, blok `security` dituliskan sebagai `[{"clientId": []}, {"clientSecret": []}]` (keduanya didefinisikan sebagai `apiKey` di header). Berdasarkan panduan resmi, kirimkan **keduanya** (`X-Client-Id` dan `X-Client-Secret`) bersamaan pada setiap request.

---

## Contoh Pengambilan Banyak Model Sekaligus (Multi-Model)

### Cara `ApiHelper::get_data()` (1 HTTP Request)

```php
$parameters = json_encode([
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

$data = ApiHelper::get_data($parameters);
$positions = $data->EmployeePosition ?? [];
$allOrgs   = $data->OrganizationAll ?? [];      // format: model + label
$myOrg     = $data->OrganizationDetail ?? null;
$levels    = $data->Level ?? [];
```

### Cara RESTful API (`Http::pool()` Paralel)

```php
$headers = [
    'X-Client-Id' => $clientId,
    'X-Client-Secret' => $clientSecret,
];

$responses = Http::pool(fn ($pool) => [
    $pool->as('employeePositions')->withHeaders($headers)->get('https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions', [
        'employee_id' => $employeeId,
        'status' => 'active',
        'per_page' => 100,
    ]),
    $pool->as('organizations')->withHeaders($headers)->get('https://dev.rskm.id/master_v2/api/v1/master-data/organizations', [
        'status' => 'active',
        'per_page' => 100,
    ]),
    $pool->as('levels')->withHeaders($headers)->get('https://dev.rskm.id/master_v2/api/v1/master-data/levels', [
        'status' => 'active',
        'per_page' => 100,
    ]),
]);

$positions = $responses['employeePositions']->json('data', []);
$allOrgs   = $responses['organizations']->json('data', []);
$levels    = $responses['levels']->json('data', []);
```

---

## Format Response & Error Handling

### 1. List / Paginated (`200 OK`)

Digunakan oleh 7 endpoint koleksi (`index`):

```json
{
  "success": true,
  "message": "Daftar data berhasil diambil.",
  "data": [],
  "meta": {
    "current_page": 1,
    "per_page": 100,
    "total": 250,
    "last_page": 3
  },
  "links": {
    "first": "https://dev.rskm.id/master_v2/api/v1/master-data/...?page=1",
    "last": "https://dev.rskm.id/master_v2/api/v1/master-data/...?page=3",
    "prev": null,
    "next": "https://dev.rskm.id/master_v2/api/v1/master-data/...?page=2"
  }
}
```

Properti wajib: `success`, `message`, `data`, `meta` (`current_page`, `per_page`, `total`, `last_page`), `links` (`first`, `last`, `prev`, `next`).

> **Catatan Spec Scramble:** Pada `openapi.json` mentah hasil generate otomatis Scramble, tipe `data` untuk endpoint list tercatat sebagai `"type": "string"`. Secara aktual/runtime (sesuai panduan resmi `$response->json('data', [])`), `data` berisi array record.

### 2. Detail / Sub-Resource (`200 OK`)

Digunakan oleh endpoint `show` dan `descendants`:

```json
{
  "success": true,
  "message": "OK",
  "data": []
}
```

Properti wajib: `success`, `message` (konstanta `"OK"`), `data`.

Khusus untuk endpoint **`GET /v1/master-data/positions/{id}/holders`**, `data` berupa object dengan dua array wajib (`active` dan `history`):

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

### 3. Error `404 Not Found` (`ModelNotFoundException`)

Dideklarasikan pada `openapi.json` untuk endpoint berikut:
- `GET /v1/master-data/employees/{id}`
- `GET /v1/master-data/positions/{id}`
- `GET /v1/master-data/locations/{id}`

Schema response:

```json
{
  "message": "Error overview."
}
```

### 4. Error `429 Too Many Requests`

Dideklarasikan pada **semua 17 endpoint**:

```json
{
  "message": "Error overview."
}
```

---

## Ringkasan Semua 17 Endpoint RESTful V1

Base URL: `https://dev.rskm.id/master_v2/api`

| No | Method | Endpoint | Tag | Operation ID | Parameters (OpenAPI) | Status Codes |
| ---: | --- | --- | --- | --- | --- | --- |
| 1 | `GET` | `/v1/master-data/employee-positions` | `Master Data - Employee Positions`, `EmployeePositionApi` | `v1.master_data.employee-positions.index` | - *(lihat bagian model untuk query filter)* | `200`, `429` |
| 2 | `GET` | `/v1/master-data/employee-positions/{id}` | `Master Data - Employee Positions`, `EmployeePositionApi` | `v1.master_data.employee-positions.show` | `id` (path, required, `integer`) | `200`, `429` |
| 3 | `GET` | `/v1/master-data/employees` | `Master Data - Employees`, `EmployeeApi` | `v1.master_data.employees.index` | - *(lihat bagian model untuk query filter)* | `200`, `429` |
| 4 | `GET` | `/v1/master-data/employees/{id}` | `Master Data - Employees`, `EmployeeApi` | `v1.master_data.employees.show` | `id` (path, required, `integer`) | `200`, `404`, `429` |
| 5 | `GET` | `/v1/master-data/levels` | `Master Data - Levels`, `LevelApi` | `v1.master_data.levels.index` | - *(lihat bagian model untuk query filter)* | `200`, `429` |
| 6 | `GET` | `/v1/master-data/levels/{id}` | `Master Data - Levels`, `LevelApi` | `v1.master_data.levels.show` | `id` (path, required, `integer`) | `200`, `429` |
| 7 | `GET` | `/v1/master-data/organizations` | `Master Data - Organizations`, `OrganizationApi` | `v1.master_data.organizations.index` | `asset_control_center` (query, opt, `string`), `ticket_control_center` (query, opt, `string`) | `200`, `429` |
| 8 | `GET` | `/v1/master-data/organizations/{id}` | `Master Data - Organizations`, `OrganizationApi` | `v1.master_data.organizations.show` | `id` (path, required, `integer`) | `200`, `429` |
| 9 | `GET` | `/v1/master-data/organizations/{id}/descendants` | `Master Data - Organizations`, `OrganizationApi` | `v1.master_data.organizations.descendants` | `id` (path, required, `integer`) | `200`, `429` |
| 10 | `GET` | `/v1/master-data/positions` | `Master Data - Positions`, `PositionApi` | `v1.master_data.positions.index` | - *(lihat bagian model untuk query filter)* | `200`, `429` |
| 11 | `GET` | `/v1/master-data/positions/{id}` | `Master Data - Positions`, `PositionApi` | `v1.master_data.positions.show` | `id` (path, required, `integer`) | `200`, `404`, `429` |
| 12 | `GET` | `/v1/master-data/positions/{id}/descendants` | `Master Data - Positions`, `PositionApi` | `v1.master_data.positions.descendants` | `id` (path, required, `integer`) | `200`, `429` |
| 13 | `GET` | `/v1/master-data/positions/{id}/holders` | `Master Data - Positions`, `PositionApi` | `v1.master_data.positions.holders` | `id` (path, required, `integer`) | `200`, `429` |
| 14 | `GET` | `/v1/master-data/companies` | `Reference Data - Companies`, `CompanyApi` | `v1.master_data.companies.index` | - *(lihat bagian model untuk query filter)* | `200`, `429` |
| 15 | `GET` | `/v1/master-data/companies/{id}` | `Reference Data - Companies`, `CompanyApi` | `v1.master_data.companies.show` | `id` (path, required, `integer`) | `200`, `429` |
| 16 | `GET` | `/v1/master-data/locations` | `Reference Data - Locations`, `LocationApi` | `v1.master_data.locations.index` | - *(lihat bagian model untuk query filter)* | `200`, `429` |
| 17 | `GET` | `/v1/master-data/locations/{id}` | `Reference Data - Locations`, `LocationApi` | `v1.master_data.locations.show` | `id` (path, required, `integer`) | `200`, `404`, `429` |

---

## Referensi Lengkap per Model

### 1. `EmployeePosition` (Riwayat & Jabatan Aktif Pegawai)

**Endpoint RESTful tersedia:**
- `GET /v1/master-data/employee-positions` (`200`, `429`) — daftar terpaginasi
- `GET /v1/master-data/employee-positions/{id}` (`200`, `429`) — path param `id` (`integer`, required)

**Parameter `ApiController` (`/api/get_data`):**

| Key | Keterangan |
| --- | --- |
| `search_by` / `search_value` | Filter 1 kolom (contoh: `employee_id`, `position_id`, `organization_id`) |
| `search_by_array` | Filter beberapa kolom sekaligus (associative array) |
| `where_in_by` + `value_get_lower` | Ambil turunan hierarchy `organization_id` atau `position_id` (+ `max_level_down`) |
| `method` | `get` (array) atau `find` (1 baris) |

**Query Param RESTful (`/api/v1/master-data/employee-positions`):**

| Query Param | Keterangan |
| --- | --- |
| `employee_id`, `position_id`, `organization_id` | Filter integer exact match |
| `include_descendants`, `max_level_down` | Filter hierarchy ke bawah (boolean / int) |
| `include` | Eager load relasi: `employee,position,organization` |
| `active`, `sort_by`, `sort_dir`, `per_page` | Filter status, urutkan, dan pagination *(lihat catatan `active` vs `status` di bawah)* |

**Contoh `ApiHelper::get_data()`:**

```php
$parameters = json_encode([
    [
        'model' => 'EmployeePosition',
        'method' => 'get',
        'parameter' => [
            'search_by' => 'employee_id',
            'search_value' => $employeeId,
        ],
    ],
]);

$data = ApiHelper::get_data($parameters);
$employeePositions = $data->EmployeePosition ?? [];
```

**Contoh RESTful API (Laravel `Http`):**

```php
$response = Http::withHeaders([
    'X-Client-Id' => $clientId,
    'X-Client-Secret' => $clientSecret,
])->get('https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions', [
    'employee_id' => $employeeId,
    'include' => 'position,organization',
    'status' => 'active',
    'per_page' => 100,
]);

$employeePositions = $response->json('data', []);
```

**Contoh `curl`:**

```bash
curl -G "https://dev.rskm.id/master_v2/api/v1/master-data/employee-positions" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET" \
  --data-urlencode "employee_id=123" \
  --data-urlencode "include=position,organization" \
  --data-urlencode "status=active" \
  --data-urlencode "per_page=100"
```

---

### 2. `Organization` (Unit / Bagian / Departemen)

**Endpoint RESTful tersedia:**
- `GET /v1/master-data/organizations` (`200`, `429`) — daftar terpaginasi
- `GET /v1/master-data/organizations/{id}` (`200`, `429`) — path param `id` (`integer`, required)
- `GET /v1/master-data/organizations/{id}/descendants` (`200`, `429`) — ambil seluruh unit bawahan dari `id` tertentu (`id`: `integer`, required)

**Parameter `ApiController` (`/api/get_data`):**

| Key | Keterangan |
| --- | --- |
| `search_by` / `search_value` | Filter exact (contoh: `id`, `code`, `parent_id`) |
| `asset_control_center` | `true` -> hanya unit pengendali aset |
| `ticket_control_center` | `true` -> hanya unit pengendali tiket |
| `method` | `get` atau `find` |

**Query Param RESTful (`/api/v1/master-data/organizations`):**

| Query Param | Sumber | Keterangan |
| --- | --- | --- |
| `search`, `code` | Guide | Pencarian kode/nama/cost_center atau exact code |
| `asset_control_center`, `ticket_control_center` | Guide & OpenAPI (`string`, optional) | Filter boolean (`1`/`0`) |
| `active`, `sort_by`, `sort_dir`, `per_page` | Guide | Filter status dan pagination *(lihat catatan `active` vs `status` di bawah)* |
| `GET /organizations/{id}/descendants` | Guide & OpenAPI | Ambil seluruh unit bawahan dari `id` tertentu |

**Contoh `ApiHelper::get_data()`:**

```php
$parameters = json_encode([
    [
        'model' => 'Organization',
        'method' => 'get',
        'parameter' => [
            'asset_control_center' => true,
        ],
    ],
]);

$data = ApiHelper::get_data($parameters);
$organizations = $data->Organization ?? [];
```

**Contoh RESTful API (Laravel `Http`):**

```php
$response = Http::withHeaders([
    'X-Client-Id' => $clientId,
    'X-Client-Secret' => $clientSecret,
])->get('https://dev.rskm.id/master_v2/api/v1/master-data/organizations', [
    'asset_control_center' => 1,
    'status' => 'active',
    'per_page' => 100,
]);

$organizations = $response->json('data', []);
```

**Contoh `curl`:**

```bash
curl -G "https://dev.rskm.id/master_v2/api/v1/master-data/organizations" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET" \
  --data-urlencode "asset_control_center=1" \
  --data-urlencode "status=active" \
  --data-urlencode "per_page=100"

# Ambil unit bawahan (descendants)
curl "https://dev.rskm.id/master_v2/api/v1/master-data/organizations/10/descendants" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET"
```

---

### 3. `Position` (Jabatan)

**Endpoint RESTful tersedia:**
- `GET /v1/master-data/positions` (`200`, `429`) — daftar terpaginasi
- `GET /v1/master-data/positions/{id}` (`200`, `404`, `429`) — path param `id` (`integer`, required)
- `GET /v1/master-data/positions/{id}/descendants` (`200`, `429`) — ambil jabatan bawahan (`id`: `integer`, required)
- `GET /v1/master-data/positions/{id}/holders` (`200`, `429`) — ambil pejabat aktif & riwayat jabatan (`data: { active: [], history: [] }`)

**Parameter `ApiController` (`/api/get_data`):**

| Key | Keterangan |
| --- | --- |
| `search_by` / `search_value` | Filter exact (contoh: `id`, `organization_id`, `level_id`) |
| `search_by_array` | Filter multi-kolom |
| `where_in_by` / `where_not_in_by` + `value_get_lower` | Filter hierarchy `organization_id` ke bawah |
| `method` | `get` atau `find` (otomatis eager-load `level`) |

**Query Param RESTful (`/api/v1/master-data/positions`):**

| Query Param / Sub-endpoint | Keterangan |
| --- | --- |
| `organization_id`, `include_descendants` | Filter unit kerja (+ bawahan jika `include_descendants=1`) |
| `level_id`, `search` | Filter level jabatan atau pencarian teks |
| `GET /positions/{id}/descendants` | Ambil jabatan bawahan |
| `GET /positions/{id}/holders` | Ambil pejabat aktif (`data.active`) & riwayat jabatan (`data.history`) |

**Contoh `ApiHelper::get_data()`:**

```php
$parameters = json_encode([
    [
        'model' => 'Position',
        'method' => 'get',
        'parameter' => [
            'where_in_by' => 'organization_id',
            'value_get_lower' => $organizationId,
        ],
    ],
]);

$data = ApiHelper::get_data($parameters);
$positions = $data->Position ?? [];
```

**Contoh RESTful API (Laravel `Http`):**

```php
$response = Http::withHeaders([
    'X-Client-Id' => $clientId,
    'X-Client-Secret' => $clientSecret,
])->get('https://dev.rskm.id/master_v2/api/v1/master-data/positions', [
    'organization_id' => $organizationId,
    'include_descendants' => 1,
    'status' => 'active',
    'per_page' => 100,
]);

$positions = $response->json('data', []);
```

**Contoh `curl`:**

```bash
curl -G "https://dev.rskm.id/master_v2/api/v1/master-data/positions" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET" \
  --data-urlencode "organization_id=10" \
  --data-urlencode "include_descendants=1" \
  --data-urlencode "status=active" \
  --data-urlencode "per_page=100"

# Ambil pejabat aktif & riwayat
curl "https://dev.rskm.id/master_v2/api/v1/master-data/positions/25/holders" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET"
```

---

### 4. `Employee` (Data Pegawai)

**Endpoint RESTful tersedia:**
- `GET /v1/master-data/employees` (`200`, `429`) — daftar terpaginasi
- `GET /v1/master-data/employees/{id}` (`200`, `404`, `429`) — detail 1 pegawai (`id`: `integer`, required)

**Parameter `ApiController` (`/api/get_data`):**

| Key | Keterangan |
| --- | --- |
| `search_by` / `search_value` | Filter exact (contoh: `id`, `code`, `username`, `email`) |
| `method` | `get` atau `find` |

**Query Param RESTful (`/api/v1/master-data/employees`):**

| Query Param / Endpoint | Keterangan |
| --- | --- |
| `search`, `code`, `username` | Cari kode/username pegawai |
| `active`, `sort_by`, `sort_dir`, `per_page` | Filter status dan pagination |
| `GET /employees/{id}` | Detail 1 pegawai |

**Contoh `ApiHelper::get_data()`:**

```php
$parameters = json_encode([
    [
        'model' => 'Employee',
        'method' => 'find',
        'parameter' => [
            'search_by' => 'id',
            'search_value' => $employeeId,
        ],
    ],
]);

$data = ApiHelper::get_data($parameters);
$employee = $data->Employee ?? null;
```

**Contoh RESTful API (Laravel `Http`):**

```php
$response = Http::withHeaders([
    'X-Client-Id' => $clientId,
    'X-Client-Secret' => $clientSecret,
])->get("https://dev.rskm.id/master_v2/api/v1/master-data/employees/{$employeeId}");
$employee = $response->json('data');
```

**Contoh `curl`:**

```bash
curl "https://dev.rskm.id/master_v2/api/v1/master-data/employees/123" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET"
```

---

### 5. `Level` (Tingkatan Jabatan)

**Endpoint RESTful tersedia:**
- `GET /v1/master-data/levels` (`200`, `429`) — daftar terpaginasi
- `GET /v1/master-data/levels/{id}` (`200`, `429`) — detail 1 level (`id`: `integer`, required)

**Parameter `ApiController` (`/api/get_data`):**

| Key | Keterangan |
| --- | --- |
| `id` | Opsional: filter `id` tertentu (urut `sort` asc) |
| `method` | `get` atau `find` |

**Query Param RESTful (`/api/v1/master-data/levels`):**

| Query Param / Endpoint | Keterangan |
| --- | --- |
| `search`, `active`, `sort_by`, `sort_dir`, `per_page` | Filter pencarian, status, dan pagination *(lihat catatan `active` vs `status` di bawah)* |
| `GET /levels/{id}` | Detail 1 level |

**Contoh `ApiHelper::get_data()`:**

```php
$parameters = json_encode([
    [
        'model' => 'Level',
        'method' => 'get',
        'parameter' => [],
    ],
]);

$data = ApiHelper::get_data($parameters);
$levels = $data->Level ?? [];
```

**Contoh RESTful API (Laravel `Http`):**

```php
$response = Http::withHeaders([
    'X-Client-Id' => $clientId,
    'X-Client-Secret' => $clientSecret,
])->get('https://dev.rskm.id/master_v2/api/v1/master-data/levels', [
    'status' => 'active',
    'per_page' => 100,
]);

$levels = $response->json('data', []);
```

**Contoh `curl`:**

```bash
curl -G "https://dev.rskm.id/master_v2/api/v1/master-data/levels" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET" \
  --data-urlencode "status=active" \
  --data-urlencode "per_page=100"
```

---

### 6. `Company` (Vendor / Customer / Perusahaan)

**Endpoint RESTful tersedia:**
- `GET /v1/master-data/companies` (`200`, `429`) — daftar terpaginasi
- `GET /v1/master-data/companies/{id}` (`200`, `429`) — detail 1 perusahaan (`id`: `integer`, required)

**Parameter `ApiController` (`/api/get_data`):**

| Key | Keterangan |
| --- | --- |
| `search_by` / `search_value` | Filter exact (contoh: `id`, `code`) |
| `is_supplier` / `is_customer` | `true` -> filter vendor atau customer |
| `method` | `get` atau `find` |

**Query Param RESTful (`/api/v1/master-data/companies`):**

| Query Param | Keterangan |
| --- | --- |
| `search`, `code` | Cari kode/nama/NPWP atau exact code |
| `is_supplier`, `is_customer` | Filter boolean (`1`/`0`) |
| `active`, `sort_by`, `sort_dir`, `per_page` | Filter status dan pagination *(lihat catatan `active` vs `status` di bawah)* |

**Contoh `ApiHelper::get_data()`:**

```php
$parameters = json_encode([
    [
        'model' => 'Company',
        'method' => 'get',
        'parameter' => [
            'is_supplier' => true,
        ],
    ],
]);

$data = ApiHelper::get_data($parameters);
$suppliers = $data->Company ?? [];
```

**Contoh RESTful API (Laravel `Http`):**

```php
$response = Http::withHeaders([
    'X-Client-Id' => $clientId,
    'X-Client-Secret' => $clientSecret,
])->get('https://dev.rskm.id/master_v2/api/v1/master-data/companies', [
    'is_supplier' => 1,
    'status' => 'active',
    'per_page' => 100,
]);

$suppliers = $response->json('data', []);
```

**Contoh `curl`:**

```bash
curl -G "https://dev.rskm.id/master_v2/api/v1/master-data/companies" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET" \
  --data-urlencode "is_supplier=1" \
  --data-urlencode "status=active" \
  --data-urlencode "per_page=100"
```

---

### 7. `Location` (Lokasi / Ruangan)

**Endpoint RESTful tersedia:**
- `GET /v1/master-data/locations` (`200`, `429`) — daftar terpaginasi
- `GET /v1/master-data/locations/{id}` (`200`, `404`, `429`) — detail 1 lokasi (`id`: `integer`, required)

**Parameter `ApiController` (`/api/get_data`):**

| Key | Keterangan |
| --- | --- |
| `search_by` / `search_value` | Filter exact (contoh: `id`, `code`, `organization_id`) |
| `method` | `get` atau `find` |

**Query Param RESTful (`/api/v1/master-data/locations`):**

| Query Param | Keterangan |
| --- | --- |
| `search`, `code` | Cari kode/nama atau exact code |
| `organization_id`, `parent_id`, `location_kind_id` | Filter integer exact match |
| `active`, `sort_by`, `sort_dir`, `per_page` | Filter status dan pagination *(lihat catatan `active` vs `status` di bawah)* |

**Contoh `ApiHelper::get_data()`:**

```php
$parameters = json_encode([
    [
        'model' => 'Location',
        'method' => 'get',
        'parameter' => [
            'search_by' => 'organization_id',
            'search_value' => $organizationId,
        ],
    ],
]);

$data = ApiHelper::get_data($parameters);
$locations = $data->Location ?? [];
```

**Contoh RESTful API (Laravel `Http`):**

```php
$response = Http::withHeaders([
    'X-Client-Id' => $clientId,
    'X-Client-Secret' => $clientSecret,
])->get('https://dev.rskm.id/master_v2/api/v1/master-data/locations', [
    'organization_id' => $organizationId,
    'status' => 'active',
    'per_page' => 100,
]);

$locations = $response->json('data', []);
```

**Contoh `curl`:**

```bash
curl -G "https://dev.rskm.id/master_v2/api/v1/master-data/locations" \
  -H "X-Client-Id: YOUR_CLIENT_ID" \
  -H "X-Client-Secret: YOUR_CLIENT_SECRET" \
  --data-urlencode "organization_id=10" \
  --data-urlencode "status=active" \
  --data-urlencode "per_page=100"
```

---

## Catatan Penting / Hal yang Perlu Diperhatikan

1. **Perbedaan nama parameter `active` vs `status` pada panduan resmi:**
   - Di dalam **tabel query param** `/docs/api/guide` (untuk `EmployeePosition`, `Organization`, `Employee`, `Level`, `Company`, `Location`), parameter filter status tertulis sebagai `active`.
   - Di dalam **contoh kode Laravel** `/docs/api/guide`, parameter yang dikirim justru `'status' => 'active'`.
   - Saat nanti menguji langsung dari jaringan kantor, pastikan mengecek parameter mana (`active` atau `status`) yang benar-benar diterapkan oleh controller server.
2. **Query parameter belum lengkap di `openapi.json`:**
   - Hanya `GET /v1/master-data/organizations` yang mendeklarasikan query param (`asset_control_center` dan `ticket_control_center`) secara eksplisit di `openapi.json`. Query param lain seperti `search`, `code`, `per_page`, `sort_by`, `sort_dir`, `include`, `organization_id`, dll. berasal dari panduan `/docs/api/guide` (tidak terdeteksi otomatis oleh Scramble).
3. **Bentuk field `data` di `openapi.json`:**
   - Endpoint `index` (list) tercatat memiliki `"data": { "type": "string" }` di OpenAPI JSON hasil Scramble, namun pada runtime seharusnya berupa array item.
   - Endpoint `show` dan `descendants` tercatat `"data": { "type": "array", "items": {} }`. Pastikan juga memverifikasi bentuk aktual (`object` vs `array`) saat uji coba endpoint detail (`/{id}`) dari kantor.
   - Endpoint `positions/{id}/holders` secara eksplisit mendefinisikan `data` sebagai object `{ "active": [], "history": [] }`.
4. **Deklarasi status `404` tidak seragam:**
   - Di `openapi.json`, hanya `employees/{id}`, `positions/{id}`, dan `locations/{id}` yang mencantumkan response `404` (`ModelNotFoundException`). Namun saat integrasi client, tetap tangani kemungkinan `404` / `401` / `403` / `429` secara defensif.
5. **Tidak ada schema field per model di OpenAPI:**
   - `components.schemas` pada `openapi.json` kosong (`0` schema), sehingga struktur kolom detail setiap model (seperti nama field `id`, `code`, `name`, dll.) perlu diambil dari contoh response live ketika terhubung ke jaringan kantor.
