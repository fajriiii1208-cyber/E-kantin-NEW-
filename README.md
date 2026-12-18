# 🍱 E-Kantin

Aplikasi web pemesanan makanan kantin kampus dengan **3 peran**: siswa, pengelola kantin, dan admin. Dibuat dengan **PHP native + MySQL**, tanpa framework, cocok untuk proyek kuliah, tugas akhir, atau prototipe kantin digital.

![Stack](https://img.shields.io/badge/PHP-8.x-777bb4) ![Database](https://img.shields.io/badge/MySQL-MariaDB-4479a1) ![License](https://img.shields.io/badge/use-local%20project-orange)

---

## ✨ Fitur Utama

### 🎓 Siswa
- Jelajahi menu dari seluruh kantin dengan pencarian, filter kategori/kantin, dan urutan harga.
- Keranjang belanja multi-kantin dengan pemecahan pesanan otomatis per kantin.
- Checkout dengan metode **Tunai** atau **QRIS**, serta catatan khusus untuk kantin.
- Lacak status pesanan (**Menunggu → Diproses → Siap diambil → Selesai**) dan batalkan pesanan selama masih menunggu.
- Riwayat pesanan, detail pembayaran, dan registrasi akun mandiri.

### 👩‍🍳 Pengelola Kantin
- Dashboard statistik harian (pesanan, omzet, pesanan menunggu, menu aktif).
- Kelola stok & ketersediaan menu (perbarui porsi, tandai habis, aktif/nonaktifkan menu).
- Kelola pesanan dan status pembayaran.
- CRUD menu dan pengaturan profil kantin (nama, deskripsi, lokasi, status buka/tutup).
- Pendaftaran akun pengelola kantin dengan persetujuan admin.

### 🛡️ Admin
- Pengelolaan kantin, pengajuan kantin baru, kategori menu, dan pengguna.
- Laporan penjualan dengan filter tanggal, kantin, status, serta ekspor ke **CSV**.
- Dukungan **2FA (TOTP)** opsional, audit aktivitas login, dan pemantauan keamanan.

---

## 🔐 Keamanan

- Password di-hash menggunakan `password_hash()` (bcrypt).
- Query database menggunakan **prepared statement**.
- Proteksi **CSRF token** pada form POST dan escaping output untuk mencegah XSS.
- Pembatasan akses berbasis peran (*role-based access control*) dan validasi status akun aktif.
- Pembatasan percobaan login (*rate limiting*) serta dukungan 2FA untuk akun admin.

---

## REST API (Tugas 3 — Laravel 12 + Sanctum)

Folder `api-laravel/` berisi REST API modul **Menu** untuk web E-Kantin ini. API memakai database MySQL `e_kantin` yang sama dengan web, sehingga data menu yang diubah lewat API langsung tampil di web (`kantin/menu.php`) dan sebaliknya.

- Dokumentasi endpoint: `api-laravel/API_DOCUMENTATION.md`
- Panduan menjalankan & menguji: `api-laravel/README.md`
- Bukti pengujian: `api-laravel/bukti-tes-api.txt` (23/23 skenario lulus)
- Koleksi Postman: `api-laravel/E-Kantin_Menu_API.postman_collection.json`

Menjalankan API (terminal):

```powershell
cd api-laravel
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve --port=8001
```

Uji otomatis: double-click `api-laravel\jalankan-tes-api.bat` atau jalankan:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\api-laravel\tes-api.ps1
```

Endpoint publik: `http://127.0.0.1:8001/api/menus`

---
## 🚀 Cara Menjalankan (Lokal)

### Opsi A — XAMPP
1. Pastikan **Apache** dan **MySQL** berjalan di XAMPP Control Panel.
2. Salin folder proyek ini ke `C:\xampp\htdocs\E-KANTIN`.
3. Buka browser dan akses `http://localhost/E-KANTIN`.

### Opsi B — PHP Built-in Server
```bash
cd E-KANTIN
php -S localhost:8000 tools/router.php
```
Lalu buka `http://localhost:8000` di browser.

### Konfigurasi Database
Sesuaikan konfigurasi koneksi database pada `config.local.php` (atau melalui environment variable `EKANTIN_DB_HOST`, `EKANTIN_DB_NAME`, `EKANTIN_DB_USER`, `EKANTIN_DB_PASS`).

---

## ⚠️ Catatan Produksi

Jika aplikasi dijalankan di server publik:
- Pastikan `APP_DEBUG` dan `APP_DEMO` bernilai `false`.
- Gunakan user database khusus dengan hak akses minimal (hindari memakai `root`).
- Aktifkan **HTTPS** dan pastikan file konfigurasi serta `.sql` tidak dapat diakses publik.
- Aktifkan **2FA** untuk seluruh akun admin.
