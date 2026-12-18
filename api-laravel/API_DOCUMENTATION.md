# Dokumentasi REST API E-Kantin — Modul Menu

**Tugas 3 Pemrograman Web Lanjutan — Pertemuan 10–11 (REST API & Laravel Sanctum)**

REST API ini adalah bagian dari project web **E-Kantin** (PHP native + MySQL). API dibangun dengan **Laravel 12 + Laravel Sanctum** dan memakai **database MySQL `e_kantin` yang sama** dengan web E-Kantin, sehingga data menu yang dibuat/diubah lewat API langsung terlihat di halaman web E-Kantin (`kantin/menu.php`), dan sebaliknya.

| Item | Keterangan |
|------|------------|
| Base URL lokal | `http://127.0.0.1:8001/api` |
| Autentikasi | Bearer Token (Laravel Sanctum) |
| Format | JSON (`Accept: application/json`) |
| Database | MySQL `e_kantin` (host `127.0.0.1`, port `3307`) |
| Tabel resource | `menu` (milik E-Kantin) |
| Tabel user | `users` (milik E-Kantin — kolom nama adalah `nama`) |

---

## 1. Ringkasan Endpoint

| Method | Endpoint | Auth | Deskripsi |
|--------|----------|------|-----------|
| POST | `/register` | Publik | Registrasi akun baru (role `siswa`) |
| POST | `/login` | Publik | Login, mengembalikan Bearer Token (rate limit 5x/menit) |
| GET | `/profile` | Bearer Token | Data user yang sedang login |
| POST | `/logout` | Bearer Token | Logout & mencabut token aktif |
| GET | `/menus` | Publik | Daftar semua menu (bisa difilter) |
| GET | `/menus/{id}` | Publik | Detail satu menu |
| POST | `/menus` | Bearer Token | Buat menu baru |
| PUT | `/menus/{id}` | Bearer Token | Ubah seluruh data menu |
| PATCH | `/menus/{id}` | Bearer Token | Ubah sebagian data menu |
| DELETE | `/menus/{id}` | Bearer Token | Hapus menu (204 No Content) |

Header wajib untuk request ber-body JSON:

```
Accept: application/json
Content-Type: application/json
```

Header tambahan untuk endpoint terproteksi:

```
Authorization: Bearer <access_token>
```

---

## 2. Kontrak Data Menu

Tabel `menu` milik E-Kantin memiliki kolom berikut:

| Field | Tipe | Aturan input |
|-------|------|--------------|
| `id` | Integer | Dibuat database (auto increment), tidak diinput client |
| `kantin_id` | Integer | **Wajib**, harus ada di tabel `kantin` (`exists:kantin,id`) |
| `kategori_id` | Integer / null | Opsional, jika diisi harus ada di tabel `kategori` (`exists:kategori,id`) |
| `nama` | String | **Wajib**, minimal 2 karakter, maksimal 100 karakter |
| `deskripsi` | String / null | Opsional, maksimal 255 karakter |
| `harga` | Integer | **Wajib**, bilangan bulat, minimal 1 (harus > 0) |
| `stok` | Integer | **Wajib**, bilangan bulat, minimal 0, maksimal 9999 |
| `emoji` | String / null | Opsional, maksimal 10 karakter |
| `gambar` | String / null | Opsional, maksimal 255 karakter |
| `is_active` | Boolean | Opsional, default `true` (1) |
| `created_at` | Timestamp | Dibuat otomatis oleh database |
| `updated_at` | Timestamp | Diperbarui otomatis oleh database |

Aturan di atas mengikuti validasi CRUD menu di web E-Kantin (`kantin/menu.php`).

- **POST** → field wajib harus dikirim lengkap; field opsional boleh dikosongkan/tidak dikirim.
- **PUT** → sama seperti POST (mengganti seluruh representasi data).
- **PATCH** → cukup kirim field yang ingin diubah; field lain tidak berubah. Jika field wajib dikirim, nilainya tidak boleh kosong.

Contoh bentuk response resource menu (`MenuResource`):

```json
{
  "data": {
    "id": 1,
    "kantin_id": 1,
    "kategori_id": 1,
    "nama": "Nasi Ayam Geprek",
    "deskripsi": "Ayam crispy dengan sambal bawang pedas, plus nasi hangat.",
    "harga": 15000,
    "stok": 40,
    "emoji": "🍗",
    "gambar": null,
    "is_active": true,
    "created_at": "2026-12-18T10:45:30.000000Z",
    "updated_at": "2026-12-18T10:45:30.000000Z"
  }
}
```

---

## 3. Autentikasi

### 3.1 Register — `POST /register`

**Auth:** Publik

Request body:

```json
{
  "nama": "Mahasiswa PWL",
  "email": "mahasiswa@example.com",
  "password": "password123",
  "no_hp": "081234567890"
}
```

`no_hp` opsional. Role otomatis `siswa` dan `is_active = true`.

**Response 201 Created:**

```json
{
  "message": "Registrasi berhasil",
  "data": {
    "id": 13,
    "nama": "Mahasiswa PWL",
    "email": "mahasiswa@example.com",
    "role": "siswa",
    "is_active": true,
    "no_hp": "081234567890",
    "kantin_id": null,
    "created_at": "2026-12-18T11:50:39.000000Z",
    "updated_at": "2026-12-18T11:50:39.000000Z"
  }
}
```

**Response 422 Unprocessable Content** (contoh email duplikat / password pendek):

```json
{
  "message": "Email sudah terdaftar.",
  "errors": {
    "email": ["Email sudah terdaftar."]
  }
}
```

### 3.2 Login — `POST /login`

**Auth:** Publik, rate limit `throttle:5,1` (maksimal 5 request per menit).

Request body:

```json
{
  "email": "mahasiswa@example.com",
  "password": "password123"
}
```

**Response 200 OK:**

```json
{
  "message": "Login berhasil",
  "token_type": "Bearer",
  "access_token": "1|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
  "user": {
    "id": 13,
    "nama": "Mahasiswa PWL",
    "email": "mahasiswa@example.com",
    "role": "siswa",
    "is_active": true,
    "no_hp": null,
    "kantin_id": null,
    "created_at": "2026-12-18T11:50:39.000000Z",
    "updated_at": "2026-12-18T11:50:39.000000Z"
  }
}
```

> `access_token` asli hanya diberikan sekali saat login. Jangan membagikan atau menampilkan token asli di screenshot/laporan.

**Response 401 Unauthorized** (email tidak ada / password salah):

```json
{
  "message": "Email atau password salah"
}
```

**Response 403 Forbidden** (akun dinonaktifkan `is_active = 0`):

```json
{
  "message": "Akun tidak aktif. Hubungi admin E-Kantin."
}
```

### 3.3 Profile — `GET /profile`

**Auth:** Bearer Token

**Response 200 OK:**

```json
{
  "data": {
    "id": 13,
    "nama": "Mahasiswa PWL",
    "email": "mahasiswa@example.com",
    "role": "siswa",
    "is_active": true,
    "no_hp": null,
    "kantin_id": null,
    "created_at": "2026-12-18T11:50:39.000000Z",
    "updated_at": "2026-12-18T11:50:39.000000Z"
  }
}
```

**Response 401 Unauthorized** (tanpa token / token palsu / token sudah dicabut):

```json
{
  "message": "Unauthenticated."
}
```

### 3.4 Logout — `POST /logout`

**Auth:** Bearer Token

Mencabut token aktif yang dipakai pada request ini. Setelah logout, token tersebut tidak dapat dipakai lagi.

**Response 200 OK:**

```json
{
  "message": "Logout berhasil"
}
```

---

## 4. Endpoint Menu

### 4.1 Daftar Menu — `GET /menus`

**Auth:** Publik

Query parameter opsional:

| Parameter | Contoh | Fungsi |
|-----------|--------|--------|
| `kantin_id` | `/menus?kantin_id=1` | Filter menu milik kantin tertentu |
| `kategori_id` | `/menus?kategori_id=2` | Filter menu kategori tertentu |
| `search` | `/menus?search=ayam` | Cari berdasarkan nama menu |
| `is_active` | `/menus?is_active=1` | Filter menu aktif/nonaktif (`1`/`0`/`true`/`false`) |

**Response 200 OK:**

```json
{
  "data": [
    {
      "id": 1,
      "kantin_id": 1,
      "kategori_id": 1,
      "nama": "Nasi Ayam Geprek",
      "deskripsi": "Ayam crispy dengan sambal bawang pedas, plus nasi hangat.",
      "harga": 15000,
      "stok": 40,
      "emoji": "🍗",
      "gambar": null,
      "is_active": true,
      "created_at": "2026-12-18T10:45:30.000000Z",
      "updated_at": "2026-12-18T10:45:30.000000Z"
    }
  ]
}
```

Jika tidak ada data, `data` bernilai `[]`.

### 4.2 Detail Menu — `GET /menus/{id}`

**Auth:** Publik

**Response 200 OK:** `{ "data": { ... } }` (satu menu)

**Response 404 Not Found:**

```json
{
  "message": "Data tidak ditemukan"
}
```

### 4.3 Buat Menu — `POST /menus`

**Auth:** Bearer Token

Request body:

```json
{
  "kantin_id": 1,
  "kategori_id": 1,
  "nama": "Nasi Uji Otomatis",
  "deskripsi": "Menu uji coba otomatis",
  "harga": 12000,
  "stok": 10,
  "is_active": true
}
```

**Response 201 Created:**

```json
{
  "data": {
    "id": 14,
    "kantin_id": 1,
    "kategori_id": 1,
    "nama": "Nasi Uji Otomatis",
    "deskripsi": "Menu uji coba otomatis",
    "harga": 12000,
    "stok": 10,
    "emoji": "🍽️",
    "gambar": null,
    "is_active": true,
    "created_at": "2026-12-18T11:50:40.000000Z",
    "updated_at": "2026-12-18T11:50:40.000000Z"
  }
}
```

**Response 422 Unprocessable Content** (contoh: kantin tidak ada, nama kosong, harga 0, stok negatif):

```json
{
  "message": "Kantin tidak ditemukan. (and 3 more errors)",
  "errors": {
    "kantin_id": ["Kantin tidak ditemukan."],
    "nama": ["Nama menu wajib diisi."],
    "harga": ["Harga harus lebih dari 0."],
    "stok": ["Stok tidak boleh negatif."]
  }
}
```

**Response 401 Unauthorized** bila tanpa token / token tidak valid:

```json
{
  "message": "Unauthenticated."
}
```

### 4.4 Ubah Seluruh Data — `PUT /menus/{id}`

**Auth:** Bearer Token

Kirim field wajib (`kantin_id`, `nama`, `harga`, `stok`) dan field lain yang diinginkan.

Request body:

```json
{
  "kantin_id": 2,
  "kategori_id": 2,
  "nama": "Nasi Uji (PUT)",
  "deskripsi": "Diubah lewat PUT",
  "harga": 15000,
  "stok": 7,
  "is_active": false
}
```

**Response 200 OK:** resource menu yang sudah diperbarui.

**Response 404 Not Found** bila id tidak ada, **422** bila input tidak valid.

### 4.5 Ubah Sebagian Data — `PATCH /menus/{id}`

**Auth:** Bearer Token

Cukup kirim field yang ingin diubah. Contoh mengubah stok saja:

```json
{
  "stok": 9
}
```

**Response 200 OK:** field lain tetap seperti sebelumnya.

Contoh **422** jika `harga` diisi negatif:

```json
{
  "message": "Harga harus lebih dari 0.",
  "errors": {
    "harga": ["Harga harus lebih dari 0."]
  }
}
```

### 4.6 Hapus Menu — `DELETE /menus/{id}`

**Auth:** Bearer Token

**Response 204 No Content** (tanpa body). Setelah dihapus, `GET /menus/{id}` mengembalikan **404**.

---

## 5. Ringkasan Status Code

| Kode | Arti | Contoh Kasus |
|------|------|--------------|
| 200 | OK | GET data, login, profile, PUT/PATCH, logout |
| 201 | Created | Register berhasil, POST menu berhasil |
| 204 | No Content | DELETE menu berhasil |
| 401 | Unauthorized | Tanpa token, token palsu, token sudah logout, password salah |
| 403 | Forbidden | Akun nonaktif (`is_active = 0`) |
| 404 | Not Found | ID menu tidak ada / sudah dihapus |
| 422 | Unprocessable Content | Validasi input gagal (field kosong, harga ≤ 0, stok negatif, kantin/kategori tidak ada) |
| 429 | Too Many Requests | Login lebih dari 5 kali dalam 1 menit |

---

## 6. Struktur File API

```
api-laravel/
  app/
    Http/
      Controllers/Api/AuthController.php   # register, login, profile, logout
      Controllers/Api/MenuController.php   # index, store, show, update, destroy
      Requests/MenuRequest.php             # validasi input menu (POST/PUT/PATCH)
      Resources/MenuResource.php           # format JSON menu
      Resources/UserResource.php           # format JSON user (tanpa password)
    Models/
      Menu.php                             # model tabel `menu` E-Kantin
      User.php                             # model tabel `users` E-Kantin + HasApiTokens
  routes/api.php                           # 9 route API
  database/migrations/                     # hanya migration personal_access_tokens
  tes-api.ps1 / jalankan-tes-api.bat       # tes otomatis 23 skenario (Windows)
  E-Kantin_Menu_API.postman_collection.json
  bukti-tes-api.txt                        # bukti hasil tes otomatis
```

---

## 7. Cara Menjalankan & Menguji

### Menjalankan

1. Nyalakan **MySQL XAMPP** (database `e_kantin`, port `3307`) dan pastikan database berisi tabel E-Kantin.
2. Di terminal:

```powershell
cd "C:\Users\fajri\OneDrive\Dokumen\E-KANTIN\api-laravel"
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve --port=8001
```

> Port 8001 dipakai agar tidak bentrok dengan web E-Kantin yang biasanya jalan di port 8000.

### Menguji lewat browser (endpoint publik)

- Daftar menu: `http://127.0.0.1:8001/api/menus`
- Detail menu: `http://127.0.0.1:8001/api/menus/1`

### Menguji lewat Postman

Import `E-Kantin_Menu_API.postman_collection.json`, lalu jalankan folder berurutan:

1. `1. Auth (Register, Login, Profile)`
2. `2. Menus (Public)`
3. `3. Menus (Protected - Bearer Token)`
4. `4. Logout & Revokasi Token`

Token dan `menu_id` terisi otomatis oleh test script.

### Menguji otomatis lewat terminal

```powershell
cd "C:\Users\fajri\OneDrive\Dokumen\E-KANTIN\api-laravel"
powershell -NoProfile -ExecutionPolicy Bypass -File .\tes-api.ps1
```

Atau double-click `jalankan-tes-api.bat`. Skrip akan menyalakan MySQL/server bila belum jalan, menjalankan **23 skenario**, membersihkan akun & menu tes, dan menyimpan bukti ke `bukti-tes-api.txt` (token disembunyikan).

### Hasil pengujian terakhir

- Skrip otomatis: **23/23 skenario LULUS**.
- Postman Collection (Newman): **22 request, 47 assertion, 0 gagal**.
- Bukti output skrip: `bukti-tes-api.txt`.
