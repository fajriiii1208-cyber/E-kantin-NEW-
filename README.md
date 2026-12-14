# 🍱 E-Kantin

Aplikasi web pemesanan makanan kantin kampus dengan **3 peran**: siswa, pengelola kantin, dan admin. Dibuat dengan **PHP native + MySQL**, tanpa framework, sehingga cocok untuk proyek kuliah, tugas akhir, atau prototipe kantin digital.

![Stack](https://img.shields.io/badge/PHP-8.x-777bb4) ![Database](https://img.shields.io/badge/MySQL-MariaDB-4479a1) ![License](https://img.shields.io/badge/use-local%20project-orange)

---

## ✨ Fitur

### 🎓 Siswa
- Lihat semua menu dari seluruh kantin, dengan pencarian, filter kategori/kantin, dan urutan harga.
- Keranjang belanja (bisa berisi menu dari beberapa kantin sekaligus).
- Checkout dengan metode **Tunai** atau **QRIS**, plus catatan khusus untuk kantin.
- Pesanan otomatis dipecah per kantin.
- Lacak status pesanan: **Menunggu → Diproses → Siap diambil → Selesai**.
- Batalkan pesanan selama masih menunggu (stok otomatis dikembalikan).
- Riwayat pesanan dan detail pembayaran.
- Registrasi akun mandiri.

### 👩‍🍳 Pengelola Kantin
- Dashboard statistik: pesanan hari ini, omzet, pesanan menunggu, menu aktif.
- **Stok & ketersediaan**: perbarui jumlah porsi, tandai habis, aktif/nonaktifkan menu dengan sekali klik.
- Kelola pesanan: terima, proses, tandai siap, selesaikan, atau batalkan (pesanan yang sudah lunas harus di-refund manual).
- Tandai pembayaran lunas/belum lunas.
- CRUD menu: nama, deskripsi, kategori, harga, stok, emoji, status aktif.
- Atur profil kantin (nama, deskripsi, lokasi, buka/tutup).
- Menu terlaris dan ringkasan performa.
- Pendaftaran akun pengelola kantin lewat halaman publik, dengan persetujuan admin.

### 🛡️ Admin
- Portal admin difokuskan untuk **pengelolaan kantin**: Dashboard, Kantin, Pengajuan, Kategori, dan Laporan.
- Alat administrasi akun dan keamanan dipisah di menu **Sistem** (`/admin/sistem.php`).
- Kelola pengguna: tambah, edit, atur peran, reset password, hapus (dengan proteksi data).
- Kelola kantin + sekaligus buat akun pengelolanya.
- Kelola kategori menu.
- Laporan penjualan dengan filter tanggal, kantin, dan status.
- Ekspor laporan ke **CSV** (kompatibel Excel).
- **2FA (TOTP)** opsional memakai aplikasi authenticator, lengkap dengan kode pemulihan.

### 🔐 Keamanan dasar
- Password di-hash dengan `password_hash()` (bcrypt).
- Semua query memakai **prepared statement** (anti SQL injection).
- **CSRF token** pada seluruh form POST.
- Escape HTML pada semua output (anti XSS).
- Role guard di setiap halaman + akun nonaktif langsung ditolak saat login.
- Akun pengelola kantin hasil pendaftaran berstatus **nonaktif** sampai disetujui admin.
- **2FA TOTP untuk admin** (Google Authenticator/Authy) + kode pemulihan sekali pakai.
- **Riwayat login** lengkap (email, status, IP, perangkat) + deteksi penyusup: email tidak terdaftar, brute-force, dan login dari IP baru.
- **Pusat Keamanan** (`/admin/pusat-keamanan.php`): skor pertahanan, tren serangan 7 hari, IP paling sering gagal login, blokir/buka blokir IP, dan ekspor log serangan.
- **Blokir IP otomatis**: 50 kegagalan login dari satu IP dalam 15 menit → IP diblokir 6 jam (localhost dikecualikan).
- **Ekspor riwayat login ke Excel/CSV**, satu baris per percobaan login dengan email pemilik akun.
- **Notifikasi email** untuk aktivitas mencurigakan + ringkasan login harian.
- Transaksi database + validasi stok saat checkout/pembatalan.
- Riwayat audit: `pesanan_status_log`, `pembayaran`, dan `stok_mutasi`.
- Foreign key transaksi memakai `ON DELETE RESTRICT` agar data pesanan tidak ikut terhapus saat akun/kantin dihapus.
- Laporan dan dashboard memakai rentang tanggal yang bisa memanfaatkan index.

---

## 🚀 Cara Menjalankan

### Opsi A — XAMPP (disarankan)
1. Pastikan **Apache** dan **MySQL** sudah berjalan dari XAMPP Control Panel.
2. Salin folder proyek ini ke `C:\xampp\htdocs\E-KANTIN`.
3. Buka browser: **http://localhost/E-KANTIN**
4. Database `e_kantin` akan **dibuat otomatis** saat pertama kali dibuka. Data demo hanya dimuat jika `APP_DEMO=true`; secara default `config.local.php` di proyek ini mematikan data demo sehingga semua pengguna harus mendaftar sendiri.

> Jika ingin membuat database manual: buat database `e_kantin`, lalu import `database.sql` melalui phpMyAdmin. Setelah itu buat admin pertama dengan `php tools/create-admin.php`.

### Opsi B — PHP built-in server
```bash
cd E-KANTIN
php -S localhost:8000 tools/router.php
```
Lalu buka **http://localhost:8000**.

> Router `tools/router.php` wajib dipakai saat memakai `php -S`. Router ini memblokir akses langsung ke `config.php`, `database.sql`, folder `tools`/`includes`, dan file sensitif lain yang biasanya sudah ditutup oleh `.htaccess` di Apache.

### Opsi C — Launcher Microsoft Edge (paling cepat)
1. Klik dua kali **`jalankan-edge.bat`**.
2. Launcher otomatis menyalakan server PHP, mengecek MySQL, lalu membuka aplikasi di **Microsoft Edge**.
3. Server berjalan di jendela **“E-Kantin Server”**. Tutup jendela itu (atau klik dua kali **`hentikan-server.bat`**) untuk mematikan server.

Pilihan tambahan:

```bat
jalankan-edge.bat -Port 8090   :: pilih port lain
jalankan-edge.bat -Lan         :: bisa dibuka dari HP/laptop lain di Wi-Fi yang sama
```

> Launcher mencari `php.exe` dari XAMPP/Laragon/WAMP/PATH. Jika MySQL belum jalan, akan muncul peringatan dan aplikasi menampilkan halaman bantuan koneksi database.

### Membagikan link ke perangkat/orang lain

Alamat `http://127.0.0.1:8080` **hanya bisa dibuka di komputer sendiri**. Untuk dibagikan, gunakan salah satu:

**A. Satu Wi-Fi (LAN) — `bagikan-lan.bat`**
1. Klik dua kali **`bagikan-lan.bat`**.
2. Izinkan permintaan Administrator bila muncul (untuk membuka Windows Firewall).
3. Link seperti `http://10.83.25.178:8080/` akan tampil dan otomatis tersalin ke clipboard.
4. Kirim link itu ke HP/laptop lain yang terhubung ke Wi-Fi yang sama, lalu buka dengan Edge.

**B. Internet / siapa saja — `bagikan-internet.bat`**
1. Klik dua kali **`bagikan-internet.bat`** (butuh internet).
2. Saat pertama kali, `cloudflared.exe` diunduh otomatis ke folder `tools/`.
3. Link publik seperti `https://xxxx.trycloudflare.com` akan tampil dan tersalin ke clipboard.
4. Link bisa dibuka dari jaringan mana pun, tetapi **berubah setiap kali dijalankan ulang** dan hanya aktif selama jendela server + tunnel terbuka.

> ⚠️ Sebelum membagikan link publik, jalankan `php tools/create-admin.php` lalu `php tools/remove-demo.php`. Jangan biarkan akun demo aktif saat link bisa diakses orang lain.
> Hentikan semuanya dengan **`hentikan-server.bat`** (server lokal + link publik).

### Konfigurasi database
Default (XAMPP): host `127.0.0.1`, user `root`, password kosong, database `e_kantin`.
Ubah di `config.php` atau lewat environment variable:

```
EKANTIN_DB_HOST, EKANTIN_DB_NAME, EKANTIN_DB_USER, EKANTIN_DB_PASS
```

### Kontak Customer Service (CS)

Nomor WhatsApp CS sudah dihapus dan tombolnya disembunyikan. Kanal bantuan akan diganti dengan bot, jadi untuk sementara halaman `bantuan.php` hanya berisi panduan dan FAQ.

Helper `cs_whatsapp_link()` masih tersedia di `includes/functions.php` jika suatu saat kanal WhatsApp dipakai lagi.

### Instalasi produksi tanpa data demo

1. Set `APP_DEMO=false` di `config.local.php` (atau environment `EKANTIN_DEMO=false`).
2. Import `database.sql` — file ini hanya berisi skema, tanpa akun/pesanan contoh.
3. Buat admin pertama:
   ```bash
   php tools/create-admin.php --email=admin@domain.com --name="Admin Utama"
   ```
4. Jika database lama masih berisi akun demo:
   ```bash
   php tools/remove-demo.php
   ```

`create-admin.php` dan `remove-demo.php` hanya bisa dijalankan dari CLI dan tidak bisa diakses lewat browser.

### Pesanan kedaluwarsa (opsional, disarankan)

Pesanan berstatus `menunggu` yang belum dibayar akan menahan stok. Jalankan pembersih otomatis dari cron/Task Scheduler:

```bash
php tools/expire-orders.php --hours=2
```

- Hanya pesanan `menunggu` + `belum` bayar yang dibatalkan; pesanan yang sudah diproses tidak disentuh.
- Stok dikembalikan dengan logika yang sama seperti pembatalan manual.
- Uji dulu dengan `--dry-run`, lalu jadwalkan tiap 30 menit, misalnya:
  `0,30 * * * * cd /path/e-kantin && php tools/expire-orders.php --hours=2`

### Migrasi database lama

Jika database sudah pernah dibuat dengan versi sebelumnya, jalankan migrasi dari terminal:

```bash
php tools/migrate.php
```

Migrasi ini bersifat idempotent (aman dijalankan ulang), hanya menambah kolom/tabel/index/constraint, dan tidak menghapus data. File migrasi menolak akses lewat browser dan seluruh query-nya memakai prepared statement atau identifier statis.

### Deploy cepat (ringkas)

1. Buat paket rilis bersih di komputer lokal:
   ```powershell
   powershell -ExecutionPolicy Bypass -File tools/build-release.ps1
   ```
   ZIP ada di `dist/` dan sudah **tanpa** file dev (`cloudflared.exe`, `.vscode`, `backup-mockup`, `config.local.php`, data demo).
2. Upload ZIP ke hosting lalu ekstrak.
3. Jalankan bootstrap dari terminal hosting:
   ```bash
   php tools/setup-production.php --remove-demo
   ```
   Script ini menulis `config.local.php` (`APP_DEBUG=false`, `APP_DEMO=false`), membuat database + skema, menjalankan migrasi, dan membuat admin pertama.
4. Ikuti **`PRODUCTION_CHECKLIST.md`** sampai selesai.

### Checklist hosting aman

1. **Jangan pakai akun `root`.** Buat user database khusus dengan izin `SELECT, INSERT, UPDATE, DELETE`. Izin `CREATE/ALTER` hanya diperlukan saat migrasi pertama.
2. Jalankan `php tools/migrate.php` sekali dari SSH/terminal hosting. Jika hosting tidak menyediakan CLI, import `database.sql` untuk instalasi baru, lalu buat admin lewat phpMyAdmin (isi tabel `users` dengan password `password_hash`).
3. Set `APP_DEBUG=false` dan `APP_DEMO=false` di `config.local.php` agar detail error tidak tampil dan data demo tidak dibuat.
4. **Buat admin sendiri, lalu nonaktifkan akun demo**:
   ```bash
   php tools/create-admin.php --email=admin@domain.com
   php tools/remove-demo.php
   ```
5. Aktifkan **HTTPS** dan pastikan cookie session memakai `Secure`.
6. Jika memakai **Nginx**, salin `deploy/nginx.example.conf` lalu sesuaikan `server_name`, `root`, dan `fastcgi_pass`. `.htaccess` tidak berlaku di Nginx.
7. User database khusus bisa dibuat dengan contoh `deploy/database-user.example.sql`, dan konfigurasi produksi dengan menyalin `config.local.example.php` menjadi `config.local.php`.
8. Pastikan folder `uploads/menu` bisa ditulis, tetapi **tidak boleh mengeksekusi PHP**.
9. Backup database dan folder `uploads` secara berkala, lalu uji restore.
10. Hapus folder `backup-mockup`, folder `deploy`, file launcher/tunnel, dan `cloudflared.exe` dari server produksi jika tidak dipakai.
11. Jadwalkan `php tools/expire-orders.php --hours=2` agar pesanan `menunggu` yang tidak dibayar tidak menahan stok.
12. Pastikan `config.local.php` dan file `.sql` tidak bisa diunduh. Aturan `.htaccess`/Nginx sudah disediakan, tetapi tetap verifikasi dari browser.
13. Setelah login sebagai admin, buka **Sistem → Pusat Keamanan** → **Pengaturan 2FA**, lalu aktifkan **2FA**.
14. Isi `MAIL_*` + `LOGIN_ALERT_EMAIL` di `config.local.php`, lalu uji `php tools/login-digest.php --dry-run` dan pengiriman sebenarnya. Jika tidak memakai email, riwayat login tetap bisa diekspor manual dari menu **Riwayat Login**.
15. Jadwalkan `php tools/login-digest.php` tiap malam agar ringkasan login masuk ke email admin.

### Mengaktifkan 2FA untuk admin

1. Masuk ke Portal Admin, lalu buka **Sistem → Pusat Keamanan** → **Pengaturan 2FA**.
2. Klik **Aktifkan 2FA**, pindai QR dengan aplikasi authenticator (Google Authenticator, Authy, Microsoft Authenticator).
3. Masukkan kode 6 digit untuk konfirmasi.
4. **Simpan kode pemulihan** yang ditampilkan — kode hanya muncul sekali dan berguna jika perangkat hilang.
5. Pastikan **jam server sinkron (NTP)**. Kode TOTP bergantung pada waktu; jam yang meleset membuat kode ditolak.

Saat 2FA aktif, login admin meminta password lalu kode 6 digit. Jika perangkat **dan** semua kode pemulihan hilang, matikan 2FA lewat CLI:

```bash
php tools/disable-2fa.php --email=admin@domain.com
```

Library QR disimpan lokal di `assets/qrcode.min.js`, sehingga secret TOTP tidak pernah dikirim ke layanan pihak ketiga.

---

## 🔑 Akun Pertama & Pendaftaran Pengelola Kantin

Instalasi produksi **tidak berisi akun demo**. Admin pertama dibuat lewat:

```bash
php tools/setup-production.php --remove-demo
```

Pengelola kantin mendaftar sendiri lewat halaman:

```
/daftar-kantin.php
```

Alurnya:

1. Calon pengelola membuka `/daftar-kantin.php` lalu memilih salah satu:
   - **Kantin sudah terdaftar** — pilih kantin dari daftar.
   - **Ajukan kantin baru** — isi nama, lokasi, dan deskripsi kantin.
2. Jika memilih kantin yang sudah ada, akun tersimpan dengan status **nonaktif** (menunggu persetujuan).
3. Jika mengajukan kantin baru, data masuk ke menu **Pengajuan** milik admin.
4. Admin login:
   - **Sistem → Pengguna** → **Aktifkan** untuk pendaftar kantin lama.
   - Menu **Pengajuan** → **Setujui** untuk kantin baru; kantin dan akun pengelola langsung dibuat dan aktif.
5. Setelah aktif, pengelola bisa login di `/admin/login.php`.

Data contoh `database.demo.sql` hanya untuk pengembangan lokal, **tidak disertakan** dalam paket rilis, dan tidak boleh diupload ke hosting.

---

## 🛡️ Pusat Keamanan

Buka **Pusat Keamanan** (`/admin/pusat-keamanan.php`) untuk memantau dan menindak serangan:

- **Skor pertahanan** — cek otomatis: debug mati, demo mati, 2FA, HTTPS, user database, proteksi `.htaccess`, router internal, upload PHP, cookie HttpOnly, header keamanan, dan backup.
- **Login gagal & mencurigakan** — rekap 24 jam / 7 hari, IP dan email yang paling sering diserang.
- **Serangan aplikasi** — deteksi SQL injection, XSS, path traversal, probing file sensitif (`.env`, `wp-config`, `phpmyadmin`), command injection, dan User-Agent scanner.
- **Blokir IP** — manual (1 jam / 24 jam / 7 hari / permanen) atau otomatis untuk brute force login (50 gagal / 15 menit → 6 jam).
- **Ekspor CSV** — log login dan log serangan aplikasi bisa diunduh terpisah.
- **Halaman 403** — IP yang diblokir langsung ditolak sebelum aplikasi diproses, dan setiap hit dihitung.

> Monitor hanya mencatat pola serangan; pemblokiran otomatis hanya untuk brute force login agar tidak salah memblokir pengguna biasa. Localhost dan IP admin yang sedang dipakai tidak bisa diblokir dari UI.

### Notifikasi email & WhatsApp (opsional)

Login aplikasi **tidak** membutuhkan email atau WhatsApp — cukup email + password. Notifikasi otomatis hanya tambahan.

- **Email**: isi `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD` (App Password Gmail), `MAIL_FROM`, dan `LOGIN_ALERT_EMAIL` di `config.local.php`.
- **WhatsApp**: daftarkan nomor di [Fonnte](https://fonnte.com), lalu isi `WA_TOKEN` dan `WA_ALERT_NUMBER`.
- Jika diaktifkan, peringatan login mencurigakan dikirim otomatis ke kanal tersebut.

---

## 🔑 Lupa Password & Lupa Akun

- **`/lupa-password.php`** — pengguna memasukkan email. Sistem membuat token reset berlaku **60 menit**, disimpan sebagai hash dan hanya bisa dipakai sekali.
- **`/lupa-akun.php`** — pengguna memasukkan **nama lengkap + nomor HP** yang dipakai saat mendaftar. Jika cocok, sistem mengirim email akun ke alamat terdaftar.
- **`/reset-password.php?token=...`** — formulir password baru. Token yang sudah dipakai atau kedaluwarsa otomatis ditolak.
- **Sistem → Pemulihan** (`/admin/pemulihan-akun.php`) — antrean permintaan. Jika `MAIL_*` aktif, email terkirim otomatis. Jika belum, admin menekan **Buat link** lalu mengirim tautan reset secara manual.
- Permintaan dibatasi **5 per 15 menit per IP** dan **3 per jam per email** untuk mencegah penyalahgunaan.

> Respons halaman selalu sama, baik email/akun ditemukan maupun tidak, agar daftar akun tidak bisa ditebak.

## 🕵️ Riwayat Login, Deteksi Penyusup & Email

Setiap percobaan login dicatat ke tabel `login_history` (disimpan 180 hari): waktu, **email pemilik akun**, nama, peran, portal, status, alasan, IP, dan perangkat.

### Halaman admin

Buka **Sistem → Riwayat Login** (`/admin/login-history.php`). Halaman ini menampilkan:

- Login berhasil, gagal, diblokir, logout, dan verifikasi 2FA.
- Filter email/nama, IP, status, portal, rentang tanggal, dan “hanya mencurigakan”.
- Tombol **Excel** dan **CSV** — satu baris per percobaan login, kolom email selalu terisi.

### Kapan dianggap mencurigakan

- Email yang dicoba **tidak terdaftar**.
- **≥5 percobaan gagal** dari IP atau untuk akun yang sama dalam 15 menit.
- **≥3 kode 2FA salah** untuk akun yang sama dalam 15 menit.
- Login **berhasil dari IP yang belum pernah dipakai** akun tersebut (dicek 90 hari).
- Percobaan saat akses sedang diblokir (throttle).

Aktivitas mencurigakan memicu banner di dashboard admin dan (jika email aktif) peringatan otomatis. Email dibatasi maksimal sekali per 10 menit agar tidak membanjiri inbox.

### Mengaktifkan email (contoh Gmail)

Tambahkan ke `config.local.php`:

```php
define('MAIL_TRANSPORT', 'smtp');
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_ENCRYPTION', 'tls');
define('MAIL_USERNAME', 'akun@gmail.com');
define('MAIL_PASSWORD', 'app-password-16-digit'); // App Password, bukan password Gmail biasa
define('MAIL_FROM', 'akun@gmail.com');
define('MAIL_FROM_NAME', 'E-Kantin');
define('LOGIN_ALERT_EMAIL', 'admin@gmail.com'); // penerima peringatan & ringkasan
```

> Buat **App Password** di akun Google (keamanan → verifikasi 2 langkah → sandi aplikasi). Jangan memakai password login Gmail.

Tanpa konfigurasi email, riwayat tetap dicatat dan bisa diekspor manual. Tombol **Kirim ringkasan hari ini** juga tersedia di halaman Riwayat Login.

### Ringkasan login harian

```bash
php tools/login-digest.php --dry-run            # lihat dulu di terminal
php tools/login-digest.php                      # kirim ke LOGIN_ALERT_EMAIL
php tools/login-digest.php --date=2026-12-05    # tanggal tertentu
php tools/login-digest.php --suspicious         # hanya yang mencurigakan
```

Email berisi tabel HTML + lampiran CSV siap dibuka di Excel. Jadwalkan tiap malam lewat cron:

```cron
0 21 * * * cd /var/www/e-kantin && /usr/bin/php tools/login-digest.php >> /var/log/e-kantin-login.log 2>&1
```

### Catatan

- Di belakang reverse proxy (Cloudflare/nginx), aktifkan `define('TRUST_PROXY_HEADERS', true);` agar IP asli yang dicatat. Jangan aktifkan jika tidak memakai proxy.
- Ekspor CSV memakai BOM UTF-8 dan mengamankan sel yang diawali `=`, `+`, `-`, `@` (formula injection).
- Hapus/bersihkan riwayat lama otomatis setelah 180 hari.

---

## 🧭 Alur Singkat

0. Calon **pengelola kantin** daftar di `/daftar-kantin.php` — pilih kantin yang sudah ada (aktifkan lewat menu **Pengguna**) atau ajukan kantin baru (setujui lewat menu **Pengajuan**).
1. **Siswa** login → pilih menu → tambah ke keranjang → checkout (tunai/QRIS).
2. **Pengelola kantin** melihat pesanan masuk → terima & proses → tandai siap.
3. Siswa mengambil pesanan dengan menunjukkan kode, lalu kantin menandai **Selesai** dan **Lunas**.
4. **Admin** memantau seluruh transaksi lewat laporan dan bisa mengekspor CSV.

Kode pesanan berformat `EK` + tanggal + 6 karakter acak, contoh: `EK261102A1C122`.

---

## 📁 Struktur Folder

```
E-KANTIN/
├── index.php               # Katalog menu (publik & siswa)
├── login.php               # Masuk
├── register.php            # Daftar siswa
├── daftar-kantin.php       # Pendaftaran pengelola kantin (perlu approval admin)
├── logout.php
├── keranjang.php           # Keranjang + checkout
├── pesanan.php             # Daftar & detail pesanan siswa
├── akun.php                # Profil & ganti password
├── config.php              # Koneksi DB, session, base URL
├── config.local.example.php # Contoh konfigurasi produksi
├── PRODUCTION_CHECKLIST.md # Checklist upload & verifikasi hosting
├── database.sql            # Skema database (tanpa data demo)
├── database.demo.sql       # Data contoh lokal (tidak ikut paket rilis)
├── includes/
│   ├── functions.php       # Helper, auth, CSRF, keranjang
│   ├── totp.php            # Mesin TOTP/2FA + kode pemulihan
│   ├── login_history.php   # Riwayat login, deteksi penyusup, ekspor
│   ├── security_monitor.php # Deteksi SQLi/XSS/traversal/scanner
│   ├── mailer.php          # Kirim email via SMTP/mail()
│   ├── header.php          # Layout atas + navigasi
│   └── footer.php
├── kantin/                 # Area pengelola kantin
│   ├── index.php           # Dashboard
│   ├── pesanan.php         # Kelola pesanan
│   ├── stok.php            # Stok & ketersediaan menu
│   ├── menu.php            # CRUD menu
│   └── profil.php          # Profil kantin
├── admin/                  # Area administrator
│   ├── index.php           # Dashboard
│   ├── pengguna.php        # Kelola akun
│   ├── kantin.php          # Kelola kantin
│   ├── pengajuan-kantin.php # Setujui/tolak pengajuan kantin baru
│   ├── kategori.php        # Kelola kategori
│   ├── laporan.php         # Laporan + ekspor CSV
│   ├── pusat-keamanan.php  # Monitor serangan + blokir IP + skor pertahanan
│   ├── keamanan.php        # Pengaturan 2FA admin
│   ├── login-history.php   # Riwayat login + deteksi penyusup
│   ├── login-history-export.php # Ekspor Excel/CSV riwayat login
│   └── 2fa.php             # Verifikasi kode saat login
├── assets/
│   ├── style.css           # Design system & responsive
│   ├── app.js              # Interaksi UI
│   └── qrcode.min.js       # Generator QR lokal untuk 2FA
├── jalankan-edge.bat       # Launcher: nyalakan server + buka Edge
├── bagikan-lan.bat         # Link untuk perangkat di Wi-Fi yang sama
├── bagikan-internet.bat    # Link publik lewat Cloudflare Tunnel
├── hentikan-server.bat     # Hentikan server lokal + link publik
├── tools/
│   ├── serve-edge.ps1      # Logika launcher (deteksi PHP/port, buka Edge)
│   ├── share-lan.ps1       # Membuat link LAN + aturan firewall
│   ├── share-internet.ps1  # Membuat link publik (cloudflared)
│   ├── stop-server.ps1     # Menghentikan server & tunnel
│   ├── server-console.bat  # Jendela konsol server PHP
│   ├── tunnel-console.bat  # Jendela konsol Cloudflare Tunnel
│   ├── migrate.php         # Migrasi database (CLI)
│   ├── setup-production.php # Bootstrap produksi: config, DB, migrasi, admin (CLI)
│   ├── create-admin.php    # Buat admin pertama (CLI)
│   ├── remove-demo.php     # Nonaktifkan akun demo (CLI)
│   ├── disable-2fa.php     # Pemulihan darurat: matikan 2FA (CLI)
│   ├── expire-orders.php   # Batalkan pesanan menunggu yang kedaluwarsa (CLI)
│   ├── login-digest.php    # Kirim ringkasan login harian ke email (CLI)
│   ├── build-release.ps1   # Buat ZIP rilis tanpa file dev
│   ├── backup.ps1          # Backup database + uploads (Windows)
│   ├── router.php          # Proteksi saat memakai php -S
│   └── cloudflared.exe     # Diunduh otomatis saat pertama kali
├── deploy/                 # Contoh Nginx, user database, cron
└── backup-mockup/          # File mockup lama (cadangan)
```

---

## 🧪 Reset Data Demo

Data demo hanya dibuat ulang jika `APP_DEMO=true`. Di localhost, hapus database lalu buka aplikasi kembali:

```sql
DROP DATABASE e_kantin;
```

Atau lewat phpMyAdmin: pilih database `e_kantin` → **Drop** → buka ulang `http://localhost/E-KANTIN`.

Untuk mengisi data demo ke database yang sudah ada tanpa menghapus skema, import `database.demo.sql` lewat phpMyAdmin. File ini hanya untuk lingkungan pengembangan dan akan gagal jika data demo sudah ada (primary key duplikat).

---

## 💾 Backup & Restore

Yang perlu dibackup ada **dua**: database dan folder `uploads/` (gambar menu).

### Backup lokal satu perintah (Windows/XAMPP)

```powershell
powershell -ExecutionPolicy Bypass -File tools/backup.ps1
```

Hasilnya di folder `backups/`:

```
backups/e-kantin-backup-20261204-193000.zip
├── database.sql   # dump lengkap (skema + data)
├── uploads.zip    # semua gambar menu
└── INFO.txt
```

Opsi yang bisa disesuaikan:

```powershell
powershell -ExecutionPolicy Bypass -File tools/backup.ps1 `
  -DbName e_kantin -DbUser root -DbPass "" -Port 3306 -Keep 14
```

- `-Keep 14` → simpan 14 backup terakhir, sisanya dihapus otomatis.
- `-Mysqldump "C:\xampp\mysql\bin\mysqldump.exe"` → jika `mysqldump` tidak terdeteksi.
- Folder `backups/` otomatis diblokir dari akses web lewat `.htaccess`/Nginx.

> **Penting:** simpan hasil backup di luar folder web/server (mis. Google Drive, hard disk eksternal). Backup berisi seluruh data pesanan dan pengguna.

### Backup lewat phpMyAdmin

1. Buka phpMyAdmin → pilih database `e_kantin`.
2. Tab **Export** → pilih **Quick** → format **SQL** → **Go**.
3. Unduh file `.sql`.
4. Backup folder `uploads/` dengan menyalinnya (compress ke ZIP).

### Backup di hosting (Linux)

Gunakan contoh cron di `deploy/cron.example`:

```cron
0 2 * * * cd /var/www/e-kantin && mysqldump ekantin_db | gzip > /var/backups/e-kantin/db-$(date +\%F).sql.gz
15 2 * * * cd /var/www/e-kantin && tar -czf /var/backups/e-kantin/uploads-$(date +\%F).tar.gz uploads
```

### Cara restore

1. **Database:** buat database kosong (atau kosongkan yang lama), lalu import `database.sql` dari file backup lewat phpMyAdmin/`mysql`.
   ```bash
   mysql -u USER -p NAMA_DB < database.sql
   ```
2. **Uploads:** ekstrak `uploads.zip` ke folder aplikasi sehingga menjadi `uploads/menu/...`.
3. Pastikan `config.local.php` sesuai dengan database tujuan.
4. Buka aplikasi, login, cek menu, pesanan, dan gambar.
5. Jika perlu, jalankan `php tools/migrate.php` untuk memastikan skema terbaru.

> Uji restore minimal sekali sebelum benar-benar dibutuhkan.

---

## 🛠️ Catatan Pengembangan

- Membutuhkan **PHP 8.0+** (menggunakan `match`, `str_starts_with`, dan tipe data modern).
- Tidak memakai framework/CDN, semua aset lokal sehingga aman dijalankan offline.
- Tampilan responsif untuk desktop, tablet, dan ponsel.
- Data stok berkurang saat checkout dan kembali saat pesanan dibatalkan.
- Riwayat pesanan menyimpan nama & harga menu saat transaksi, sehingga aman meski menu diubah/dihapus.

---

Dibuat untuk mempermudah antrean kantin kampus. Selamat mencoba! 🍜
