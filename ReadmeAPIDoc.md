# SumutGO Tour Guides — Dokumentasi Lengkap RESTful API

Dokumentasi resmi dan menyeluruh untuk **SumutGO Tour Guides API** berbasis **CodeIgniter 4.7 (PHP 8.2+)** dan **PostgreSQL 17 (Supabase)**.

- **Base URL (Lokal)**: `http://localhost:8080`
- **Prefix API Utama**: `/api/v1`
- **Prefix Legacy API**: `/api` (kompatibilitas mundur)
- **Format Data**: `application/json` (mendukung juga `x-www-form-urlencoded` / form-data pada `POST`/`PUT`/`PATCH`)
- **Koleksi Postman**: [`docs/postman_collection_v1.json`](docs/postman_collection_v1.json)

---

## Daftar Isi

1. [Standar Format Respons & Error](#1-standar-format-respons--error)
2. [Autentikasi, RBAC, & Keamanan](#2-autentikasi-rbac--keamanan)
3. [Rate Limiting & Konkurensi (ACID)](#3-rate-limiting--konkurensi-acid)
4. [Endpoint API v1 — Authentication (`/api/v1/auth`)](#4-endpoint-api-v1--authentication-apiv1auth)
5. [Endpoint API v1 — Master Data (`/api/v1/master`)](#5-endpoint-api-v1--master-data-apiv1master)
6. [Endpoint API v1 — Tour Guides (`/api/v1/guides`)](#6-endpoint-api-v1--tour-guides-apiv1guides)
7. [Endpoint API v1 — Bookings (`/api/v1/bookings`)](#7-endpoint-api-v1--bookings-apiv1bookings)
8. [Endpoint API v1 — Booking Contacts (`/api/v1/booking-contacts`)](#8-endpoint-api-v1--booking-contacts-apiv1booking-contacts)
9. [Endpoint API v1 — Users (`/api/v1/users`)](#9-endpoint-api-v1--users-apiv1users)
10. [Endpoint API v1 — Reviews (`/api/v1/reviews`)](#10-endpoint-api-v1--reviews-apiv1reviews)
11. [Endpoint API v1 — Analytics & Audit Logs](#11-endpoint-api-v1--analytics--audit-logs)
12. [Endpoint API v1 — Transport Proxy (`/api/v1/transport`)](#12-endpoint-api-v1--transport-proxy-apiv1transport)
13. [Endpoint API v1 — Hotel Proxy (`/api/v1/hotel`)](#13-endpoint-api-v1--hotel-proxy-apiv1hotel)
14. [Endpoint API v1 — Kuliner Proxy (`/api/v1/kuliner`)](#14-endpoint-api-v1--kuliner-proxy-apiv1kuliner)
15. [Endpoint Legacy API (`/api/tour-guides`)](#15-endpoint-legacy-api-apitour-guides)
16. [Verifikasi & Pengujian API via CLI](#16-verifikasi--pengujian-api-via-cli)

---

## 1. Standar Format Respons & Error

Seluruh endpoint `/api/v1/...` menggunakan amplop JSON seragam dari `App\Traits\ApiResponseTrait`:

### Respons Sukses
```json
{
  "status": "success",
  "message": "Pesan ringkas hasil operasi.",
  "data": {},
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total_items": 150,
    "total_pages": 10
  }
}
```
> Field `meta` hanya disertakan pada endpoint yang menggunakan pagination (atau respons proxy tertentu).

### Respons Error
```json
{
  "status": "error",
  "message": "Pesan error yang aman untuk client.",
  "data": null,
  "errors": {
    "field_name": "Detail validasi per field (opsional)."
  }
}
```
> Field `errors` hanya disertakan jika terdapat detail error per field atau metadata error tambahan.

### Tabel Kode Status HTTP & Pemetaan Error PostgreSQL (`PgErrorMapper`)

| HTTP Status | Penyebab Umum / SQLSTATE PostgreSQL |
| :--- | :--- |
| `200 OK` | Permintaan berhasil diproses. |
| `201 Created` | Resource baru berhasil dibuat (`register`, `create`, `bookings`, `reviews`, `booking-contacts`). |
| `400 Bad Request` | Permintaan tidak valid secara umum. |
| `401 Unauthorized` | Header `Authorization: Bearer <token>` tidak ada, format salah, token kedaluwarsa/tidak valid, atau kredensial login salah. |
| `403 Forbidden` | Role pengguna tidak diizinkan (`RoleFilter`), akun dinonaktifkan, atau pengguna mencoba mengakses/mengubah resource milik pengguna lain. |
| `404 Not Found` | Resource / ID / kode tidak ditemukan, atau nama resource master tidak valid. |
| `409 Conflict` | **Double-booking** (`23P01` / `ex_bookings_guide_no_overlap`), **Optimistic Locking Conflict** (`40001` / `OPTIMISTIC_LOCK_CONFLICT`), **Unique Violation** (`23505`: email, nomor HP, kode guide, agency, atau ulasan ganda), atau **Foreign Key / Restrict Violation** (`23503`). |
| `422 Unprocessable Entity` | Validasi input gagal (`validateData`), nomor HP tidak valid (`PhoneNormalizer`), parameter tipe salah (`22P02`), pelanggaran `NOT NULL` (`23502`), pelanggaran `CHECK` constraint (`23514`), atau pengecualian aturan bisnis dari Trigger/Stored Function (`P0001`–`P0007`). |
| `429 Too Many Requests` | Melebihi batas `ApiRateLimitFilter` (header `Retry-After` disertakan dalam detik). |
| `502 Bad Gateway` | Layanan eksternal Transport API gagal merespons / error upstream pada endpoint proxy `/api/v1/transport/*`. |

---

## 2. Autentikasi, RBAC, & Keamanan

### Mekanisme JWT (`JwtService`)
- **Seluruh endpoint API (baik `/api/v1/...` maupun `/api/...`) wajib login JWT (`jwt`)**, kecuali `POST /api/v1/auth/register` dan `POST /api/v1/auth/login`.
- Algoritma: **HS256** (`JWT_SECRET` dari `.env`, default TTL `86400` detik / 24 jam via `JWT_TTL`).
- Header wajib untuk endpoint terproteksi:
  ```http
  Authorization: Bearer <jwt_token>
  ```
- Isi payload JWT:
  ```json
  {
    "sub": 1,
    "email": "admin@sumutgo.id",
    "full_name": "Administrator SumutGO",
    "role": "admin",
    "iat": 1700000000,
    "exp": 1700086400
  }
  ```

### Role & Hak Akses (RBAC)
Aplikasi menggunakan 3 role aplikasi yang dipetakan ke role PostgreSQL (*Least Privilege* via `SET LOCAL ROLE` + Row Level Security di seluruh tabel):

| Role Aplikasi | Role PostgreSQL | Hak Akses Utama |
| :--- | :--- | :--- |
| `wisatawan` | `role_sumutgo_mobile` | Registrasi publik otomatis mendapat role ini. Bisa membuat & membatalkan booking miliknya, mengirim `booking-contacts`, dan memberi `reviews` untuk booking berstatus `completed`. |
| `guide` | `role_sumutgo_mobile` | Melihat & mengelola status booking yang ditujukan ke profil pemandu miliknya, serta mengirim `booking-contacts` terkait. |
| `admin` | `role_sumutgo_admin` | Akses penuh: CRUD Master Data, CRUD Pemandu, manajemen seluruh Booking & Contact Confirmation, verifikasi User, melihat `audit-logs`, serta CRUD Master Transportasi Eksternal. |

### Akun Demo Seed (`02_seed_data.sql`)
Password default seluruh akun seed lokal: `Password123!`
- **Admin**: `admin@sumutgo.id`
- **Wisatawan**: `budi@wisatawan.id`, `siti@wisatawan.id`
- **Guide**: `horas@guide.id`, `kelvin@guide.id`

---

## 3. Rate Limiting & Konkurensi (ACID)

### Rate Limiting (`ApiRateLimitFilter`)
Diterapkan per kombinasi IP client dan path URI:
- `/api/v1/auth/register` & `/api/v1/auth/login`: **15 request / 60 detik**
- `/api/v1/transport/transports`, `/lokasi`, `/tarif`: **90 request / 60 detik**
- `/api/v1/transport/rekomendasi-wisata`, `/master/{resource}`: **60 request / 60 detik**
- Jika terlampaui: HTTP `429` dengan header `Retry-After`.

### Pengendalian Konkurensi
1. **Optimistic Locking (`version`)**:
   - Berlaku pada `PUT /api/v1/guides/{id}` dan `PATCH /api/v1/bookings/{id}/status`.
   - Client wajib mengirim field `version` sesuai nilai terbaru. Jika data sudah diubah request lain, server mengembalikan `409 Conflict`.
2. **Anti Double-Booking (GiST Exclusion Constraint)**:
   - Constraint `ex_bookings_guide_no_overlap` di PostgreSQL menolak rentang tanggal (`start_date` s.d. `end_date`) yang tumpang tindih untuk `guide_id` yang sama pada booking selain `cancelled`. Jika bentrok, server mengembalikan `409 Conflict`.

---

## 4. Endpoint API v1 — Authentication (`/api/v1/auth`)

### 4.1. Daftar Akun Wisatawan Baru
- **Endpoint**: `POST /api/v1/auth/register`
- **Autentikasi**: Publik
- **Rate Limit**: 15 req / 60 detik

**Request Body (JSON)**:
| Field | Tipe | Wajib | Validasi |
| :--- | :--- | :--- | :--- |
| `full_name` | string | Ya | `min_length[2]`, `max_length[100]` |
| `email` | string | Ya | `valid_email`, `max_length[100]`, unik |
| `phone_number` | string | Ya | `min_length[8]`, `max_length[25]`, format HP valid (dinormalisasi ke `62...`) |
| `password` | string | Ya | `min_length[8]` |
| `password_confirmation` | string | Tidak | Jika dikirim, harus sama dengan `password` |

> Catatan: Role dipaksa menjadi `wisatawan` di server (input `role` dari publik diabaikan).

**Contoh Request**:
```bash
curl -X POST http://localhost:8080/api/v1/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "full_name": "Andi Pratama",
    "email": "andi@example.com",
    "phone_number": "081234567890",
    "password": "Password123!",
    "password_confirmation": "Password123!"
  }'
```

**Respons Sukses (`201 Created`)**:
```json
{
  "status": "success",
  "message": "Pendaftaran akun wisatawan berhasil.",
  "data": {
    "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
    "user": {
      "user_id": 10,
      "full_name": "Andi Pratama",
      "email": "andi@example.com",
      "phone_number": "6281234567890",
      "role": "wisatawan",
      "is_active": true,
      "is_verified": false,
      "created_at": "2026-12-01T14:00:00+00:00",
      "updated_at": "2026-12-01T14:00:00+00:00"
    }
  }
}
```
**Kemungkinan Error**: `422` (validasi gagal / format HP salah), `409` (email sudah terdaftar).

---

### 4.2. Login Pengguna
- **Endpoint**: `POST /api/v1/auth/login`
- **Autentikasi**: Publik
- **Rate Limit**: 15 req / 60 detik

**Request Body (JSON)**:
| Field | Tipe | Wajib | Validasi |
| :--- | :--- | :--- | :--- |
| `email` | string | Ya | `valid_email` |
| `password` | string | Ya | `required` |

**Contoh Request**:
```bash
curl -X POST http://localhost:8080/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email": "budi@wisatawan.id", "password": "Password123!"}'
```

**Respons Sukses (`200 OK`)**:
```json
{
  "status": "success",
  "message": "Login berhasil.",
  "data": {
    "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
    "user": {
      "user_id": 2,
      "full_name": "Budi Santoso",
      "email": "budi@wisatawan.id",
      "phone_number": "6281211112222",
      "role": "wisatawan",
      "is_active": true,
      "is_verified": true
    }
  }
}
```
**Kemungkinan Error**: `422` (format email/password tidak valid), `401` (kredensial salah atau akun tidak aktif).

---

### 4.3. Profil Pengguna Aktif
- **Endpoint**: `GET /api/v1/auth/me`
- **Autentikasi**: Wajib JWT (`jwt`)

**Respons Sukses (`200 OK`)**: Mengembalikan object `user` (tanpa `password_hash`).
**Kemungkinan Error**: `401` (token tidak valid), `403` (akun dinonaktifkan), `404` (user tidak ditemukan).

---

### 4.4. Logout
- **Endpoint**: `POST /api/v1/auth/logout`
- **Autentikasi**: Wajib JWT (`jwt`)

**Respons Sukses (`200 OK`)**:
```json
{
  "status": "success",
  "message": "Berhasil logout (token dibebaskan dari client).",
  "data": null
}
```

---

## 5. Endpoint API v1 — Master Data (`/api/v1/master`)

Mengelola 6 tabel referensi master data. Nilai `{resource}` yang valid:
1. `specializations` — Spesialisasi tur (`specialization_name`, `description`)
2. `languages` — Bahasa yang dikuasai (`language_name`)
3. `destinations` — Destinasi wisata (`destination_code` format `^WST-[0-9]{2,3}$`, `destination_name`)
4. `culinaries` — Kuliner rekomendasi (`culinary_code` format `^KLN-[0-9]{2,3}$`, `culinary_name`)
5. `hotels` — Hotel partner (`hotel_code` format `^HTL-[0-9]{2,3}$`, `hotel_name`)
6. `transports` — Transportasi internal (`transport_code` format `^TRP-[0-9]{2,3}$`, `transport_name`)

### 5.1. Ambil Seluruh Master Data Sekaligus
- **Endpoint**: `GET /api/v1/master/all`
- **Autentikasi**: Wajib JWT (`jwt`)
- **Respons Sukses (`200 OK`)**: Object berisi 6 key (`specializations`, `languages`, `destinations`, `culinaries`, `hotels`, `transports`).

### 5.2. Daftar & Detail Master Data per Resource
- **List**: `GET /api/v1/master/{resource}` (Wajib JWT `jwt`)
- **Detail**: `GET /api/v1/master/{resource}/{id}` (Wajib JWT `jwt`, `{id}` numerik)

### 5.3. Tambah, Ubah, & Hapus Master Data (Admin Only)
- **Create**: `POST /api/v1/master/{resource}` — Filter: `jwt`, `role:admin` (`201 Created`)
- **Update**: `PUT /api/v1/master/{resource}/{id}` — Filter: `jwt`, `role:admin` (`200 OK`, minimal 1 field valid wajib dikirim)
- **Delete**: `DELETE /api/v1/master/{resource}/{id}` — Filter: `jwt`, `role:admin` (`200 OK`, gagal `409` jika masih direferensikan oleh `guides` atau `bookings`)

**Skema Field & Validasi Create/Update**:
| Resource | Field | Validasi | Wajib Saat Create |
| :--- | :--- | :--- | :--- |
| `specializations` | `specialization_name` | `min_length[2]|max_length[100]` | Ya |
| `specializations` | `description` | `max_length[1000]` | Tidak |
| `languages` | `language_name` | `min_length[2]|max_length[50]` | Ya |
| `destinations` | `destination_code` | `regex_match[/^WST-[0-9]{2,3}$/]` | Ya |
| `destinations` | `destination_name` | `min_length[2]|max_length[150]` | Ya |
| `culinaries` | `culinary_code` | `regex_match[/^KLN-[0-9]{2,3}$/]` | Ya |
| `culinaries` | `culinary_name` | `min_length[2]|max_length[150]` | Ya |
| `hotels` | `hotel_code` | `regex_match[/^HTL-[0-9]{2,3}$/]` | Ya |
| `hotels` | `hotel_name` | `min_length[2]|max_length[150]` | Ya |
| `transports` | `transport_code` | `regex_match[/^TRP-[0-9]{2,3}$/]` | Ya |
| `transports` | `transport_name` | `min_length[2]|max_length[150]` | Ya |

**Contoh Create (`destinations`)**:
```bash
curl -X POST http://localhost:8080/api/v1/master/destinations \
  -H "Authorization: Bearer <ADMIN_JWT>" \
  -H "Content-Type: application/json" \
  -d '{"destination_code": "WST-99", "destination_name": "Bukit Holbung Samosir"}'
```

---

## 6. Endpoint API v1 — Tour Guides (`/api/v1/guides`)

### 6.1. Katalog & Filter Pemandu Wisata
- **Endpoint**: `GET /api/v1/guides`
- **Autentikasi**: Wajib JWT (`jwt`)

**Query Parameters**:
| Parameter | Tipe | Default | Keterangan |
| :--- | :--- | :--- | :--- |
| `page` | integer | `1` | Halaman (>= 1) |
| `per_page` | integer | `15` | Jumlah item per halaman (1–500) |
| `status` | string | `ALL` | Filter status: `Tersedia`, `Sedang Bertugas`, `Booked`, atau `ALL` |
| `specialization_id` | integer | - | ID spesialisasi |
| `destination_id` | integer | - | ID destinasi utama (`primary_destination_id`) |
| `language_id` | integer | - | ID bahasa (mencocokkan `ANY(language_ids)`) |
| `min_rate` | integer | - | Tarif harian minimum (IDR) |
| `max_rate` | integer | - | Tarif harian maksimum (IDR) |
| `min_rating` | float | - | Rating Google Maps minimum (`0.0`–`5.0`) |
| `q` | string | - | Pencarian teks (ILIKE) pada kode, nama, agensi, alamat basecamp, spesialisasi, destinasi, kuliner, hotel, transport, dan bahasa |
| `sort` | string | `id_asc` | Pilihan: `id_asc`, `rating_desc`, `reviews_desc`, `rate_asc`/`price_asc`, `rate_desc`/`price_desc`, `name_asc` |

**Respons Sukses (`200 OK`)**:
Mengembalikan array object pemandu dari view `vw_guides_detail` beserta `meta` pagination. Setiap item berisi field terstruktur (`guide_id`, `guide_code`, `guide_name`, `agency_name`, `gmaps_rating`, `gmaps_review_count`, `basecamp_address`, `latitude`, `longitude`, `phone_number`, `daily_rate_idr`, `availability_status`, `version`, `specialization_detail`, `primary_destination`, `recommended_culinary`, `partner_hotel`, `default_transport`, `languages`, `language_ids`, `spoken_languages`, `internal_reviews`, `active_booking_end_date`) serta flat aliases (`id`, `name`, `agency`, `rating`, `reviews`, `address`, `district`, `lat`, `lng`, `phone`, `price`, `status`, dll.).

---

### 6.2. Detail Pemandu Wisata
- **Endpoint**: `GET /api/v1/guides/{id_or_code}`
- **Autentikasi**: Wajib JWT (`jwt`)
- **Path Parameter**: `{id_or_code}` bisa berupa integer `guide_id` (mis. `1`) atau string `guide_code` (mis. `TG-001`).
- **Respons Sukses (`200 OK`)**: Sama seperti item pada katalog, ditambah array `recent_reviews` (maksimal 5 ulasan terbaru).

---

### 6.3. Tambah Pemandu Wisata (Admin Only)
- **Endpoint**: `POST /api/v1/guides`
- **Autentikasi**: Wajib JWT + Role `admin` (`jwt`, `role:admin`)

**Request Body (JSON)**:
| Field | Tipe | Wajib | Validasi / Default |
| :--- | :--- | :--- | :--- |
| `guide_name` | string | Ya | `min_length[3]`, `max_length[150]` |
| `phone_number` | string | Ya | `min_length[8]`, `max_length[25]`, format HP valid |
| `daily_rate_idr` | number | Ya | `> 0` |
| `specialization_id` | integer | Ya | Numerik, harus ada di `tour_specializations` |
| `primary_destination_id` | integer | Ya | Numerik, harus ada di `destinations` |
| `recommended_culinary_id` | integer | Ya | Numerik, harus ada di `culinaries` |
| `partner_hotel_id` | integer | Ya | Numerik, harus ada di `hotels` |
| `default_transport_id` | integer | Ya | Numerik, harus ada di `transports` |
| `guide_code` | string | Tidak | Auto-generate (`TG-XXX`) jika dikosongkan |
| `user_id` | integer | Tidak | ID akun user dengan role `guide` (opsional) |
| `agency_name` | string | Tidak | Default: `"Pemandu Mandiri Medan"` |
| `basecamp_address` | string | Tidak | Default: `"Medan, Sumatera Utara"` |
| `latitude` | float | Tidak | Default: `3.5952` |
| `longitude` | float | Tidak | Default: `98.6722` |
| `gmaps_rating` | float | Tidak | `0`–`5` (default `5.0`) |
| `gmaps_review_count` | integer | Tidak | Default `0` |
| `availability_status` | string | Tidak | `Tersedia` (default), `Sedang Bertugas`, atau `Booked` |
| `language_ids` | integer[] | Tidak | Array ID bahasa dari master `languages` |

**Respons Sukses (`201 Created`)**: Mengembalikan detail pemandu yang baru dibuat.

---

### 6.4. Perbarui Pemandu Wisata (Admin Only + Optimistic Locking)
- **Endpoint**: `PUT /api/v1/guides/{id}`
- **Autentikasi**: Wajib JWT + Role `admin` (`jwt`, `role:admin`)
- **Path Parameter**: `{id}` (`guide_id` numerik)

**Request Body (JSON)**:
- **`version`** (integer, **Wajib**): Versi baris saat ini untuk Optimistic Locking.
- Field opsional yang dapat diperbarui: `guide_name`, `agency_name`, `basecamp_address`, `phone_number`, `daily_rate_idr`, `availability_status`, `specialization_id`, `primary_destination_id`, `recommended_culinary_id`, `partner_hotel_id`, `default_transport_id`, `latitude`, `longitude`, `language_ids` (array ID bahasa; menggantikan relasi bahasa jika dikirim).

**Kemungkinan Error**: `409 Conflict` jika `version` tidak cocok dengan database (`OPTIMISTIC_LOCK_CONFLICT`), `404` jika guide tidak ditemukan, `422` jika validasi gagal.

---

### 6.5. Hapus Pemandu Wisata (Admin Only)
- **Endpoint**: `DELETE /api/v1/guides/{id}`
- **Autentikasi**: Wajib JWT + Role `admin` (`jwt`, `role:admin`)
- **Respons Sukses (`200 OK`)**: `data: null`. Gagal `409 Conflict` jika masih memiliki relasi booking (`23503`).

---

## 7. Endpoint API v1 — Bookings (`/api/v1/bookings`)

### 7.1. Daftar Reservasi (Scoped per Role)
- **Endpoint**: `GET /api/v1/bookings`
- **Autentikasi**: Wajib JWT (`jwt`)
- **Perilaku Scoping**:
  - `wisatawan`: hanya melihat booking miliknya (`tourist_id = user_id`).
  - `guide`: hanya melihat booking untuk profil pemandunya.
  - `admin`: melihat seluruh booking, dan dapat memfilter `tourist_id` atau `guide_id`.

**Query Parameters**:
| Parameter | Tipe | Default | Keterangan |
| :--- | :--- | :--- | :--- |
| `page` | integer | `1` | Halaman |
| `per_page` | integer | `15` | Item per halaman (1–100) |
| `status` | string | - | `pending`, `confirmed`, `ongoing`, `completed`, `cancelled`, atau `ALL` |
| `destination_id` | integer | - | Filter destinasi |
| `tourist_id` | integer | - | Khusus `admin` |
| `guide_id` | integer | - | Khusus `admin` |

---

### 7.2. Detail Reservasi
- **Endpoint**: `GET /api/v1/bookings/{id}`
- **Autentikasi**: Wajib JWT (`jwt`)
- **Otorisasi**: `wisatawan` hanya boleh melihat booking miliknya; `guide` hanya booking yang ditugaskan kepadanya; `admin` bebas.
- **Respons Sukses (`200 OK`)**: Detail lengkap dari `vw_bookings_detail` beserta array `contacts` (maksimal 20 riwayat komunikasi booking).

---

### 7.3. Buat Reservasi Baru (ACID Stored Function)
- **Endpoint**: `POST /api/v1/bookings`
- **Autentikasi**: Wajib JWT + Role `wisatawan` atau `admin` (`jwt`, `role:wisatawan,admin`)

**Request Body (JSON)**:
| Field | Tipe | Wajib | Validasi / Keterangan |
| :--- | :--- | :--- | :--- |
| `guide_id` | integer | Ya | ID pemandu wisata |
| `start_date` | string | Ya | Format `YYYY-MM-DD` |
| `end_date` | string | Ya | Format `YYYY-MM-DD` (harus `>= start_date`) |
| `number_of_guests` | integer | Ya | `> 0` |
| `destination_id` | integer | Tidak | Opsional (jika kosong, mengikuti destinasi default) |
| `transport_id` | integer | Tidak | Opsional |
| `meeting_point` | string | Tidak | Maksimal 500 karakter |
| `notes` | string | Tidak | Maksimal 1000 karakter |
| `tourist_id` | integer | Tidak | Khusus `admin`; untuk `wisatawan` otomatis diisi dari JWT `sub` |

> **Catatan Sistem**:
> - Dieksekusi melalui stored function PostgreSQL `fn_create_booking(...)` dengan `SELECT ... FOR UPDATE`.
> - `booking_code`, `duration_days`, dan `total_price_idr` dihitung otomatis oleh database (`GENERATED ALWAYS STORED`).
> - Jika rentang tanggal bentrok dengan booking aktif lain untuk `guide_id` yang sama, database melempar `23P01` → HTTP `409 Conflict`.

**Contoh Request**:
```bash
curl -X POST http://localhost:8080/api/v1/bookings \
  -H "Authorization: Bearer <USER_JWT>" \
  -H "Content-Type: application/json" \
  -d '{
    "guide_id": 1,
    "start_date": "2026-12-20",
    "end_date": "2026-12-22",
    "number_of_guests": 4,
    "meeting_point": "Bandara Kualanamu (KNO)",
    "notes": "Mohon siapkan itinerary Danau Toba 3H2M"
  }'
```

---

### 7.4. Ubah Status Reservasi (Optimistic Locking)
- **Endpoint**: `PATCH /api/v1/bookings/{id}/status`
- **Autentikasi**: Wajib JWT (`jwt`)

**Request Body (JSON)**:
| Field | Tipe | Wajib | Validasi / Keterangan |
| :--- | :--- | :--- | :--- |
| `version` | integer | Ya | Versi booking saat ini (Optimistic Locking) |
| `status` | string | Ya | Salah satu dari: `pending`, `confirmed`, `ongoing`, `completed`, `cancelled` |
| `cancel_reason` | string | Tidak | Alasan pembatalan (opsional, disarankan saat `cancelled`) |

**Aturan Otorisasi per Role**:
- `wisatawan`: hanya boleh mengubah booking miliknya dan **hanya** ke status `cancelled`.
- `guide`: hanya boleh mengubah booking yang ditugaskan ke profil pemandunya.
- `admin`: dapat mengubah seluruh booking sesuai transisi status yang valid di `fn_update_booking_status`.

**Kemungkinan Error**: `409 Conflict` (`version` usang / `40001`), `422` (transisi status ditolak stored function), `403` (bukan pemilik/role tidak diizinkan).

---

## 8. Endpoint API v1 — Booking Contacts (`/api/v1/booking-contacts`)

Fitur komunikasi/inquiry antara pemesan (`wisatawan`), pemandu (`guide`), dan `admin` terkait suatu reservasi.

### 8.1. Daftar Pesan Kontak Booking
- **Endpoint**: `GET /api/v1/booking-contacts`
- **Autentikasi**: Wajib JWT (`jwt`)
- **Scoping**: `wisatawan` & `guide` hanya melihat kontak terkait booking miliknya; `admin` melihat semua.

**Query Parameters**: `page` (default `1`), `per_page` (default `30`, max `100`), `booking_id`, `confirmation_status` (`unverified`, `contacted`, `confirmed`, `ALL`), `q` (cari kode booking, nama, no HP, isi pesan).

---

### 8.2. Kirim Pesan / Kontak Booking
- **Endpoint**: `POST /api/v1/booking-contacts`
- **Autentikasi**: Wajib JWT (`jwt`)

**Request Body (JSON)**:
| Field | Tipe | Wajib | Validasi / Default |
| :--- | :--- | :--- | :--- |
| `booking_id` | integer | Ya | ID reservasi |
| `inquiry_message` | string | Ya | `min_length[3]`, `max_length[1000]` |
| `preferred_channel` | string | Tidak | `whatsapp` (default), `phone`, atau `email` |
| `contact_phone` | string | Tidak | `max_length[25]`; jika kosong diambil dari profil user |
| `contact_email` | string | Tidak | `valid_email`, `max_length[100]`; jika kosong diambil dari profil user |

**Respons Sukses (`201 Created`)**: Mengembalikan detail kontak dengan `confirmation_status: "unverified"`.

---

### 8.3. Konfirmasi Status Kontak oleh Admin
- **Endpoint**: `PATCH /api/v1/booking-contacts/{id}/confirm`
- **Autentikasi**: Wajib JWT + Role `admin` (`jwt`, `role:admin`)

**Request Body (JSON)**:
| Field | Tipe | Wajib | Validasi |
| :--- | :--- | :--- | :--- |
| `confirmation_status` | string | Ya | `unverified`, `contacted`, atau `confirmed` |
| `admin_note` | string | Tidak | Maksimal 1000 karakter |

---

## 9. Endpoint API v1 — Users (`/api/v1/users`)

### 9.1. Daftar Pengguna (Admin Only)
- **Endpoint**: `GET /api/v1/users`
- **Autentikasi**: Wajib JWT + Role `admin` (`jwt`, `role:admin`)
- **Query Parameters**: `page` (default `1`), `per_page` (default `30`, max `100`), `role` (`admin`, `wisatawan`, `guide`), `is_verified` (`true`/`false`), `q` (cari nama/email/no HP).

### 9.2. Verifikasi Akun & Nomor HP Pengguna (Admin Only)
- **Endpoint**: `PATCH /api/v1/users/{id}/verify`
- **Autentikasi**: Wajib JWT + Role `admin` (`jwt`, `role:admin`)

**Request Body (JSON)**:
| Field | Tipe | Wajib | Validasi / Default |
| :--- | :--- | :--- | :--- |
| `is_verified` | boolean | Tidak | `true` (default) atau `false` |
| `verification_note` | string | Tidak | Maksimal 1000 karakter |

**Respons Sukses (`200 OK`)**: Mengembalikan data publik user yang telah diperbarui (`is_verified`, `verified_at`, `verified_by`, `verification_note`).

---

## 10. Endpoint API v1 — Reviews (`/api/v1/reviews`)

### 10.1. Daftar Ulasan Pemandu
- **Endpoint**: `GET /api/v1/reviews`
- **Autentikasi**: Wajib JWT (`jwt`)
- **Query Parameters**: `page` (default `1`), `per_page` (default `15`, max `100`), `guide_id` (filter per pemandu), `booking_id` (filter per booking).

### 10.2. Kirim Ulasan Baru
- **Endpoint**: `POST /api/v1/reviews`
- **Autentikasi**: Wajib JWT + Role `wisatawan` (`jwt`, `role:wisatawan`)

**Request Body (JSON)**:
| Field | Tipe | Wajib | Validasi |
| :--- | :--- | :--- | :--- |
| `booking_id` | integer | Ya | Harus booking milik wisatawan tersebut dan berstatus `completed` |
| `rating` | integer | Ya | `1` s.d. `5` |
| `review_text` | string | Ya | `min_length[5]` |

> **Aturan Bisnis Database**:
> - Trigger `trg_reviews_only_completed` menolak insert jika status booking belum `completed` (`422 Unprocessable Entity`).
> - Constraint `uq_reviews_booking` membatasi 1 ulasan per `booking_id` (`409 Conflict` jika duplikat).

---

## 11. Endpoint API v1 — Analytics & Audit Logs

### 11.1. Statistik Ringkasan Platform
- **Endpoint**: `GET /api/v1/stats`
- **Autentikasi**: Wajib JWT (`jwt`)
- **Respons Sukses (`200 OK`)**:
```json
{
  "status": "success",
  "message": "Statistik ringkasan platform berhasil dimuat.",
  "data": {
    "total_guides": 150,
    "available_guides": 120,
    "booked_guides": 20,
    "on_duty_guides": 10,
    "avg_rating": 4.74,
    "avg_rate_idr": 515500,
    "total_bookings": 45,
    "by_specialization": [
      { "specialization_name": "Ekowisata & Alam", "count": 40 }
    ]
  }
}
```

### 11.2. Audit Logs JSONB (Admin Only)
- **Endpoint**: `GET /api/v1/audit-logs`
- **Autentikasi**: Wajib JWT + Role `admin` (`jwt`, `role:admin`)
- **Query Parameters**: `page` (default `1`), `per_page` (default `20`, max `100`), `entity_type` (mis. `bookings`, `guides`, `booking_contacts`, `users`), `action` (`INSERT`, `UPDATE`, `DELETE`), `entity_id` (integer).
- **Respons Sukses (`200 OK`)**: Mengembalikan log perubahan lengkap dengan `old_data` dan `new_data` (JSONB yang sudah di-decode) serta informasi aktor (`user_name`, `user_email`, `user_role`).

---

## 12. Endpoint API v1 — Transport Proxy (`/api/v1/transport`)

Server-side proxy ke layanan eksternal **Transport Application API** (`TRANSPORT_API_BASE_URL`, default `https://transport-aplication.wrldapp.xyz`). Header `X-API-KEY` (`TRANSPORT_API_PUBLIC_KEY` dan `TRANSPORT_API_SECRET_KEY`) disimpan aman di server dan tidak pernah diekspos ke client.

### 12.1. Cek Status Kesiapan Integrasi
- **Endpoint**: `GET /api/v1/transport/status` (Wajib JWT `jwt`)
- **Respons**: `{ "configured": true, "admin_configured": true, "base_url": "https://..." }`

### 12.2. Daftar Moda Transportasi
- **Endpoint**: `GET /api/v1/transport/transports` (Wajib JWT `jwt`, Rate Limit: `90/60s`)

### 12.3. Pencarian Simpul Lokasi Transportasi
- **Endpoint**: `GET /api/v1/transport/lokasi` (Wajib JWT `jwt`, Rate Limit: `90/60s`)
- **Query Parameters**:
  - `q` (opsional, maks 120 karakter): kata kunci nama lokasi.
  - `tipe` (opsional, maks 40 karakter alfanumerik/`_`/`-`): mis. `bandara`, `stasiun`, `terminal`, `halte`, `pelabuhan`, atau `ALL`.

### 12.4. Cek Tarif Antar Titik Simpul
- **Endpoint**: `GET /api/v1/transport/tarif` (Wajib JWT `jwt`, Rate Limit: `90/60s`)
- **Query Parameters**:
  - `id_asal` (angka) atau `asal` (teks) — **salah satu wajib**
  - `id_tujuan` (angka) atau `tujuan` (teks) — **salah satu wajib**
  - `jam` (opsional, format `HH:MM`, contoh `08:30`)

### 12.5. Rekomendasi Rute & Transportasi Wisata
- **Endpoint**: `GET /api/v1/transport/rekomendasi-wisata` atau `POST /api/v1/transport/rekomendasi-wisata`
- **Autentikasi**: Wajib JWT (`jwt`), Rate Limit: `60/60s`

**Parameter (Query pada `GET` atau JSON Body pada `POST`)**:
| Parameter | Tipe | Wajib | Validasi / Default |
| :--- | :--- | :--- | :--- |
| `user_lat` | float | Ya | `-90` s.d. `90` |
| `user_lng` | float | Ya | `-180` s.d. `180` |
| `wisata_lat` | float | Ya | `-90` s.d. `90` |
| `wisata_lng` | float | Ya | `-180` s.d. `180` |
| `nama_wisata` | string | Tidak | Maks 150 karakter (default: `"Destinasi Wisata Sumatera Utara"`) |
| `trip_type` | string | Tidak | `roundtrip` (default) atau `oneway` |

### 12.6. Baca Referensi Master Transportasi Eksternal
- **Endpoint**: `GET /api/v1/transport/master/{resource}` (Wajib JWT `jwt`, Rate Limit: `60/60s`)
- **Nilai `{resource}` valid**: `moda`, `lokasi`, `penyedia`, `jadwal`.

### 12.7. CRUD Master Transportasi Eksternal (Admin Only)
Membutuhkan JWT Role `admin` (`jwt`, `role:admin`) dan `TRANSPORT_API_SECRET_KEY` yang memiliki izin tulis:
- `GET /api/v1/transport/admin/{resource}` — List data
- `GET /api/v1/transport/admin/{resource}/{id}` — Detail data
- `POST /api/v1/transport/admin/{resource}` — Tambah data (wajib JSON payload)
- `PUT|PATCH /api/v1/transport/admin/{resource}/{id}` — Perbarui data (wajib JSON payload)
- `DELETE /api/v1/transport/admin/{resource}/{id}` — Hapus data

> Nilai `{resource}` valid: `moda`, `lokasi`, `penyedia`, `jadwal`.

---

## 13. Endpoint API v1 — Hotel Proxy (`/api/v1/hotel`)

Server-side proxy ke layanan eksternal **Singgah Medan Hotel API** (`HOTEL_API_BASE_URL` dan `HOTEL_API_KEY` di `.env`). Seluruh endpoint membutuhkan JWT (`jwt`) dan dibatasi Rate Limit `90/60s`.

| Method & Endpoint | Query Params | Keterangan |
| :--- | :--- | :--- |
| `GET /api/v1/hotel/hotels` | `page`, `limit`, `q`, `kecamatan`, `sarapan`, `rating_min` | Daftar hotel dari Singgah Medan API dengan pagination & filter. |
| `GET /api/v1/hotel/hotels/{id}` | — | Detail 1 hotel berdasarkan ID. |
| `GET /api/v1/hotel/kecamatan` | — | Daftar kecamatan & jumlah hotel. |
| `GET /api/v1/hotel/reviews` | `hotel_id` (wajib, numerik) | Daftar ulasan hotel tertentu. |

---

## 14. Endpoint API v1 — Kuliner Proxy (`/api/v1/kuliner`)

Server-side proxy ke layanan eksternal **Kuliner Khas Medan API** (`KULINER_API_BASE_URL` dan `KULINER_API_KEY` di `.env`). Seluruh endpoint membutuhkan JWT (`jwt`) dan dibatasi Rate Limit `90/60s`.

| Method & Endpoint | Query Params | Keterangan |
| :--- | :--- | :--- |
| `GET /api/v1/kuliner/restoran` | `page`, `per_page`, `q`, `kategori` | Daftar restoran kuliner khas Medan dengan pagination & filter. |
| `GET /api/v1/kuliner/restoran/{slug}` | — | Detail lengkap restoran & daftar menu berdasarkan `slug`. |
| `GET /api/v1/kuliner/terdekat` | `lat`, `lng`, `radius`, `limit` | Mencari restoran kuliner terdekat dari koordinat GPS. |
| `GET /api/v1/kuliner/kategori` | — | Daftar kategori kuliner beserta jumlah restoran. |
| `GET /api/v1/kuliner/ulasan` | `restoran_id` (wajib, numerik) | Daftar ulasan pengunjung untuk restoran tertentu. |

---

## 15. Endpoint Legacy API (`/api/tour-guides`)

Disediakan untuk kompatibilitas mundur (*backward compatibility*). Menggunakan format respons `CodeIgniter\RESTful\ResourceController` (`status` berupa angka HTTP, bukan `"success"`/`"error"`).

| Method & Endpoint | Filter / Auth | Keterangan |
| :--- | :--- | :--- |
| `GET /api/tour-guides` | `jwt` | Daftar pemandu (maks 150). Mendukung query `search`/`q`, `status`, `max_price`/`max_rate`, `sort` (`price_asc`, `price_desc`, dll.). |
| `GET /api/tour-guides/stats` | `jwt` | Statistik ringkasan pemandu. |
| `GET /api/tour-guides/{guide_id}` | `jwt` | Detail pemandu berdasarkan `guide_id` atau `guide_code` (`TG-001`). |
| `POST /api/tour-guides/{guide_id}/book` | `jwt`, `role:wisatawan,admin` | Mengubah status pemandu menjadi `Booked` dan mengembalikan estimasi biaya (`traveler_name`, `tour_date`, `duration_days`). |
| `PUT /api/tour-guides/{guide_id}/status` | `jwt`, `role:admin` | Mengubah `availability_status` / `status_ketersediaan` (`Tersedia`, `Sedang Bertugas`, `Booked`). |

---

## 16. Verifikasi & Pengujian API via CLI

Project ini menyediakan command `spark` bawaan untuk memverifikasi integrasi database dan seluruh skenario API v1:

```bash
# 1. Cek koneksi Supabase, ekstensi PostgreSQL, & status RLS 13 tabel
php spark db:check-supabase

# 2. Uji 6 skenario objek database server K2 (otomatis rollback)
php spark db:test-k2

# 3. Uji 12 skenario RESTful Web API v1 (Auth, RBAC, 422, SQLi, Optimistic Lock, 23P01, Trigger)
php spark api:test-v1

# 4. Jalankan server lokal
php spark serve
```
