# E-Kantin REST API — Modul Menu (Laravel 12 + Sanctum)

Service REST API untuk **project web E-Kantin** (PHP native + MySQL). API ini adalah bagian dari repository E-Kantin dan menggunakan **database MySQL `e_kantin` yang sama** dengan web, sehingga data menu yang diubah lewat API langsung tampil di web E-Kantin (`kantin/menu.php`), dan sebaliknya.

Dibuat untuk **Tugas 3 Pemrograman Web Lanjutan** (REST API & Laravel Sanctum).

---

## Fitur

- Autentikasi token dengan **Laravel Sanctum** (`register`, `login`, `profile`, `logout`), memakai tabel `users` milik E-Kantin (kolom nama: `nama`).
- CRUD REST API modul **Menu** (`/api/menus`): `GET`, `POST`, `PUT`, `PATCH`, `DELETE`.
- Validasi via **Form Request** (`MenuRequest`) sesuai aturan web E-Kantin: `nama` 2–100 karakter, `harga > 0`, `stok 0–9999`, `kantin_id` & `kategori_id` harus ada di database.
- Response konsisten via **API Resource** (`MenuResource`, `UserResource`).
- Endpoint mutasi dilindungi middleware `auth:sanctum`; login dibatasi `throttle:5,1`.
- Error JSON konsisten: 401, 403, 404 (`Data tidak ditemukan`), 422 (validasi), 429 (rate limit).

## Endpoint

| Method | Endpoint | Auth | Deskripsi |
|--------|----------|------|-----------|
| POST | `/api/register` | Publik | Registrasi akun (role `siswa`) |
| POST | `/api/login` | Publik | Login → Bearer Token |
| GET | `/api/profile` | Token | Data user login |
| POST | `/api/logout` | Token | Logout & cabut token |
| GET | `/api/menus` | Publik | Daftar menu (+ filter `kantin_id`, `kategori_id`, `search`, `is_active`) |
| GET | `/api/menus/{id}` | Publik | Detail menu |
| POST | `/api/menus` | Token | Buat menu |
| PUT | `/api/menus/{id}` | Token | Ubah seluruh data menu |
| PATCH | `/api/menus/{id}` | Token | Ubah sebagian data menu |
| DELETE | `/api/menus/{id}` | Token | Hapus menu (204) |

Dokumentasi lengkap (kontrak field, contoh request/response sukses & error, status code): **[API_DOCUMENTATION.md](API_DOCUMENTATION.md)**

## Cara Menjalankan

Prasyarat: PHP 8.2+ (ekstensi `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`), Composer, dan MySQL/MariaDB XAMPP dengan database `e_kantin` di port `3307`.

```powershell
cd "C:\Users\fajri\OneDrive\Dokumen\E-KANTIN\api-laravel"
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve --port=8001
```

> Gunakan port 8001 agar tidak bentrok dengan web E-Kantin di port 8000. Database diatur di `.env` (`DB_DATABASE=e_kantin`, `DB_PORT=3307`).

Endpoint publik bisa langsung dibuka di browser:

- http://127.0.0.1:8001/api/menus
- http://127.0.0.1:8001/api/menus/1

## Cara Menguji

### 1. Skrip otomatis (Windows)

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\tes-api.ps1
```

atau double-click `jalankan-tes-api.bat`. Skrip menyalakan MySQL (bila perlu) & server, menjalankan **23 skenario**, menghapus akun/menu tes, dan menyimpan bukti ke `bukti-tes-api.txt` dengan token disamarkan.

### 2. Postman

Import `E-Kantin_Menu_API.postman_collection.json`, lalu jalankan folder berurutan:

1. `1. Auth (Register, Login, Profile)`
2. `2. Menus (Public)`
3. `3. Menus (Protected - Bearer Token)`
4. `4. Logout & Revokasi Token`

Token dan `menu_id` terisi otomatis.

### Hasil Pengujian

- Skrip otomatis: **23/23 skenario LULUS** (`bukti-tes-api.txt`).
- Postman Collection (Newman): **22 request, 47 assertion, 0 gagal**.

## Catatan Keamanan

- Password di-hash bcrypt; password & secret 2FA tidak pernah dikembalikan di response (`$hidden`).
- Token Sanctum disimpan sebagai hash di tabel `personal_access_tokens`; token asli hanya dikirim sekali saat login dan dicabut saat logout.
- File `.env` dan `vendor/` tidak ikut ke repository (diatur `.gitignore`).
- Migration bawaan Laravel untuk tabel `users` tidak dipakai/dihapus karena tabel `users` sudah ada milik E-Kantin; hanya migration `personal_access_tokens` yang dijalankan.
