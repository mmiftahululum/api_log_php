# Dokumentasi API — Private Log API

Dokumentasi lengkap seluruh endpoint API pada project **Private Log API**.

- **Interactive Docs (Swagger UI):** `/apidocs.php`
- **OpenAPI Spec (JSON dinamis):** `/apidocs.php?spec=1`
- **OpenAPI Spec (YAML statis):** [`openapi.yaml`](openapi.yaml)

---

## Base URL

Sesuaikan dengan cara menjalankan server:

- **PHP built-in server:** `http://localhost:8000`
- **Apache / XAMPP / Laragon:** `http://localhost/private_logApi`
- **Produksi:** `https://domain-anda.com`

---

## Autentikasi

Semua endpoint log (`log.php`, `get_logs.php`, `get_api_list.php`) wajib menyertakan header berikut (nama header dikonfigurasi via `TOKEN_HEADER` di `.env`, default `mifpro-token`):

```http
mifpro-token: TOKEN_AKUN_ANDA
```

### Cara Mendapatkan Token
1. Buka `index.php` dan login menggunakan tombol **Sign in with Google**.
2. Akun otomatis dibuat pada tabel `accounts` beserta `api_token` unik (64 karakter hex).
3. Salin nilai `mifpro-token` dari header dashboard.

### Error Autentikasi (`401 Unauthorized`)

Header tidak dikirim / kosong:
```json
{
  "status": false,
  "message": "Header mifpro-token wajib dikirim"
}
```

Token tidak ditemukan di database:
```json
{
  "status": false,
  "message": "Token mifpro-token tidak valid"
}
```

---

## Daftar Endpoint

### 1. Simpan Log Baru

Mencatat payload request dan response API yang terikat ke `account_id` pemilik token.

- **Method:** `POST`
- **Path:** `/log.php`
- **Auth:** Wajib header `mifpro-token`
- **Content-Type:** `application/x-www-form-urlencoded` atau `multipart/form-data`

#### Body Parameters

| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `api_url` | `string` | **Ya** | Endpoint atau URL API yang dipanggil (tidak boleh kosong setelah `trim`) |
| `request` | `string` | Tidak | Payload body request (teks atau JSON string, default `""`) |
| `response` | `string` | Tidak | Payload body response (teks atau JSON string, default `""`) |

#### Contoh cURL

```bash
curl -X POST "http://localhost:8000/log.php" \
  -H "mifpro-token: TOKEN_AKUN_ANDA" \
  -d "api_url=https://api.domain.com/v1/orders" \
  -d 'request={"order_id":12345,"amount":50000}' \
  -d 'response={"status":"success","code":200}'
```

#### Contoh PHP (cURL)

```php
<?php
$payload = [
    'api_url'  => 'https://api.domain.com/v1/orders',
    'request'  => json_encode(['order_id' => 12345, 'amount' => 50000]),
    'response' => json_encode(['status' => 'success', 'code' => 200]),
];

$ch = curl_init('http://localhost:8000/log.php');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query($payload),
    CURLOPT_HTTPHEADER     => ['mifpro-token: TOKEN_AKUN_ANDA'],
]);

$result = curl_exec($ch);
curl_close($ch);
```

#### Contoh JavaScript (Fetch)

```javascript
const formData = new FormData();
formData.append('api_url', 'https://api.domain.com/v1/orders');
formData.append('request', JSON.stringify({ order_id: 12345, amount: 50000 }));
formData.append('response', JSON.stringify({ status: 'success', code: 200 }));

fetch('http://localhost:8000/log.php', {
  method: 'POST',
  headers: { 'mifpro-token': 'TOKEN_AKUN_ANDA' },
  body: formData
})
  .then(res => res.json())
  .then(data => console.log(data));
```

#### Response

- **`200 OK`**
  ```json
  {
    "status": true
  }
  ```
- **`400 Bad Request`**
  ```json
  {
    "status": false,
    "message": "Parameter api_url wajib diisi"
  }
  ```

---

### 2. Ambil Daftar Log Berfilter

Mengambil riwayat log milik akun dengan pagination, filter tanggal (zona waktu `Asia/Jakarta`), filter URL API, dan pencarian wildcard `LIKE`.

- **Method:** `GET`
- **Path:** `/get_logs.php`
- **Auth:** Wajib header `mifpro-token`

#### Query Parameters

| Parameter | Tipe | Default | Keterangan |
|---|---|---|---|
| `page` | `integer` | `1` | Nomor halaman (minimal `1`) |
| `limit` | `integer` | `10` | Jumlah item per halaman (minimal `1`) |
| `start_date` | `string` | `""` | Tanggal mulai format `YYYY-MM-DD` (`Asia/Jakarta`). Jika `end_date` kosong, memfilter seharian penuh (`00:00:00`–`23:59:59`). |
| `end_date` | `string` | `""` | Tanggal selesai format `YYYY-MM-DD` (`Asia/Jakarta`) |
| `api` | `string` | `""` | Filter `api_url` (otomatis `LIKE '%api%'`) |
| `request` | `string` | `""` | Filter `request_body` dengan pola SQL `LIKE` manual (contoh: `%12345%`, `{"id"%`) |
| `response` | `string` | `""` | Filter `response_body` dengan pola SQL `LIKE` manual (contoh: `%success%`) |
| `search` | `string` | `""` | Pencarian umum di `request_body` atau `response_body` (mendukung `%`, otomatis dibungkus `%...%` jika tanpa `%`) |

#### Contoh cURL

```bash
curl -X GET "http://localhost:8000/get_logs.php?page=1&limit=10&start_date=2026-10-01&end_date=2026-10-13&api=order&response=%25success%25" \
  -H "mifpro-token: TOKEN_AKUN_ANDA"
```

#### Response (`200 OK`)

```json
{
  "data": [
    {
      "id": "1",
      "api_url": "https://api.domain.com/v1/orders",
      "request_body": "{\"order_id\":12345,\"amount\":50000}",
      "response_body": "{\"status\":\"success\",\"code\":200}",
      "created_at": "2026-10-13 10:15:30"
    }
  ],
  "page": 1,
  "limit": 10,
  "total": 1,
  "total_page": 1
}
```

---

### 3. Autocomplete Daftar API URL

Mengambil maksimal 10 URL API unik (sudah di-`LOWER(TRIM(...))` dan diurutkan A–Z) milik akun yang cocok dengan kata kunci.

- **Method:** `GET`
- **Path:** `/get_api_list.php`
- **Auth:** Wajib header `mifpro-token`

#### Query Parameters

| Parameter | Tipe | Default | Keterangan |
|---|---|---|---|
| `q` | `string` | `""` | Kata kunci pencarian URL API (case-insensitive) |

#### Contoh cURL

```bash
curl -X GET "http://localhost:8000/get_api_list.php?q=order" \
  -H "mifpro-token: TOKEN_AKUN_ANDA"
```

#### Response (`200 OK`)

```json
[
  "https://api.domain.com/v1/orders",
  "https://api.domain.com/v1/orders/detail"
]
```

---

### 4. Autentikasi Google (Dashboard)

Endpoint internal yang dipanggil oleh halaman login dashboard (`index.php`) untuk memverifikasi Google ID Token JWT dan membuat sesi login PHP.

- **Method:** `POST`
- **Path:** `/auth_google.php`
- **Auth:** Tidak menggunakan `mifpro-token` (membuat session PHP)
- **Content-Type:** `application/x-www-form-urlencoded` atau `multipart/form-data`

#### Body Parameters

| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `credential` | `string` | **Ya** | ID Token JWT dari Google Identity Services |

#### Response

- **`200 OK`**
  ```json
  {
    "status": true,
    "redirect": "index.php"
  }
  ```
- **`400 Bad Request`:** `Credential Google tidak ditemukan` atau `Data akun Google tidak lengkap`
- **`401 Unauthorized`:** `Token Google tidak valid`, `Client ID tidak cocok`, atau `Email Google belum terverifikasi`
- **`405 Method Not Allowed`:** `Method tidak diizinkan`

---

## Ringkasan Kode Status HTTP

| HTTP Status | Contoh Pesan | Keterangan |
|---|---|---|
| `200` | `{"status": true}` / data JSON | Request berhasil |
| `400` | `Parameter api_url wajib diisi` | Parameter wajib kosong / tidak valid |
| `401` | `Header mifpro-token wajib dikirim` | Header token tidak disertakan |
| `401` | `Token mifpro-token tidak valid` | Token tidak terdaftar di tabel `accounts` |
| `405` | `Method tidak diizinkan` | Method HTTP tidak sesuai (pada `auth_google.php`) |
| `500` | `Database connection failed` | Koneksi atau query database gagal |
