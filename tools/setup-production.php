<?php
declare(strict_types=1);

/**
 * Bootstrap produksi E-Kantin.
 *
 * Jalankan hanya dari terminal:
 *   php tools/setup-production.php
 *
 * Script ini:
 *   1. Menyiapkan config.local.php (APP_DEBUG/APP_DEMO mati, kredensial DB).
 *   2. Membuat database bila belum ada dan mengimpor skema.
 *   3. Menjalankan migrasi (kecuali --no-migrate).
 *   4. Membuat admin pertama bila belum ada.
 *   5. Opsional menonaktifkan akun demo (--remove-demo).
 *
 * Tanpa argumen, script akan menanyakan data yang diperlukan.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found\n");
}

date_default_timezone_set('Asia/Jakarta');

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'E-Kantin');
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', false);
}
if (!defined('APP_DEMO')) {
    define('APP_DEMO', false);
}

require APP_ROOT . '/includes/functions.php';

/* =========================================================
   Util
   ========================================================= */

function sp_out(string $message = ''): void
{
    fwrite(STDOUT, $message . PHP_EOL);
}

function sp_err(string $message): void
{
    fwrite(STDERR, 'ERROR: ' . $message . PHP_EOL);
}

function sp_ask(string $label, string $default = ''): string
{
    $suffix = $default !== '' ? ' [' . $default . ']' : '';
    fwrite(STDOUT, $label . $suffix . ': ');
    $line = fgets(STDIN);
    if ($line === false) {
        sp_err('Input tidak tersedia.');
        exit(1);
    }
    $line = trim($line);

    return $line === '' ? $default : $line;
}

function sp_has_option(array $options, string $name): bool
{
    return array_key_exists($name, $options) && $options[$name] !== '0';
}

function sp_option(array $options, string $name, string $default = ''): string
{
    return array_key_exists($name, $options) ? (string) $options[$name] : $default;
}

function sp_run_tool(string $relativePath, array $args = []): int
{
    $path = APP_ROOT . '/' . ltrim($relativePath, '/');
    if (!is_file($path)) {
        sp_err('File tidak ditemukan: ' . $relativePath);
        return 1;
    }

    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path);
    foreach ($args as $arg) {
        $command .= ' ' . escapeshellarg((string) $arg);
    }

    sp_out('> ' . $command);
    $code = 0;
    passthru($command, $code);

    return (int) $code;
}

function sp_write_config(string $path, array $values): void
{
    $lines = [];
    $lines[] = '<?php';
    $lines[] = '// Dibuat otomatis oleh tools/setup-production.php pada ' . date('c') . '.';
    $lines[] = '// JANGAN bagikan file ini: berisi kredensial database.';
    $lines[] = '';
    foreach ($values as $name => $value) {
        if (is_bool($value)) {
            $lines[] = 'define(' . var_export($name, true) . ', ' . ($value ? 'true' : 'false') . ');';
        } else {
            $lines[] = 'define(' . var_export($name, true) . ', ' . var_export((string) $value, true) . ');';
        }
    }
    $lines[] = '';

    $content = implode(PHP_EOL, $lines);
    if (file_put_contents($path, $content, LOCK_EX) === false) {
        throw new RuntimeException('Gagal menulis ' . $path . '. Periksa izin folder.');
    }
    @chmod($path, 0640);
}

/* =========================================================
   Argumen
   ========================================================= */

$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        sp_out('Penggunaan: php tools/setup-production.php [opsi]');
        sp_out('');
        sp_out('Opsi:');
        sp_out('  --db-host=HOST        Host database (boleh dengan ;port=3306)');
        sp_out('  --db-name=NAMA        Nama database');
        sp_out('  --db-user=USER        User database');
        sp_out('  --db-pass=PASS        Password database');
        sp_out('  --admin-email=EMAIL   Email admin pertama');
        sp_out('  --admin-name=NAMA     Nama admin pertama');
        sp_out('  --admin-pass=PASS     Password admin (minimal 8 karakter)');
        sp_out('  --force               Timpa config.local.php yang sudah ada');
        sp_out('  --force-https         Paksa anggap HTTPS aktif (di belakang proxy)');
        sp_out('  --remove-demo         Nonaktifkan akun demo setelah setup');
        sp_out('  --no-migrate          Lewati tools/migrate.php');
        sp_out('  --config-out=PATH     Tulis konfigurasi ke path lain (untuk uji)');
        sp_out('');
        sp_out('Nilai juga bisa diambil dari environment:');
        sp_out('  EKANTIN_DB_HOST, EKANTIN_DB_NAME, EKANTIN_DB_USER, EKANTIN_DB_PASS,');
        sp_out('  EKANTIN_ADMIN_EMAIL, EKANTIN_ADMIN_NAME, EKANTIN_ADMIN_PASS');
        exit(0);
    }
    if (preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/i', $arg, $match)) {
        $options[strtolower($match[1])] = $match[2] ?? '1';
    }
}

/* =========================================================
   Input
   ========================================================= */

$dbHost = sp_option($options, 'db-host', getenv('EKANTIN_DB_HOST') ?: '127.0.0.1');
$dbName = sp_option($options, 'db-name', getenv('EKANTIN_DB_NAME') ?: 'e_kantin');
$dbUser = sp_option($options, 'db-user', getenv('EKANTIN_DB_USER') ?: '');
$dbPassProvided = array_key_exists('db-pass', $options) || getenv('EKANTIN_DB_PASS') !== false;
$dbPass = sp_option($options, 'db-pass', getenv('EKANTIN_DB_PASS') ?: '');
$adminEmail = sp_option($options, 'admin-email', getenv('EKANTIN_ADMIN_EMAIL') ?: '');
$adminName = sp_option($options, 'admin-name', getenv('EKANTIN_ADMIN_NAME') ?: '');
$adminPass = sp_option($options, 'admin-pass', getenv('EKANTIN_ADMIN_PASS') ?: '');
$force = sp_has_option($options, 'force');
$forceHttps = sp_has_option($options, 'force-https');
$removeDemo = sp_has_option($options, 'remove-demo');
$noMigrate = sp_has_option($options, 'no-migrate');
$configOut = sp_option($options, 'config-out', '');
$configPath = $configOut !== ''
    ? (preg_match('/^([A-Za-z]:[\\\\\/]|\/)/', $configOut) ? $configOut : APP_ROOT . '/' . $configOut)
    : APP_ROOT . '/config.local.php';

sp_out('');
sp_out('=== Bootstrap produksi E-Kantin ===');
sp_out('');

if ($dbUser === '') {
    $dbUser = sp_ask('User database', 'root');
}
if ($dbPass === '' && !$dbPassProvided) {
    sp_out('(Password database akan terlihat saat diketik. Bisa juga lewat env EKANTIN_DB_PASS.)');
    $dbPass = sp_ask('Password database (kosongkan jika tidak ada)');
}
if ($adminEmail === '') {
    $adminEmail = sp_ask('Email admin pertama');
}
if ($adminName === '') {
    $adminName = sp_ask('Nama admin pertama', 'Administrator');
}
if ($adminPass === '') {
    sp_out('(Password admin akan terlihat saat diketik. Minimal 8 karakter.)');
    $adminPass = sp_ask('Password admin pertama');
}

$dbHost = trim($dbHost);
$dbName = trim($dbName);
$dbUser = trim($dbUser);
$adminEmail = strtolower(trim($adminEmail));
$adminName = trim($adminName);

if (!preg_match('/^[A-Za-z0-9_.\-]+(?:;[A-Za-z0-9_]+=[A-Za-z0-9_\-]+)*$/', $dbHost)) {
    sp_err('Host database tidak valid.');
    exit(1);
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    sp_err('Nama database hanya boleh huruf, angka, dan garis bawah.');
    exit(1);
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbUser)) {
    sp_err('User database hanya boleh huruf, angka, dan garis bawah.');
    exit(1);
}
if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($adminEmail) > 150) {
    sp_err('Email admin tidak valid.');
    exit(1);
}
if (mb_strlen($adminName) < 3 || mb_strlen($adminName) > 100) {
    sp_err('Nama admin harus 3-100 karakter.');
    exit(1);
}
if (strlen($adminPass) < 8) {
    sp_err('Password admin minimal 8 karakter.');
    exit(1);
}

if (is_file($configPath) && !$force) {
    sp_err($configPath . ' sudah ada. Gunakan --force untuk menimpa (file lama akan dicadangkan).');
    exit(1);
}

/* =========================================================
   Koneksi & skema
   ========================================================= */

define('DB_HOST', $dbHost);
define('DB_NAME', $dbName);
define('DB_USER', $dbUser);
define('DB_PASS', $dbPass);

try {
    try {
        $pdo = db_connect(DB_NAME);
    } catch (PDOException $exception) {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        if ($driverCode !== 1049 && !str_contains($exception->getMessage(), 'Unknown database')) {
            throw $exception;
        }

        sp_out('Database belum ada, membuat `' . $dbName . '`...');
        $server = db_connect(null);
        $server->exec('CREATE DATABASE IF NOT EXISTS `' . $dbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = db_connect(DB_NAME);
    }

    sp_out('Koneksi database OK: ' . $dbHost . ' / ' . $dbName);

    $sqlFile = APP_ROOT . '/database.sql';
    if (!is_file($sqlFile)) {
        throw new RuntimeException('database.sql tidak ditemukan.');
    }
    sp_out('Mengimpor skema database...');
    run_sql_file($pdo, $sqlFile);

    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = [];
    }
    ensure_schema($pdo);
    sp_out('Skema siap.');
} catch (Throwable $exception) {
    sp_err('Gagal menyiapkan database: ' . $exception->getMessage());
    exit(1);
}

/* =========================================================
   Tulis config.local.php
   ========================================================= */

try {
    if (is_file($configPath)) {
        $backup = $configPath . '.bak-' . date('Ymd-His');
        if (!copy($configPath, $backup)) {
            throw new RuntimeException('Gagal mencadangkan config lama.');
        }
        sp_out('Config lama dicadangkan ke ' . basename($backup));
    }

    $configValues = [
        'DB_HOST'  => $dbHost,
        'DB_NAME'  => $dbName,
        'DB_USER'  => $dbUser,
        'DB_PASS'  => $dbPass,
        'APP_DEBUG' => false,
        'APP_DEMO'  => false,
    ];
    if ($forceHttps) {
        $configValues['APP_FORCE_HTTPS'] = true;
    }

    sp_write_config($configPath, $configValues);
    sp_out('Konfigurasi ditulis ke ' . $configPath);
} catch (Throwable $exception) {
    sp_err($exception->getMessage());
    exit(1);
}

/* =========================================================
   Migrasi & admin
   ========================================================= */

if (!$noMigrate && $configOut === '') {
    sp_out('');
    $migrateCode = sp_run_tool('tools/migrate.php');
    if ($migrateCode !== 0) {
        sp_err('Migrasi gagal (exit ' . $migrateCode . '). Perbaiki lalu jalankan ulang.');
        exit(1);
    }
} else {
    sp_out('Migrasi dilewati.');
}

try {
    $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();

    if ($adminCount > 0) {
        sp_out('Admin sudah ada (' . $adminCount . '). Pembuatan admin dilewati.');
    } else {
        $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $check->execute([$adminEmail]);
        if ((int) $check->fetchColumn() > 0) {
            throw new RuntimeException('Email sudah dipakai akun lain. Pilih email admin yang berbeda.');
        }

        $insert = $pdo->prepare(
            "INSERT INTO users (nama, email, password, role, is_active, no_hp, kantin_id)
             VALUES (?, ?, ?, 'admin', 1, NULL, NULL)"
        );
        $insert->execute([$adminName, $adminEmail, password_hash($adminPass, PASSWORD_DEFAULT)]);
        sp_out('Admin pertama dibuat: ' . $adminEmail);
    }
} catch (Throwable $exception) {
    sp_err('Gagal membuat admin: ' . $exception->getMessage());
    exit(1);
}

if ($removeDemo && $configOut === '') {
    sp_out('');
    $demoCode = sp_run_tool('tools/remove-demo.php');
    if ($demoCode !== 0) {
        sp_out('Peringatan: remove-demo.php keluar dengan kode ' . $demoCode . '. Periksa output di atas.');
    }
}

/* =========================================================
   Ringkasan
   ========================================================= */

sp_out('');
sp_out('=== Selesai ===');
sp_out('1. Pastikan config.local.php TIDAK bisa diunduh dari browser.');
sp_out('2. Aktifkan HTTPS, lalu login sebagai admin dan buka menu Keamanan untuk 2FA.');
sp_out('3. Jadwalkan: php tools/expire-orders.php --hours=2');
sp_out('4. Hapus file/folder dev dari server (lihat PRODUCTION_CHECKLIST.md).');
sp_out('');
