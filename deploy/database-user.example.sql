-- Contoh pembuatan user database khusus untuk E-Kantin (MySQL/MariaDB).
-- JANGAN memakai user root untuk aplikasi.
--
-- Jalankan sebagai admin database, misalnya:
--   mysql -u root -p < deploy/database-user.example.sql
--
-- Ganti 'GANTI_PASSWORD_KUAT' dengan password acak panjang.
-- Di cPanel/Plesk, buat user + database lewat panel, lalu beri izin yang sama.

-- 1) Database (lewati jika sudah dibuat lewat panel hosting)
CREATE DATABASE IF NOT EXISTS e_kantin
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

-- 2) User aplikasi (host 'localhost' untuk server yang sama)
CREATE USER IF NOT EXISTS 'ekantin_app'@'localhost'
    IDENTIFIED BY 'GANTI_PASSWORD_KUAT';

-- 3) Izin harian: cukup baca/tulis data
GRANT SELECT, INSERT, UPDATE, DELETE
    ON e_kantin.* TO 'ekantin_app'@'localhost';

-- 4) Izin sementara HANYA untuk migrasi pertama (php tools/migrate.php)
--    atau instalasi baru. Cabut lagi setelah selesai (langkah 6).
GRANT CREATE, ALTER, INDEX, REFERENCES
    ON e_kantin.* TO 'ekantin_app'@'localhost';

FLUSH PRIVILEGES;

-- 5) Setelah migrasi/instalasi selesai, jalankan:
-- REVOKE CREATE, ALTER, INDEX, REFERENCES
--     ON e_kantin.* FROM 'ekantin_app'@'localhost';
-- FLUSH PRIVILEGES;

-- 6) Verifikasi izin yang dimiliki:
-- SHOW GRANTS FOR 'ekantin_app'@'localhost';

-- Catatan:
-- - Aplikasi hanya butuh SELECT/INSERT/UPDATE/DELETE untuk operasi harian.
-- - Jangan beri izin FILE, PROCESS, SUPER, GRANT OPTION, atau akses ke database lain.
-- - Jika hosting memakai host selain localhost (mis. %, 127.0.0.1),
--   sesuaikan bagian '@localhost'.
