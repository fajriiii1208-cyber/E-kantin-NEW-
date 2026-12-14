<?php
declare(strict_types=1);

/**
 * Salin file ini menjadi "config.local.php" saat meng-upload ke hosting,
 * lalu isi dengan kredensial database dari panel hosting (cPanel/VPS).
 * Jangan pernah meng-commit config.local.php ke repositori publik.
 *
 * Gunakan user database khusus (bukan root) dengan izin harian:
 *   SELECT, INSERT, UPDATE, DELETE
 * Izin CREATE/ALTER/INDEX/REFERENCES hanya diperlukan saat migrasi.
 * Setelah migrasi selesai, izin DDL tersebut bisa dicabut.
 *
 * APP_DEMO=false mencegah pembuatan akun & data demo saat instalasi baru.
 * Buat admin pertama dengan: php tools/create-admin.php --email=admin@domain.com
 */

define('DB_HOST', 'localhost'); // contoh lain: '127.0.0.1;port=3306'
define('DB_NAME', 'nama_database_hosting');
define('DB_USER', 'user_database_hosting');
define('DB_PASS', 'password_database_hosting_yang_kuat');

// Wajib saat live: matikan detail error dan data demo.
define('APP_DEBUG', false);
define('APP_DEMO', false);

// Aktifkan jika HTTPS tidak terdeteksi otomatis (mis. di belakang reverse proxy).
// define('APP_FORCE_HTTPS', true);

/*
 * Notifikasi email (opsional, sangat disarankan).
 * Dipakai untuk peringatan login mencurigakan dan ringkasan login harian.
 * Contoh Gmail: aktifkan 2FA Google, lalu buat "App Password" 16 digit.
 * Jangan memakai password akun Gmail biasa.
 */
// define('MAIL_TRANSPORT', 'smtp');      // 'smtp' atau 'mail'
// define('MAIL_HOST', 'smtp.gmail.com');
// define('MAIL_PORT', 587);
// define('MAIL_ENCRYPTION', 'tls');      // 'tls' (587) atau 'ssl' (465)
// define('MAIL_USERNAME', 'akun@gmail.com');
// define('MAIL_PASSWORD', 'app-password-16-digit');
// define('MAIL_FROM', 'akun@gmail.com');
// define('MAIL_FROM_NAME', 'E-Kantin');
// define('LOGIN_ALERT_EMAIL', 'admin@gmail.com'); // penerima peringatan & ringkasan

/*
 * Notifikasi WhatsApp (opsional) melalui gateway Fonnte.
 * Buat device di https://fonnte.com, lalu salin token device ke WA_TOKEN.
 * Nomor tujuan boleh format 08xx atau 62xx.
 */
// define('WA_PROVIDER', 'fonnte');
// define('WA_TOKEN', 'token-device-fonnte');
// define('WA_ALERT_NUMBER', '081234567890');

// Hanya aktifkan jika aplikasi di belakang reverse proxy tepercaya (Cloudflare/nginx).
// Jika aktif, IP asli diambil dari X-Forwarded-For.
// define('TRUST_PROXY_HEADERS', true);
