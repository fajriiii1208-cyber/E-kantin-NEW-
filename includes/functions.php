<?php
declare(strict_types=1);

/* =========================================================
   Koneksi & instalasi database
   ========================================================= */

function db_connect(?string $dbname = DB_NAME): PDO
{
    $dsn = 'mysql:host=' . DB_HOST . ';charset=utf8mb4';
    if ($dbname !== null && $dbname !== '') {
        $dsn .= ';dbname=' . $dbname;
    }

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");

    return $pdo;
}

/**
 * Membuat database dan mengimpor database.sql saat pertama kali dijalankan.
 */
function install_database(): PDO
{
    $file = APP_ROOT . '/database.sql';
    if (!is_file($file)) {
        throw new RuntimeException('Berkas database.sql tidak ditemukan.');
    }

    try {
        // Di shared hosting, database biasanya sudah dibuatkan oleh panel sehingga user tidak punya izin CREATE DATABASE.
        $pdo = db_connect(DB_NAME);
    } catch (PDOException $exception) {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        if ($driverCode !== 1049 && !str_contains($exception->getMessage(), 'Unknown database')) {
            throw $exception;
        }
        $server = db_connect(null);
        if (!preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
            throw new RuntimeException('Nama database tidak valid.');
        }
        $server->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $server->exec('USE `' . DB_NAME . '`');
        $pdo = $server;
    }

    run_sql_file($pdo, $file);

    /*
     * Data contoh (akun & pesanan demo) hanya dimuat saat mode demo aktif.
     * Di hosting, APP_DEMO=false sehingga database baru hanya berisi skema.
     * Admin pertama dibuat dengan: php tools/create-admin.php
     */
    $demoFile = APP_ROOT . '/database.demo.sql';
    if (defined('APP_DEMO') && APP_DEMO && is_file($demoFile)) {
        run_sql_file($pdo, $demoFile);
    }

    return db_connect();
}

/**
 * Jalankan file SQL statis milik aplikasi, satu statement per baris akhir.
 */
function run_sql_file(PDO $pdo, string $file): void
{
    $sql = (string) file_get_contents($file);
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement === '') {
            continue;
        }
        $pdo->exec($statement);
    }
}

function db_error_page(string $message): void
{
    error_log('[E-Kantin DB Error] ' . $message);
    http_response_code(500);
    $debug = defined('APP_DEBUG') && APP_DEBUG;
    $safe = e($message);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Koneksi database gagal</title>'
        . '<style>body{font-family:system-ui,Segoe UI,Arial,sans-serif;background:#f7f3ec;color:#1c1917;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px}'
        . '.box{max-width:620px;background:#fff;border:1px solid #e7e0d5;border-radius:18px;padding:32px;box-shadow:0 18px 40px rgba(60,40,20,.08)}'
        . 'h1{margin:0 0 8px;font-size:22px}p{color:#57534e;line-height:1.65}code{background:#f5f1ea;padding:3px 7px;border-radius:6px;font-size:13px}'
        . '.err{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:12px 14px;border-radius:10px;font-size:13px;overflow:auto}</style>'
        . '</head><body><div class="box"><h1>⚠️ Database belum siap</h1>'
        . '<p>Aplikasi sedang tidak dapat terhubung ke server database. Silakan coba beberapa saat lagi atau hubungi administrator.</p>';
    if ($debug) {
        echo '<p>Konfigurasi saat ini: host <code>' . e(DB_HOST) . '</code>, database <code>' . e(DB_NAME) . '</code>, user <code>' . e(DB_USER) . '</code>.</p>'
            . '<div class="err">' . $safe . '</div>';
    }
    echo '</div></body></html>';
    exit;
}

/* =========================================================
   URL, redirect, escape
   ========================================================= */

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function redirect_raw(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   Kontak Customer Service (CS)
   ========================================================= */

function cs_whatsapp_number(): string
{
    $digits = (string) preg_replace('/\D+/', '', (string) CS_WHATSAPP);
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    }
    return $digits;
}

function cs_whatsapp_link(string $message = ''): string
{
    $number = cs_whatsapp_number();
    if ($number === '') {
        return url('bantuan.php');
    }
    $link = 'https://wa.me/' . $number;
    if ($message !== '') {
        $link .= '?text=' . rawurlencode($message);
    }
    return $link;
}

function cs_display_number(): string
{
    $number = cs_whatsapp_number();
    if ($number === '') {
        return '';
    }
    if (str_starts_with($number, '62')) {
        return '0' . substr($number, 2);
    }
    return $number;
}

function post_str(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/**
 * Ubah exception menjadi pesan aman untuk pengguna.
 * Detail teknis (SQL, nama kolom, dsb.) hanya masuk error_log.
 */
function safe_error_message(
    Throwable $exception,
    string $fallback = 'Terjadi kesalahan. Silakan coba lagi.'
): string {
    error_log('[E-Kantin] ' . get_class($exception) . ': ' . $exception->getMessage());

    if ($exception instanceof PDOException) {
        return $fallback;
    }
    if ($exception instanceof RuntimeException && trim($exception->getMessage()) !== '') {
        return $exception->getMessage();
    }
    return $fallback;
}

function safe_next(?string $next, string $fallback): string
{
    if (!$next || preg_match('#^[a-z]+://#i', $next) || str_starts_with($next, '//')) {
        return $fallback;
    }
    if (!str_starts_with($next, '/')
        || str_contains($next, '..')
        || str_contains($next, '\\')
        || preg_match('/[\r\n\x00]/', $next)
    ) {
        return $fallback;
    }
    // Cegah redirect loop ke halaman login atau redirect tak sengaja ke logout
    $path = parse_url($next, PHP_URL_PATH) ?? '';
    if (str_ends_with($path, 'login.php') || str_ends_with($path, 'logout.php')) {
        return $fallback;
    }
    return $next;
}

/* =========================================================
   Flash message & CSRF
   ========================================================= */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $token = $_POST['_csrf'] ?? '';
    $expected = $_SESSION['_csrf'] ?? '';

    // Token kosong di kedua sisi TIDAK boleh dianggap valid.
    if (!is_string($token)
        || !is_string($expected)
        || $expected === ''
        || $token === ''
        || !hash_equals($expected, $token)
    ) {
        flash('error', 'Sesi keamanan kedaluwarsa. Silakan ulangi aksi kamu.');
        redirect('index.php');
    }
}

/* =========================================================
   Pembatas percobaan login per perangkat / sesi
   ========================================================= */

function login_throttle_read(string $scope): array
{
    $data = $_SESSION['_login_throttle'][$scope] ?? null;
    if (!is_array($data)) {
        $data = [];
    }

    return [
        'count'        => (int) ($data['count'] ?? 0),
        'last_attempt' => (int) ($data['last_attempt'] ?? 0),
        'locked_until' => (int) ($data['locked_until'] ?? 0),
    ];
}

function login_throttle_write(string $scope, ?array $data): void
{
    if ($data === null) {
        unset($_SESSION['_login_throttle'][$scope]);
        return;
    }

    $_SESSION['_login_throttle'][$scope] = $data;
}

function login_throttle_wait(string $scope): int
{
    $now = time();
    $data = login_throttle_read($scope);
    if ($data['locked_until'] > $now) {
        return $data['locked_until'] - $now;
    }
    if ($data['locked_until'] > 0 && $data['locked_until'] <= $now) {
        login_throttle_write($scope, null);
    }
    return 0;
}

function login_throttle_hit(string $scope, int $maxAttempts = 5, int $lockSeconds = 60, int $windowSeconds = 300): int
{
    $now = time();
    $data = login_throttle_read($scope);

    if ($data['last_attempt'] > 0 && ($now - $data['last_attempt']) > $windowSeconds) {
        $data['count'] = 0;
    }

    $data['count']++;
    $data['last_attempt'] = $now;

    if ($data['count'] >= $maxAttempts) {
        $data['locked_until'] = $now + $lockSeconds;
        login_throttle_write($scope, $data);
        return $lockSeconds;
    }

    $data['locked_until'] = 0;
    login_throttle_write($scope, $data);
    return 0;
}

function login_throttle_clear(string $scope): void
{
    login_throttle_write($scope, null);
}

/* =========================================================
   Pembatas login berbasis database (tahan hapus cookie/session)
   ========================================================= */

function login_attempt_hashes(string $email, string $ip): array
{
    return [
        hash('sha256', strtolower(trim($email))),
        hash('sha256', trim($ip)),
    ];
}

function login_attempt_wait(
    PDO $pdo,
    string $scope,
    string $email,
    string $ip,
    int $maxAttempts = 5,
    int $lockSeconds = 60,
    int $windowSeconds = 300,
    int $maxIpAttempts = 30
): int {
    [$identifierHash, $ipHash] = login_attempt_hashes($email, $ip);
    $cutoff = date('Y-m-d H:i:s', time() - $windowSeconds);

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(identifier_hash = ?), 0) AS identifier_fails,
                COALESCE(SUM(ip_hash = ?), 0) AS ip_fails,
                COALESCE(TIMESTAMPDIFF(SECOND, MAX(attempted_at), NOW()), 999999) AS elapsed
         FROM login_attempts
         WHERE scope = ? AND attempted_at >= ?'
    );
    $stmt->execute([$identifierHash, $ipHash, $scope, $cutoff]);
    $row = $stmt->fetch();

    $identifierFails = (int) ($row['identifier_fails'] ?? 0);
    $ipFails = (int) ($row['ip_fails'] ?? 0);

    if ($identifierFails < $maxAttempts && $ipFails < $maxIpAttempts) {
        return 0;
    }

    $elapsed = (int) ($row['elapsed'] ?? 0);
    return $elapsed < $lockSeconds ? $lockSeconds - $elapsed : 0;
}

function login_attempt_fail(PDO $pdo, string $scope, string $email, string $ip): void
{
    [$identifierHash, $ipHash] = login_attempt_hashes($email, $ip);

    $stmt = $pdo->prepare(
        'INSERT INTO login_attempts (scope, identifier_hash, ip_hash) VALUES (?, ?, ?)'
    );
    $stmt->execute([$scope, $identifierHash, $ipHash]);

    // Bersihkan riwayat lama sekali-sekali, tanpa mengganggu proses login.
    if (random_int(1, 100) === 1) {
        try {
            $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY");
        } catch (Throwable $ignored) {
            error_log('[E-Kantin] Gagal membersihkan login_attempts: ' . $ignored->getMessage());
        }
    }

    security_auto_block_ip($pdo, $ip);
}

/**
 * Blokir otomatis IP yang gagal login berulang dalam waktu singkat.
 * Ambang dibuat tinggi (50 kegagalan / 15 menit) agar IP bersama seperti
 * WiFi sekolah tidak ikut terblokir hanya karena beberapa salah password.
 * Localhost selalu dikecualikan agar admin tidak mengunci dirinya sendiri.
 */
function security_auto_block_ip(PDO $pdo, string $ip): void
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return;
    }
    if (in_array($ip, ['127.0.0.1', '::1'], true)) {
        return;
    }

    try {
        $ipHash = hash('sha256', trim($ip));
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_hash = ? AND attempted_at >= NOW() - INTERVAL 15 MINUTE'
        );
        $stmt->execute([$ipHash]);

        if ((int) $stmt->fetchColumn() < 50) {
            return;
        }

        $stmt = $pdo->prepare(
            "INSERT INTO ip_block (ip, alasan, expires_at)
             VALUES (?, 'Brute force login otomatis', NOW() + INTERVAL 6 HOUR)
             ON DUPLICATE KEY UPDATE
                alasan = VALUES(alasan),
                expires_at = NOW() + INTERVAL 6 HOUR"
        );
        $stmt->execute([$ip]);
    } catch (Throwable $ignored) {
        error_log('[E-Kantin] Gagal memblokir IP otomatis: ' . $ignored->getMessage());
    }
}

function login_attempt_clear(PDO $pdo, string $scope, string $email): void
{
    [$identifierHash] = login_attempt_hashes($email, '');

    $stmt = $pdo->prepare(
        'DELETE FROM login_attempts WHERE scope = ? AND identifier_hash = ?'
    );
    $stmt->execute([$scope, $identifierHash]);
}

/* =========================================================
   Autentikasi & peran
   ========================================================= */

function current_user(): ?array
{
    global $pdo;
    static $cached = false;

    if ($cached !== false) {
        return $cached;
    }
    if (empty($_SESSION['user_id'])) {
        return $cached = null;
    }

    $stmt = $pdo->prepare(
        'SELECT u.*, k.nama AS nama_kantin, k.is_open AS kantin_open
         FROM users u
         LEFT JOIN kantin k ON k.id = u.kantin_id
         WHERE u.id = ? AND u.is_active = 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        unset($_SESSION['user_id']);
        return $cached = null;
    }

    return $cached = $user;
}

function require_login(string $loginPath = 'login.php'): array
{
    $user = current_user();
    if (!$user) {
        flash('error', 'Silakan masuk terlebih dahulu.');
        redirect($loginPath . '?next=' . urlencode($_SERVER['REQUEST_URI'] ?? url('index.php')));
    }
    return $user;
}

function dashboard_for(string $role): string
{
    return match ($role) {
        'kantin' => 'kantin/index.php',
        'admin'  => 'admin/index.php',
        default  => 'index.php',
    };
}

function require_role(string $role): array
{
    $loginPath = in_array($role, ['admin', 'kantin'], true) ? 'admin/login.php' : 'login.php';
    $user = require_login($loginPath);
    if ($user['role'] !== $role) {
        flash('error', 'Halaman tersebut khusus untuk ' . role_label($role) . '.');
        redirect(dashboard_for($user['role']));
    }
    return $user;
}

function role_label(string $role): string
{
    return match ($role) {
        'admin'  => 'Admin',
        'kantin' => 'Pengelola Kantin',
        default  => 'Siswa',
    };
}

function role_badge_class(string $role): string
{
    return match ($role) {
        'admin'  => 'badge-red',
        'kantin' => 'badge-blue',
        default  => 'badge-green',
    };
}

/* =========================================================
   Keranjang (disimpan di session)
   ========================================================= */

function cart(): array
{
    $cart = $_SESSION['cart'] ?? [];
    if (!is_array($cart)) {
        return [];
    }
    $clean = [];
    foreach ($cart as $id => $qty) {
        $id = (int) $id;
        $qty = (int) $qty;
        if ($id > 0 && $qty > 0) {
            $clean[$id] = $qty;
        }
    }
    return $clean;
}

function cart_count(): int
{
    return (int) array_sum(cart());
}

function cart_set(int $menuId, int $qty): void
{
    if ($qty <= 0) {
        unset($_SESSION['cart'][$menuId]);
        return;
    }
    $_SESSION['cart'][$menuId] = $qty;
}

function cart_clear(): void
{
    unset($_SESSION['cart']);
}

/**
 * Ambil item keranjang beserta data menu & kantin terbaru.
 */
function cart_items(PDO $pdo): array
{
    $cart = cart();
    if (!$cart) {
        return [];
    }

    $ids = array_map('intval', array_keys($cart));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT m.*, k.nama AS nama_kantin, k.is_open, kat.nama AS nama_kategori
         FROM menu m
         JOIN kantin k ON k.id = m.kantin_id
         LEFT JOIN kategori kat ON kat.id = m.kategori_id
         WHERE m.id IN ($placeholders)
         ORDER BY m.id"
    );
    $stmt->execute($ids);

    $items = [];
    $foundIds = [];
    foreach ($stmt->fetchAll() as $row) {
        $qty = (int) ($cart[$row['id']] ?? 0);
        if ($qty <= 0) {
            continue;
        }
        $row['qty']      = $qty;
        $row['subtotal'] = $qty * (int) $row['harga'];
        $items[]         = $row;
        $foundIds[]      = (int) $row['id'];
    }

    // Bersihkan id menu dari session yang sudah tidak ada di database
    foreach ($ids as $id) {
        if (!in_array($id, $foundIds, true)) {
            unset($_SESSION['cart'][$id]);
        }
    }

    return $items;
}

function cart_total(PDO $pdo): int
{
    return array_sum(array_column(cart_items($pdo), 'subtotal'));
}

function group_cart_by_kantin(array $items): array
{
    $groups = [];
    foreach ($items as $item) {
        $kantinId = (int) $item['kantin_id'];
        if (!isset($groups[$kantinId])) {
            $groups[$kantinId] = [
                'kantin_id'   => $kantinId,
                'nama_kantin' => $item['nama_kantin'],
                'is_open'     => (int) $item['is_open'],
                'items'       => [],
                'total'       => 0,
            ];
        }
        $groups[$kantinId]['items'][] = $item;
        $groups[$kantinId]['total']  += (int) $item['subtotal'];
    }
    return $groups;
}

/* =========================================================
   Format & label
   ========================================================= */

function rupiah(int|float|string $number): string
{
    return 'Rp ' . number_format((int) $number, 0, ',', '.');
}

function tanggal_id(?string $datetime): string
{
    if (!$datetime) {
        return '-';
    }
    $time = strtotime($datetime);
    if ($time === false) {
        return '-';
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('d', $time) . ' ' . $bulan[(int) date('n', $time)] . ' ' . date('Y', $time) . ', ' . date('H:i', $time);
}

function status_meta(string $status): array
{
    return match ($status) {
        'diproses'  => ['label' => 'Diproses', 'class' => 'badge-blue', 'icon' => '👨‍🍳'],
        'siap'      => ['label' => 'Siap diambil', 'class' => 'badge-green', 'icon' => '✅'],
        'selesai'   => ['label' => 'Selesai', 'class' => 'badge-gray', 'icon' => '🏁'],
        'dibatalkan'=> ['label' => 'Dibatalkan', 'class' => 'badge-red', 'icon' => '✖️'],
        default     => ['label' => 'Menunggu', 'class' => 'badge-amber', 'icon' => '⏳'],
    };
}

function status_step(string $status): int
{
    return match ($status) {
        'menunggu' => 1,
        'diproses' => 2,
        'siap'     => 3,
        'selesai'  => 4,
        default    => 0,
    };
}

function metode_label(string $metode): string
{
    return $metode === 'qris' ? 'QRIS' : 'Tunai';
}

function kode_pesanan(): string
{
    return 'EK' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
}

/* =========================================================
   Query bantu
   ========================================================= */

function menu_emoji(string $emoji, string $fallback = '🍽️'): string
{
    return $emoji !== '' ? $emoji : $fallback;
}

/**
 * Cek kolom memakai prepared statement (tidak ada input user di sini).
 */
function schema_has_column(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
         LIMIT 1'
    );
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
}

function schema_has_table(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
         LIMIT 1'
    );
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}

function schema_add_column(PDO $pdo, string $table, string $column, string $definition): void
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
        throw new InvalidArgumentException('Nama tabel/kolom tidak valid.');
    }
    if (schema_has_column($pdo, $table, $column)) {
        return;
    }
    $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
}

/**
 * Buat tabel hanya jika belum ada. Setelah migrasi dijalankan, user database
 * tidak perlu izin CREATE/ALTER pada setiap request.
 */
function schema_create_table(PDO $pdo, string $table, string $sql): void
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        throw new InvalidArgumentException('Nama tabel tidak valid.');
    }
    if (schema_has_table($pdo, $table)) {
        return;
    }
    $pdo->exec($sql);
}

/**
 * Tabel audit dan kolom baru yang dibutuhkan aplikasi.
 * DDL hanya memakai string statis, bukan input dari request.
 */
function ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done || !empty($_SESSION['_schema_v10'])) {
        return;
    }

    schema_add_column($pdo, 'menu', 'gambar', 'VARCHAR(255) DEFAULT NULL AFTER emoji');

    schema_add_column($pdo, 'users', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER role');
    schema_add_column($pdo, 'users', 'totp_secret', 'VARCHAR(64) DEFAULT NULL');
    schema_add_column($pdo, 'users', 'totp_enabled', 'TINYINT(1) NOT NULL DEFAULT 0');
    schema_add_column($pdo, 'users', 'totp_recovery', 'VARCHAR(1200) DEFAULT NULL');
    schema_add_column($pdo, 'users', 'totp_last_slice', 'BIGINT UNSIGNED DEFAULT NULL');
    schema_add_column($pdo, 'users', 'totp_confirmed_at', 'DATETIME DEFAULT NULL');
    schema_add_column($pdo, 'users', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    schema_add_column($pdo, 'kantin', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    schema_add_column($pdo, 'kategori', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    schema_add_column($pdo, 'menu', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

    schema_add_column($pdo, 'pesanan', 'expired_at', 'DATETIME DEFAULT NULL');
    schema_add_column($pdo, 'pesanan', 'cancelled_at', 'DATETIME DEFAULT NULL');
    schema_add_column($pdo, 'pesanan', 'cancelled_by', 'INT UNSIGNED DEFAULT NULL');
    schema_add_column($pdo, 'pesanan', 'cancel_reason', 'VARCHAR(255) DEFAULT NULL');

    schema_create_table(
        $pdo,
        'pesanan_status_log',
        "CREATE TABLE IF NOT EXISTS pesanan_status_log (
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

    schema_create_table(
        $pdo,
        'pembayaran',
        "CREATE TABLE IF NOT EXISTS pembayaran (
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

    schema_create_table(
        $pdo,
        'stok_mutasi',
        "CREATE TABLE IF NOT EXISTS stok_mutasi (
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

    schema_create_table(
        $pdo,
        'login_attempts',
        "CREATE TABLE IF NOT EXISTS login_attempts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            scope VARCHAR(20) NOT NULL,
            identifier_hash CHAR(64) NOT NULL,
            ip_hash CHAR(64) NOT NULL,
            attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_login_identifier (scope, identifier_hash, attempted_at),
            KEY idx_login_ip (ip_hash, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    schema_create_table(
        $pdo,
        'login_history',
        "CREATE TABLE IF NOT EXISTS login_history (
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

    schema_create_table(
        $pdo,
        'pengajuan_kantin',
        "CREATE TABLE IF NOT EXISTS pengajuan_kantin (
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

    schema_create_table(
        $pdo,
        'ip_block',
        "CREATE TABLE IF NOT EXISTS ip_block (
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

    schema_create_table(
        $pdo,
        'security_event',
        "CREATE TABLE IF NOT EXISTS security_event (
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

    schema_create_table(
        $pdo,
        'account_recovery',
        "CREATE TABLE IF NOT EXISTS account_recovery (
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

    $_SESSION['_schema_v10'] = true;
    $done = true;
}

function menu_image_url(?string $gambar): ?string
{
    if ($gambar === null || trim($gambar) === '') {
        return null;
    }
    $filename = basename(trim($gambar));
    if ($filename === '' || !is_file(APP_ROOT . '/uploads/menu/' . $filename)) {
        return null;
    }
    return url('uploads/menu/' . $filename);
}

function upload_menu_image(array $file): string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        $msg = match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran gambar terlalu besar (maksimal 2 MB).',
            UPLOAD_ERR_PARTIAL => 'Unggahan gambar terputus. Silakan coba lagi.',
            default => 'Gagal mengunggah gambar menu.',
        };
        throw new RuntimeException($msg);
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        throw new RuntimeException('Ukuran gambar harus antara 1 KB hingga 2 MB.');
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new RuntimeException('Berkas unggahan tidak valid.');
    }

    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string) finfo_file($finfo, $tmpPath);
            finfo_close($finfo);
        }
    }
    if ($mime === '' && function_exists('getimagesize')) {
        $info = @getimagesize($tmpPath);
        $mime = (string) ($info['mime'] ?? '');
    }

    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extMap[$mime])) {
        throw new RuntimeException('Format gambar harus JPG, PNG, atau WebP.');
    }

    // Tolak file yang bukan gambar valid atau berukuran ekstrem.
    if (function_exists('getimagesize')) {
        $dimensions = @getimagesize($tmpPath);
        $width = is_array($dimensions) ? (int) ($dimensions[0] ?? 0) : 0;
        $height = is_array($dimensions) ? (int) ($dimensions[1] ?? 0) : 0;
        if (!is_array($dimensions) || $width < 1 || $height < 1 || $width > 8000 || $height > 8000) {
            throw new RuntimeException('Gambar tidak valid atau dimensinya terlalu besar (maksimal 8000x8000 piksel).');
        }
    }

    $uploadDir = APP_ROOT . '/uploads/menu';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('Folder penyimpanan gambar tidak dapat dibuat.');
    }

    $filename = 'menu_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
    $destPath = $uploadDir . '/' . $filename;
    if (!move_uploaded_file($tmpPath, $destPath)) {
        throw new RuntimeException('Gagal menyimpan gambar ke server.');
    }

    return $filename;
}

function delete_menu_image(?string $gambar): void
{
    if ($gambar === null || trim($gambar) === '') {
        return;
    }
    $path = APP_ROOT . '/uploads/menu/' . basename(trim($gambar));
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Buat signature ringkas untuk mendeteksi perubahan status/data pesanan saat polling.
 */
function orders_signature(array $orders): string
{
    $parts = [];
    foreach ($orders as $order) {
        $parts[] = ($order['id'] ?? '') . ':' . ($order['status'] ?? '') . ':' . ($order['status_bayar'] ?? '') . ':' . ($order['updated_at'] ?? '');
    }
    return sha1(implode('|', $parts));
}

function fetch_order(PDO $pdo, int $orderId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT p.*, u.nama AS nama_pemesan, u.no_hp, k.nama AS nama_kantin
         FROM pesanan p
         JOIN users u ON u.id = p.user_id
         JOIN kantin k ON k.id = p.kantin_id
         WHERE p.id = ?'
    );
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    return $order ?: null;
}

function fetch_order_items(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare('SELECT * FROM pesanan_detail WHERE pesanan_id = ? ORDER BY id');
    $stmt->execute([$orderId]);
    return $stmt->fetchAll();
}

/**
 * Transisi status yang diizinkan untuk pengelola kantin.
 */
function allowed_transitions(string $status): array
{
    return match ($status) {
        'menunggu' => ['diproses', 'dibatalkan'],
        'diproses' => ['siap', 'dibatalkan'],
        'siap'     => ['selesai', 'dibatalkan'],
        default    => [],
    };
}

function log_order_status(
    PDO $pdo,
    int $orderId,
    ?string $from,
    string $to,
    ?int $actorId = null,
    ?string $note = null
): void {
    $allowed = ['menunggu', 'diproses', 'siap', 'selesai', 'dibatalkan'];
    if (!in_array($to, $allowed, true) || ($from !== null && !in_array($from, $allowed, true))) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO pesanan_status_log (pesanan_id, status_lama, status_baru, diubah_oleh, catatan)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $orderId,
        $from,
        $to,
        $actorId !== null && $actorId > 0 ? $actorId : null,
        $note !== null && $note !== '' ? mb_substr($note, 0, 255) : null,
    ]);
}

function log_stock_mutation(
    PDO $pdo,
    int $menuId,
    string $namaMenu,
    string $tipe,
    int $qty,
    int $before,
    int $after,
    ?int $orderId = null,
    ?int $actorId = null,
    ?string $note = null
): void {
    $allowed = ['masuk', 'keluar', 'penyesuaian', 'pembatalan'];
    if (!in_array($tipe, $allowed, true) || $qty <= 0) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO stok_mutasi
            (menu_id, nama_menu, pesanan_id, tipe, qty, stok_sebelum, stok_sesudah, diubah_oleh, catatan)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $menuId > 0 ? $menuId : null,
        mb_substr($namaMenu, 0, 100),
        $orderId !== null && $orderId > 0 ? $orderId : null,
        $tipe,
        $qty,
        $before,
        $after,
        $actorId !== null && $actorId > 0 ? $actorId : null,
        $note !== null && $note !== '' ? mb_substr($note, 0, 255) : null,
    ]);
}

function record_payment(
    PDO $pdo,
    int $orderId,
    string $metode,
    string $status,
    int $jumlah,
    ?int $verifiedBy = null,
    ?string $reference = null
): void {
    if (!in_array($metode, ['tunai', 'qris'], true) || !in_array($status, ['belum', 'lunas'], true)) {
        return;
    }

    $paidAt = $status === 'lunas' ? date('Y-m-d H:i:s') : null;
    $stmt = $pdo->prepare(
        'INSERT INTO pembayaran
            (pesanan_id, metode, status, jumlah, referensi, dibayar_at, diverifikasi_oleh)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            metode = VALUES(metode),
            status = VALUES(status),
            jumlah = VALUES(jumlah),
            referensi = VALUES(referensi),
            dibayar_at = VALUES(dibayar_at),
            diverifikasi_oleh = VALUES(diverifikasi_oleh)'
    );
    $stmt->execute([
        $orderId,
        $metode,
        $status,
        max(0, $jumlah),
        $reference !== null && $reference !== '' ? mb_substr($reference, 0, 100) : null,
        $paidAt,
        $status === 'lunas' && $verifiedBy !== null && $verifiedBy > 0 ? $verifiedBy : null,
    ]);
}

/**
 * Batalkan pesanan dan kembalikan stok menu. Melempar exception bila gagal.
 */
function cancel_order(PDO $pdo, array $order, ?int $actorId = null, ?string $reason = null): void
{
    if (($order['status_bayar'] ?? 'belum') === 'lunas') {
        throw new RuntimeException(
            'Pesanan yang sudah lunas tidak bisa dibatalkan dari aplikasi. Lakukan refund manual sebelum membatalkan.'
        );
    }

    $orderId = (int) $order['id'];
    $reason = $reason !== null && $reason !== '' ? mb_substr($reason, 0, 255) : null;

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "UPDATE pesanan
             SET status = 'dibatalkan', cancelled_at = NOW(), cancelled_by = ?, cancel_reason = ?
             WHERE id = ? AND status IN ('menunggu', 'diproses', 'siap') AND status_bayar = 'belum'"
        );
        $stmt->execute([$actorId !== null && $actorId > 0 ? $actorId : null, $reason, $orderId]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Pesanan tidak bisa dibatalkan karena statusnya sudah berubah.');
        }

        $lock = $pdo->prepare('SELECT nama, stok FROM menu WHERE id = ? FOR UPDATE');
        $restore = $pdo->prepare('UPDATE menu SET stok = stok + ? WHERE id = ?');

        foreach (fetch_order_items($pdo, $orderId) as $item) {
            if ($item['menu_id'] === null) {
                continue;
            }

            $menuId = (int) $item['menu_id'];
            $qty = (int) $item['qty'];
            $lock->execute([$menuId]);
            $menu = $lock->fetch();
            if (!$menu) {
                continue;
            }

            $before = (int) $menu['stok'];
            $restore->execute([$qty, $menuId]);
            log_stock_mutation(
                $pdo,
                $menuId,
                (string) $menu['nama'],
                'pembatalan',
                $qty,
                $before,
                $before + $qty,
                $orderId,
                $actorId,
                'Stok dikembalikan karena pesanan dibatalkan'
            );
        }

        log_order_status(
            $pdo,
            $orderId,
            (string) ($order['status'] ?? ''),
            'dibatalkan',
            $actorId,
            $reason
        );

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
