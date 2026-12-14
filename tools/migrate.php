<?php
declare(strict_types=1);

/**
 * Migrasi database E-Kantin.
 *
 * Jalankan hanya dari terminal:
 *   php tools/migrate.php
 *
 * File ini menolak akses web. Semua nama tabel/kolom adalah konstanta internal,
 * bukan input dari URL/POST, dan query data memakai prepared statement.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

require dirname(__DIR__) . '/config.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    fwrite(STDERR, "ERROR: koneksi database tidak tersedia.\n");
    exit(1);
}

function mig_out(string $message): void
{
    fwrite(STDOUT, $message . PHP_EOL);
}

function mig_fail(string $message): void
{
    fwrite(STDERR, 'ERROR: ' . $message . PHP_EOL);
    exit(1);
}

function mig_scalar(PDO $pdo, string $sql, array $params = []): mixed
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function mig_table_exists(PDO $pdo, string $table): bool
{
    return (bool) mig_scalar(
        $pdo,
        'SELECT 1 FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1',
        [$table]
    );
}

function mig_column_exists(PDO $pdo, string $table, string $column): bool
{
    return (bool) mig_scalar(
        $pdo,
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1',
        [$table, $column]
    );
}

function mig_index_exists(PDO $pdo, string $table, string $index): bool
{
    return (bool) mig_scalar(
        $pdo,
        'SELECT 1 FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
        [$table, $index]
    );
}

function mig_constraint_exists(PDO $pdo, string $table, string $constraint): bool
{
    return (bool) mig_scalar(
        $pdo,
        'SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? LIMIT 1',
        [$table, $constraint]
    );
}

function mig_identifier(string $value): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $value)) {
        mig_fail('Identifier database tidak valid.');
    }
    return $value;
}

function mig_add_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $table = mig_identifier($table);
    $column = mig_identifier($column);

    if (mig_column_exists($pdo, $table, $column)) {
        return;
    }

    $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
    mig_out('+ kolom ' . $table . '.' . $column);
}

function mig_add_index(PDO $pdo, string $table, string $index, string $columns): void
{
    $table = mig_identifier($table);
    $index = mig_identifier($index);

    if (mig_index_exists($pdo, $table, $index)) {
        return;
    }
    if (!preg_match('/^[A-Za-z0-9_`, ()]+$/', $columns)) {
        mig_fail('Definisi index tidak valid.');
    }

    $pdo->exec('ALTER TABLE `' . $table . '` ADD INDEX `' . $index . '` (' . $columns . ')');
    mig_out('+ index ' . $table . '.' . $index);
}

function mig_fk_rule(PDO $pdo, string $table, string $constraint): ?string
{
    $rule = mig_scalar(
        $pdo,
        'SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? LIMIT 1',
        [$table, $constraint]
    );

    return $rule === false || $rule === null ? null : (string) $rule;
}

function mig_ensure_fk(
    PDO $pdo,
    string $table,
    string $constraint,
    string $columns,
    string $refTable,
    string $refColumns,
    string $onDelete
): void {
    $table = mig_identifier($table);
    $constraint = mig_identifier($constraint);
    $refTable = mig_identifier($refTable);

    if (!in_array($onDelete, ['RESTRICT', 'CASCADE', 'SET NULL', 'NO ACTION'], true)) {
        mig_fail('Aturan ON DELETE tidak valid.');
    }
    foreach ([$columns, $refColumns] as $columnList) {
        if (!preg_match('/^[A-Za-z0-9_`, ()]+$/', $columnList)) {
            mig_fail('Definisi foreign key tidak valid.');
        }
    }

    $currentRule = mig_fk_rule($pdo, $table, $constraint);
    if ($currentRule !== null) {
        if (strtoupper($currentRule) === $onDelete) {
            return;
        }
        $pdo->exec('ALTER TABLE `' . $table . '` DROP FOREIGN KEY `' . $constraint . '`');
        mig_out('~ foreign key ' . $table . '.' . $constraint . ' (' . $currentRule . ' -> ' . $onDelete . ')');
    }

    $pdo->exec(
        'ALTER TABLE `' . $table . '` ADD CONSTRAINT `' . $constraint . '`
         FOREIGN KEY (' . $columns . ') REFERENCES `' . $refTable . '` (' . $refColumns . ')
         ON DELETE ' . $onDelete
    );
    mig_out('+ foreign key ' . $table . '.' . $constraint . ' ON DELETE ' . $onDelete);
}

function mig_add_check(
    PDO $pdo,
    string $table,
    string $constraint,
    string $expression,
    string $violationSql
): void {
    $table = mig_identifier($table);
    $constraint = mig_identifier($constraint);

    if (mig_constraint_exists($pdo, $table, $constraint)) {
        return;
    }

    $violations = (int) mig_scalar($pdo, $violationSql);
    if ($violations > 0) {
        mig_out('! SKIP check ' . $constraint . ': ada ' . $violations . ' baris tidak valid.');
        return;
    }

    $pdo->exec(
        'ALTER TABLE `' . $table . '` ADD CONSTRAINT `' . $constraint . '` CHECK (' . $expression . ')'
    );
    mig_out('+ check ' . $table . '.' . $constraint);
}

mig_out('Memulai migrasi E-Kantin...');

try {
    /* Pastikan kolom dan tabel audit dasar tersedia. */
    mig_add_column($pdo, 'menu', 'gambar', 'VARCHAR(255) DEFAULT NULL AFTER emoji');
    mig_add_column($pdo, 'users', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER role');
    mig_add_column($pdo, 'users', 'totp_secret', 'VARCHAR(64) DEFAULT NULL');
    mig_add_column($pdo, 'users', 'totp_enabled', 'TINYINT(1) NOT NULL DEFAULT 0');
    mig_add_column($pdo, 'users', 'totp_recovery', 'VARCHAR(1200) DEFAULT NULL');
    mig_add_column($pdo, 'users', 'totp_last_slice', 'BIGINT UNSIGNED DEFAULT NULL');
    mig_add_column($pdo, 'users', 'totp_confirmed_at', 'DATETIME DEFAULT NULL');
    mig_add_column($pdo, 'users', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    mig_add_column($pdo, 'kantin', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    mig_add_column($pdo, 'kategori', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    mig_add_column($pdo, 'menu', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

    mig_add_column($pdo, 'pesanan', 'expired_at', 'DATETIME DEFAULT NULL');
    mig_add_column($pdo, 'pesanan', 'cancelled_at', 'DATETIME DEFAULT NULL');
    mig_add_column($pdo, 'pesanan', 'cancelled_by', 'INT UNSIGNED DEFAULT NULL');
    mig_add_column($pdo, 'pesanan', 'cancel_reason', 'VARCHAR(255) DEFAULT NULL');

    if (!mig_table_exists($pdo, 'pesanan_status_log')) {
        $pdo->exec(
            "CREATE TABLE pesanan_status_log (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        mig_out('+ tabel pesanan_status_log');
    }

    if (!mig_table_exists($pdo, 'pembayaran')) {
        $pdo->exec(
            "CREATE TABLE pembayaran (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        mig_out('+ tabel pembayaran');
    }

    if (!mig_table_exists($pdo, 'stok_mutasi')) {
        $pdo->exec(
            "CREATE TABLE stok_mutasi (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        mig_out('+ tabel stok_mutasi');
    }

    if (!mig_table_exists($pdo, 'login_attempts')) {
        $pdo->exec(
            "CREATE TABLE login_attempts (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                scope VARCHAR(20) NOT NULL,
                identifier_hash CHAR(64) NOT NULL,
                ip_hash CHAR(64) NOT NULL,
                attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_login_identifier (scope, identifier_hash, attempted_at),
                KEY idx_login_ip (ip_hash, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        mig_out('+ tabel login_attempts');
    }

    if (!mig_table_exists($pdo, 'login_history')) {
        $pdo->exec(
            "CREATE TABLE login_history (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        mig_out('+ tabel login_history');
    }

    if (!mig_table_exists($pdo, 'pengajuan_kantin')) {
        $pdo->exec(
            "CREATE TABLE pengajuan_kantin (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        mig_out('+ tabel pengajuan_kantin');
    }

    if (!mig_table_exists($pdo, 'account_recovery')) {
        $pdo->exec(
            "CREATE TABLE account_recovery (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        mig_out('+ tabel account_recovery');
    }

    if (!mig_table_exists($pdo, 'ip_block')) {
        $pdo->exec(
            "CREATE TABLE ip_block (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        mig_out('+ tabel ip_block');
    }

    if (!mig_table_exists($pdo, 'security_event')) {
        $pdo->exec(
            "CREATE TABLE security_event (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        mig_out('+ tabel security_event');
    }

    /* Index untuk pola query yang dipakai aplikasi. */
    mig_add_index($pdo, 'users', 'idx_users_role_active', '`role`, `is_active`');
    mig_add_index($pdo, 'users', 'idx_users_kantin_role', '`kantin_id`, `role`');
    mig_add_index($pdo, 'kantin', 'idx_kantin_nama', '`nama`');
    mig_add_index($pdo, 'kantin', 'idx_kantin_open', '`is_open`, `nama`');
    mig_add_index($pdo, 'kategori', 'idx_kategori_nama', '`nama`');
    mig_add_index($pdo, 'menu', 'idx_menu_kantin_active', '`kantin_id`, `is_active`');
    mig_add_index($pdo, 'menu', 'idx_menu_kategori_active', '`kategori_id`, `is_active`');
    mig_add_index($pdo, 'menu', 'idx_menu_nama', '`nama`');
    mig_add_index($pdo, 'pesanan', 'idx_pesanan_user_created', '`user_id`, `created_at`');
    mig_add_index($pdo, 'pesanan', 'idx_pesanan_kantin_status_created', '`kantin_id`, `status`, `created_at`');
    mig_add_index($pdo, 'pesanan', 'idx_pesanan_status_created', '`status`, `created_at`');
    mig_add_index($pdo, 'pesanan', 'idx_pesanan_created', '`created_at`');
    mig_add_index($pdo, 'pesanan', 'idx_pesanan_expired', '`expired_at`');
    mig_add_index($pdo, 'pesanan', 'idx_pesanan_cancelled_by', '`cancelled_by`');
    mig_add_index($pdo, 'pesanan_detail', 'idx_detail_pesanan_menu', '`pesanan_id`, `menu_id`');

    /* Jangan biarkan data transaksi ikut terhapus saat user/kantin dihapus. */
    mig_ensure_fk($pdo, 'pesanan', 'fk_pesanan_user', '`user_id`', 'users', '`id`', 'RESTRICT');
    mig_ensure_fk($pdo, 'pesanan', 'fk_pesanan_kantin', '`kantin_id`', 'kantin', '`id`', 'RESTRICT');
    mig_ensure_fk($pdo, 'menu', 'fk_menu_kantin', '`kantin_id`', 'kantin', '`id`', 'RESTRICT');
    mig_ensure_fk($pdo, 'pesanan_detail', 'fk_detail_pesanan', '`pesanan_id`', 'pesanan', '`id`', 'RESTRICT');
    mig_ensure_fk($pdo, 'pesanan', 'fk_pesanan_cancelled_by', '`cancelled_by`', 'users', '`id`', 'SET NULL');
    mig_ensure_fk($pdo, 'users', 'fk_users_kantin', '`kantin_id`', 'kantin', '`id`', 'RESTRICT');

    /* Constraint tambahan, hanya dipasang bila data lama valid. */
    mig_add_check(
        $pdo,
        'users',
        'chk_users_role_kantin',
        "role <> 'kantin' OR kantin_id IS NOT NULL",
        "SELECT COUNT(*) FROM users WHERE role = 'kantin' AND kantin_id IS NULL"
    );
    mig_add_check(
        $pdo,
        'menu',
        'chk_menu_harga',
        'harga > 0',
        'SELECT COUNT(*) FROM menu WHERE harga <= 0'
    );
    mig_add_check(
        $pdo,
        'menu',
        'chk_menu_stok',
        'stok >= 0',
        'SELECT COUNT(*) FROM menu WHERE stok < 0'
    );
    mig_add_check(
        $pdo,
        'pesanan_detail',
        'chk_detail_qty',
        'qty > 0',
        'SELECT COUNT(*) FROM pesanan_detail WHERE qty <= 0'
    );
    mig_add_check(
        $pdo,
        'pesanan_detail',
        'chk_detail_subtotal',
        'subtotal = harga * qty',
        'SELECT COUNT(*) FROM pesanan_detail WHERE subtotal <> harga * qty'
    );

    /* Backfill data audit untuk pesanan lama. */
    $pdo->exec(
        "UPDATE pesanan
         SET cancelled_at = updated_at
         WHERE status = 'dibatalkan' AND cancelled_at IS NULL"
    );
    $pdo->exec(
        "INSERT INTO pesanan_status_log (pesanan_id, status_lama, status_baru, catatan, created_at)
         SELECT p.id, NULL, p.status, 'Backfill migrasi', p.created_at
         FROM pesanan p
         LEFT JOIN pesanan_status_log l ON l.pesanan_id = p.id
         WHERE l.id IS NULL"
    );
    $pdo->exec(
        "INSERT INTO pembayaran (pesanan_id, metode, status, jumlah, dibayar_at)
         SELECT p.id, p.metode, p.status_bayar, p.total,
                CASE WHEN p.status_bayar = 'lunas' THEN p.updated_at ELSE NULL END
         FROM pesanan p
         LEFT JOIN pembayaran b ON b.pesanan_id = p.id
         WHERE b.id IS NULL"
    );

    mig_out('Migrasi selesai. Tidak ada data yang dihapus.');
} catch (Throwable $exception) {
    mig_fail($exception->getMessage());
}
