# ✅ Checklist Produksi E-Kantin

Gunakan dokumen ini sebelum dan sesudah upload ke hosting. Centang satu per satu.

---

## 1. Sebelum upload (di komputer lokal)

- [ ] Pastikan aplikasi sudah diuji di database terpisah, bukan database produksi.
- [ ] Buat paket rilis bersih:
  ```powershell
  powershell -ExecutionPolicy Bypass -File tools/build-release.ps1
  ```
  Hasil ada di `dist/e-kantin-<tanggal>.zip`. Gunakan ZIP **terbaru**, dan jangan upload folder project mentah.
- [ ] Pastikan ZIP **tidak** berisi:
  - `config.local.php`
  - `database.demo.sql` (tidak boleh ada akun demo di produksi)
  - `backup-mockup/`, `.vscode/`
  - `cloudflared.exe`, `share-internet.ps1`, `share-lan.ps1`, `serve-edge.ps1`, `stop-server.ps1`
  - file launcher `.bat`
  - gambar lama di `uploads/menu/`
- [ ] Siapkan data hosting:
  - Host database (mis. `localhost` atau `127.0.0.1`)
  - Nama database
  - User database khusus (bukan `root`)
  - Password database
  - Email + password admin pertama

---

## 2. Di hosting

- [ ] Upload ZIP lalu ekstrak ke folder aplikasi (mis. `public_html/e-kantin` atau `htdocs/e-kantin`).
- [ ] Pastikan `uploads/menu` bisa ditulis oleh web server.
- [ ] Pastikan `config.local.php` **belum ada** (akan dibuat oleh bootstrap).
- [ ] Jalankan bootstrap dari SSH/terminal hosting:
  ```bash
  php tools/setup-production.php
  ```
  Script akan:
  1. Menulis `config.local.php` dengan `APP_DEBUG=false`, `APP_DEMO=false`.
  2. Membuat database bila belum ada + mengimpor `database.sql`.
  3. Menjalankan migrasi.
  4. Membuat admin pertama.
  5. Opsional menonaktifkan akun demo (`--remove-demo`).

  Jika hosting tidak menyediakan CLI: import `database.sql` lewat phpMyAdmin, lalu buat `config.local.php` manual dari `config.local.example.php`, dan buat admin lewat `tools/create-admin.php` di komputer lokal yang terhubung ke DB hosting (bila diizinkan).

- [ ] Jika database lama masih berisi akun demo:
  ```bash
  php tools/remove-demo.php
  ```
- [ ] Verifikasi login admin berhasil.

---

## 3. Verifikasi keamanan (wajib)

Buka dari browser. Semua URL berikut **harus 404 / tidak bisa diunduh**:

- [ ] `/config.local.php`
- [ ] `/database.sql`
- [ ] `/database.demo.sql` (jika masih ada)
- [ ] `/includes/functions.php`
- [ ] `/tools/migrate.php`
- [ ] `/tools/setup-production.php`
- [ ] `/deploy/nginx.example.conf`
- [ ] `/backup-mockup/`
- [ ] `/.vscode/`

Cek juga:

- [ ] `APP_DEBUG=false` → error database tidak menampilkan detail SQL.
- [ ] `APP_DEMO=false` → instalasi baru tanpa akun demo.
- [ ] Halaman `/admin/login.php` bisa dibuka, tetapi `/admin/index.php` tanpa login diarahkan ke login.
- [ ] Login 5x salah → muncul pesan tunggu 60 detik.
- [ ] Menu **Pusat Keamanan** muncul untuk admin, menampilkan skor pertahanan dan daftar IP gagal login.
- [ ] Buka `/?q=1%20UNION%20SELECT%20password%20FROM%20users` → muncul di panel **Serangan ke aplikasi**, lalu hapus log uji dari database.
- [ ] Blokir IP dari Pusat Keamanan berhasil, lalu **Buka blokir** mengembalikan akses.
- [ ] Menu **Pusat Keamanan → Pengaturan 2FA** bisa diaktifkan.
- [ ] Menu **Riwayat Login** menampilkan catatan login, IP, dan perangkat.
- [ ] Coba login dengan email acak → catatan muncul dan ditandai **mencurigakan**.
- [ ] Ekspor **Excel** dan **CSV** dari halaman Riwayat Login berhasil diunduh.

---

## 4. HTTPS & header

- [ ] Pasang sertifikat SSL (Let's Encrypt / hosting).
- [ ] Paksa redirect HTTP → HTTPS di panel hosting / Nginx / Apache.
- [ ] Jika di belakang reverse proxy dan HTTPS tidak terdeteksi, tambahkan di `config.local.php`:
  ```php
  define('APP_FORCE_HTTPS', true);
  ```
- [ ] Verifikasi header dengan `curl -I https://domainmu.com/`:
  - `X-Content-Type-Options: nosniff`
  - `X-Frame-Options: SAMEORIGIN`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Strict-Transport-Security` (setelah HTTPS aktif)
  - Cookie session memiliki `Secure`

---

## 5. Cron / Task Scheduler

Pesanan `menunggu` yang tidak dibayar menahan stok. Jalankan pembersih tiap 30 menit.

**Linux (crontab):**
```cron
*/30 * * * * cd /path/ke/e-kantin && /usr/bin/php tools/expire-orders.php --hours=2 >> /var/log/e-kantin-expire.log 2>&1
```

**Windows (Task Scheduler):**
```powershell
powershell -ExecutionPolicy Bypass -Command "cd 'C:\path\ke\e-kantin'; php tools/expire-orders.php --hours=2"
```

- [ ] Uji dulu: `php tools/expire-orders.php --hours=2 --dry-run`
- [ ] Pastikan log tidak berisi error.
- [ ] Pastikan stok kembali saat pesanan kedaluwarsa.

**Ringkasan login harian (opsional, disarankan):**
```cron
0 21 * * * cd /path/ke/e-kantin && /usr/bin/php tools/login-digest.php >> /var/log/e-kantin-login.log 2>&1
```

- [ ] Uji `php tools/login-digest.php --dry-run`.
- [ ] Pastikan email ringkasan + lampiran CSV diterima.

Contoh lengkap ada di `deploy/cron.example`.

---

## 6. Backup

- [ ] Backup database harian (mis. `mysqldump` + `gzip`).
- [ ] Backup folder `uploads/` harian.
- [ ] Simpan backup di lokasi berbeda dari server.
- [ ] Uji restore minimal sekali.
- [ ] Jangan simpan file backup di folder publik (`public_html`).

Contoh perintah ada di `deploy/cron.example`.

**Backup lokal satu perintah (Windows/XAMPP):**
```powershell
powershell -ExecutionPolicy Bypass -File tools/backup.ps1
```
Hasil ada di `backups/e-kantin-backup-<tanggal>.zip` (berisi `database.sql` + `uploads.zip`). Folder `backups/` sudah diblokir dari akses web.

- [ ] Simpan backup di luar server/web root.
- [ ] Uji restore minimal sekali.

---

## 7. Setelah online

- [ ] Pastikan jam server sinkron (NTP) sebelum mengaktifkan 2FA.
- [ ] Isi `MAIL_*` dan `LOGIN_ALERT_EMAIL` di `config.local.php`, lalu uji kirim ringkasan dari menu **Riwayat Login**.
- [ ] Cek menu **Pengguna** tidak berisi akun demo (`@ekantin.test`).
- [ ] Uji pendaftaran pengelola kantin di `/daftar-kantin.php` (kantin lama & pengajuan kantin baru), lalu setujui lewat **Pengguna → Aktifkan** atau **Pengajuan → Setujui**.
- [ ] Login admin → **Pusat Keamanan** → **Pengaturan 2FA** → aktifkan 2FA.
- [ ] Simpan kode pemulihan 2FA di tempat aman (hanya tampil sekali).
- [ ] Ganti password admin default.
- [ ] Buat akun pengelola kantin dan tautkan ke kantin.
- [ ] Hapus akun/percobaan yang tidak dipakai.
- [ ] Cek laporan dan ekspor CSV.
- [ ] Uji alur siswa: daftar → pesan → batal (stok kembali).
- [ ] Uji alur kantin: terima → proses → siap → selesai → lunas.
- [ ] Pantau `error_log` hosting beberapa hari pertama.

---

## 8. Rollback darurat

Jika update bermasalah:

1. Simpan salinan folder aplikasi lama sebelum upload.
2. Simpan dump database sebelum migrasi:
   ```bash
   mysqldump -u USER -p NAMA_DB > backup-sebelum-migrasi.sql
   ```
3. Jika perlu kembali: restore folder lama + restore dump database.
4. `tools/migrate.php` bersifat idempotent dan tidak menghapus data, tetapi **backup tetap wajib**.

---

## 9. Opsional (pengerasan tambahan)

- [ ] Rate limit login di Nginx/Apache atau Cloudflare.
- [ ] `display_errors=Off` dan `log_errors=On` di `php.ini`.
- [ ] Matikan directory listing (`Options -Indexes` sudah ada di `.htaccess`).
- [ ] Batasi akses `wp-admin`/panel lain yang tidak dipakai.
- [ ] Ganti `session.gc_maxlifetime` sesuai kebijakan.
- [ ] Aktifkan monitoring uptime.

---

## Perintah ringkas

```bash
# Buat paket rilis (lokal, Windows)
powershell -ExecutionPolicy Bypass -File tools/build-release.ps1

# Bootstrap produksi (server)
php tools/setup-production.php --remove-demo

# Migrasi manual (server)
php tools/migrate.php

# Nonaktifkan demo
php tools/remove-demo.php

# Pemulihan 2FA darurat
php tools/disable-2fa.php --email=admin@domain.com

# Pesanan kedaluwarsa
php tools/expire-orders.php --hours=2 --dry-run
php tools/expire-orders.php --hours=2

# Ringkasan login harian
php tools/login-digest.php --dry-run
php tools/login-digest.php
```
