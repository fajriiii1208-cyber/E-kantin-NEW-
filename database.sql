-- Skema E-Kantin (tanpa data contoh).
-- Data demo dipisahkan ke database.demo.sql dan hanya dimuat saat APP_DEMO=true.

CREATE TABLE IF NOT EXISTS kantin (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  deskripsi VARCHAR(255) DEFAULT NULL,
  lokasi VARCHAR(150) DEFAULT NULL,
  is_open TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_kantin_nama (nama),
  KEY idx_kantin_open (is_open, nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kategori (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(60) NOT NULL,
  ikon VARCHAR(10) NOT NULL DEFAULT '🍽️',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_kategori_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','kantin','siswa') NOT NULL DEFAULT 'siswa',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  totp_secret VARCHAR(64) DEFAULT NULL,
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  totp_recovery VARCHAR(1200) DEFAULT NULL,
  totp_last_slice BIGINT UNSIGNED DEFAULT NULL,
  totp_confirmed_at DATETIME DEFAULT NULL,
  no_hp VARCHAR(20) DEFAULT NULL,
  kantin_id INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_users_role_active (role, is_active),
  KEY idx_users_kantin_role (kantin_id, role),
  CONSTRAINT fk_users_kantin FOREIGN KEY (kantin_id) REFERENCES kantin(id) ON DELETE RESTRICT,
  CONSTRAINT chk_users_role_kantin CHECK (role <> 'kantin' OR kantin_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pengajuan_kantin (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_kantin VARCHAR(100) NOT NULL,
  deskripsi VARCHAR(255) DEFAULT NULL,
  lokasi VARCHAR(150) DEFAULT NULL,
  nama_pengelola VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  no_hp VARCHAR(20) DEFAULT NULL,
  password VARCHAR(255) NOT NULL,
  status ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
  catatan_admin VARCHAR(255) DEFAULT NULL,
  diproses_oleh INT UNSIGNED DEFAULT NULL,
  diproses_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_pengajuan_status_created (status, created_at),
  KEY idx_pengajuan_email (email),
  KEY idx_pengajuan_diproses (diproses_oleh),
  CONSTRAINT fk_pengajuan_admin FOREIGN KEY (diproses_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_recovery (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  jenis ENUM('password','akun') NOT NULL,
  user_id INT UNSIGNED DEFAULT NULL,
  email_input VARCHAR(150) DEFAULT NULL,
  nama_input VARCHAR(100) DEFAULT NULL,
  no_hp_input VARCHAR(20) DEFAULT NULL,
  token_hash CHAR(64) DEFAULT NULL,
  status ENUM('menunggu','terkirim','dipakai','dibatalkan') NOT NULL DEFAULT 'menunggu',
  permintaan_ip VARCHAR(45) NOT NULL,
  catatan VARCHAR(255) DEFAULT NULL,
  diproses_oleh INT UNSIGNED DEFAULT NULL,
  diproses_at DATETIME DEFAULT NULL,
  expires_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_recovery_status (status, created_at),
  KEY idx_recovery_token (token_hash),
  KEY idx_recovery_user (user_id),
  KEY idx_recovery_ip (permintaan_ip, created_at),
  CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_recovery_admin FOREIGN KEY (diproses_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ip_block (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  alasan VARCHAR(255) DEFAULT NULL,
  dibuat_oleh INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME DEFAULT NULL,
  hit_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_hit_at DATETIME DEFAULT NULL,
  UNIQUE KEY uq_ip_block_ip (ip),
  KEY idx_ip_block_expires (expires_at),
  CONSTRAINT fk_ip_block_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS security_event (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fingerprint CHAR(64) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  method VARCHAR(10) NOT NULL DEFAULT 'GET',
  path VARCHAR(255) NOT NULL,
  kategori VARCHAR(30) NOT NULL DEFAULT 'other',
  detail VARCHAR(255) DEFAULT NULL,
  user_agent VARCHAR(255) DEFAULT NULL,
  hit_count INT UNSIGNED NOT NULL DEFAULT 1,
  first_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_security_fingerprint (fingerprint),
  KEY idx_security_ip_seen (ip, last_seen_at),
  KEY idx_security_kategori_seen (kategori, last_seen_at),
  KEY idx_security_last_seen (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menu (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kantin_id INT UNSIGNED NOT NULL,
  kategori_id INT UNSIGNED DEFAULT NULL,
  nama VARCHAR(100) NOT NULL,
  deskripsi VARCHAR(255) DEFAULT NULL,
  harga INT UNSIGNED NOT NULL DEFAULT 0,
  stok INT NOT NULL DEFAULT 0,
  emoji VARCHAR(10) NOT NULL DEFAULT '🍽️',
  gambar VARCHAR(255) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_menu_kantin_active (kantin_id, is_active),
  KEY idx_menu_kategori_active (kategori_id, is_active),
  KEY idx_menu_nama (nama),
  CONSTRAINT fk_menu_kantin FOREIGN KEY (kantin_id) REFERENCES kantin(id) ON DELETE RESTRICT,
  CONSTRAINT fk_menu_kategori FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON DELETE SET NULL,
  CONSTRAINT chk_menu_harga CHECK (harga > 0),
  CONSTRAINT chk_menu_stok CHECK (stok >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pesanan (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(20) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  kantin_id INT UNSIGNED NOT NULL,
  total INT UNSIGNED NOT NULL DEFAULT 0,
  metode ENUM('tunai','qris') NOT NULL DEFAULT 'tunai',
  status ENUM('menunggu','diproses','siap','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu',
  status_bayar ENUM('belum','lunas') NOT NULL DEFAULT 'belum',
  catatan VARCHAR(255) DEFAULT NULL,
  expired_at DATETIME DEFAULT NULL,
  cancelled_at DATETIME DEFAULT NULL,
  cancelled_by INT UNSIGNED DEFAULT NULL,
  cancel_reason VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_pesanan_user_created (user_id, created_at),
  KEY idx_pesanan_kantin_status_created (kantin_id, status, created_at),
  KEY idx_pesanan_status_created (status, created_at),
  KEY idx_pesanan_created (created_at),
  KEY idx_pesanan_expired (expired_at),
  KEY idx_pesanan_cancelled_by (cancelled_by),
  CONSTRAINT fk_pesanan_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pesanan_kantin FOREIGN KEY (kantin_id) REFERENCES kantin(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pesanan_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_pesanan_total CHECK (total >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pesanan_detail (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pesanan_id INT UNSIGNED NOT NULL,
  menu_id INT UNSIGNED DEFAULT NULL,
  nama_menu VARCHAR(100) NOT NULL,
  harga INT UNSIGNED NOT NULL DEFAULT 0,
  qty INT NOT NULL DEFAULT 1,
  subtotal INT UNSIGNED NOT NULL DEFAULT 0,
  KEY idx_detail_pesanan_menu (pesanan_id, menu_id),
  KEY idx_detail_menu (menu_id),
  CONSTRAINT fk_detail_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE RESTRICT,
  CONSTRAINT fk_detail_menu FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE SET NULL,
  CONSTRAINT chk_detail_harga CHECK (harga >= 0),
  CONSTRAINT chk_detail_qty CHECK (qty > 0),
  CONSTRAINT chk_detail_subtotal CHECK (subtotal = harga * qty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pesanan_status_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pesanan_id INT UNSIGNED NOT NULL,
  status_lama ENUM('menunggu','diproses','siap','selesai','dibatalkan') DEFAULT NULL,
  status_baru ENUM('menunggu','diproses','siap','selesai','dibatalkan') NOT NULL,
  diubah_oleh INT UNSIGNED DEFAULT NULL,
  catatan VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_status_log_pesanan (pesanan_id, created_at),
  KEY idx_status_log_user (diubah_oleh),
  CONSTRAINT fk_status_log_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE RESTRICT,
  CONSTRAINT fk_status_log_user FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pembayaran (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pesanan_id INT UNSIGNED NOT NULL,
  metode ENUM('tunai','qris') NOT NULL DEFAULT 'tunai',
  status ENUM('belum','lunas') NOT NULL DEFAULT 'belum',
  jumlah INT UNSIGNED NOT NULL DEFAULT 0,
  referensi VARCHAR(100) DEFAULT NULL,
  dibayar_at DATETIME DEFAULT NULL,
  diverifikasi_oleh INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pembayaran_pesanan (pesanan_id),
  KEY idx_pembayaran_status (status, created_at),
  KEY idx_pembayaran_user (diverifikasi_oleh),
  CONSTRAINT fk_pembayaran_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pembayaran_user FOREIGN KEY (diverifikasi_oleh) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_pembayaran_jumlah CHECK (jumlah >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stok_mutasi (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  menu_id INT UNSIGNED DEFAULT NULL,
  nama_menu VARCHAR(100) NOT NULL,
  pesanan_id INT UNSIGNED DEFAULT NULL,
  tipe ENUM('masuk','keluar','penyesuaian','pembatalan') NOT NULL,
  qty INT NOT NULL,
  stok_sebelum INT NOT NULL,
  stok_sesudah INT NOT NULL,
  diubah_oleh INT UNSIGNED DEFAULT NULL,
  catatan VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_stok_menu_created (menu_id, created_at),
  KEY idx_stok_pesanan (pesanan_id),
  KEY idx_stok_tipe_created (tipe, created_at),
  KEY idx_stok_user (diubah_oleh),
  CONSTRAINT fk_stok_menu FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE SET NULL,
  CONSTRAINT fk_stok_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE SET NULL,
  CONSTRAINT fk_stok_user FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_stok_qty CHECK (qty > 0),
  CONSTRAINT chk_stok_sebelum CHECK (stok_sebelum >= 0),
  CONSTRAINT chk_stok_sesudah CHECK (stok_sesudah >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  scope VARCHAR(20) NOT NULL,
  identifier_hash CHAR(64) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_identifier (scope, identifier_hash, attempted_at),
  KEY idx_login_ip (ip_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED DEFAULT NULL,
  email VARCHAR(150) NOT NULL,
  nama VARCHAR(100) DEFAULT NULL,
  role VARCHAR(20) DEFAULT NULL,
  scope VARCHAR(20) NOT NULL DEFAULT 'siswa',
  status VARCHAR(20) NOT NULL DEFAULT 'failed',
  reason VARCHAR(255) DEFAULT NULL,
  ip VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255) DEFAULT NULL,
  is_suspicious TINYINT(1) NOT NULL DEFAULT 0,
  suspicion_reason VARCHAR(255) DEFAULT NULL,
  notified_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_history_created (created_at),
  KEY idx_login_history_email (email, created_at),
  KEY idx_login_history_ip (ip, created_at),
  KEY idx_login_history_status (status, created_at),
  KEY idx_login_history_suspicious (is_suspicious, created_at),
  KEY idx_login_history_user (user_id),
  CONSTRAINT fk_login_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
