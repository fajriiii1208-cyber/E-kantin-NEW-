<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('APP_ROOT', __DIR__);
define('APP_NAME', 'E-Kantin');

if (is_file(APP_ROOT . '/config.local.php')) {
    require_once APP_ROOT . '/config.local.php';
}

/* Kontak CS default; bisa ditimpa di config.local.php. */
if (!defined('CS_NAME')) {
    define('CS_NAME', 'CS E-Kantin');
}
if (!defined('CS_WHATSAPP')) {
    define('CS_WHATSAPP', '');
}
if (!defined('CS_HOURS')) {
    define('CS_HOURS', 'Senin–Sabtu, 08.00–17.00 WIB');
}

$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
$isCli = PHP_SAPI === 'cli';
$isLocalhost = in_array($remoteAddr, ['127.0.0.1', '::1'], true);

/*
 * Jangan mengandalkan REMOTE_ADDR saja: di belakang reverse proxy,
 * semua pengunjung bisa terlihat sebagai 127.0.0.1. Cocokkan juga Host
 * agar mode debug/demo tidak aktif untuk domain publik.
 */
$requestHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
if (preg_match('/^\[([^\]]+)\](?::\d+)?$/', $requestHost, $hostMatch)) {
    $requestHost = $hostMatch[1];
} else {
    $requestHost = (string) preg_replace('/:\d+$/', '', $requestHost);
}
$requestHost = rtrim($requestHost, '.');
$isLocalWeb = !$isCli
    && $isLocalhost
    && in_array($requestHost, ['localhost', '127.0.0.1', '::1'], true);

if (!defined('APP_DEBUG')) {
    $envDebug = getenv('EKANTIN_DEBUG');
    define('APP_DEBUG', $envDebug !== false ? filter_var($envDebug, FILTER_VALIDATE_BOOLEAN) : ($isCli || $isLocalWeb));
}
if (!defined('APP_DEMO')) {
    $envDemo = getenv('EKANTIN_DEMO');
    // Data demo hanya untuk akses browser lokal. CLI & domain publik selalu aman.
    define('APP_DEMO', $envDemo !== false ? filter_var($envDemo, FILTER_VALIDATE_BOOLEAN) : $isLocalWeb);
}

/*
 * Header keamanan dasar untuk semua respons web. CSP tidak dipasang di sini
 * agar tidak memecahkan gaya/script inline yang sudah dipakai halaman.
 */
if (!$isCli && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate');
}

ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

$forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
$trustForwardedProto = $isLocalhost
    || (bool) preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $remoteAddr);
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || ($trustForwardedProto && $forwardedProto === 'https')
    || (defined('APP_FORCE_HTTPS') && APP_FORCE_HTTPS);

if (!$isCli && !headers_sent()) {
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'");
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure'   => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('EKANTIN_DB_HOST') ?: '127.0.0.1');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('EKANTIN_DB_NAME') ?: 'e_kantin');
}
if (!defined('DB_USER')) {
    define('DB_USER', getenv('EKANTIN_DB_USER') ?: 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', getenv('EKANTIN_DB_PASS') ?: '');
}

/* Deteksi base URL agar aplikasi bisa jalan di root maupun subfolder (htdocs/e-kantin). */
$baseUrl = '';
$entry = str_replace('\\', '/', get_included_files()[0] ?? '');
$appRoot = str_replace('\\', '/', APP_ROOT);
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
if ($entry !== '' && stripos($entry, $appRoot) === 0 && $scriptName !== '') {
    $rel = substr($entry, strlen($appRoot));
    if ($rel !== '' && str_ends_with(strtolower($scriptName), strtolower($rel))) {
        $baseUrl = rtrim(substr($scriptName, 0, -strlen($rel)), '/');
    }
}
if ($baseUrl === '') {
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : '';
    if ($documentRoot !== false && $documentRoot !== '') {
        $docPath = str_replace('\\', '/', $documentRoot);
        $appPath = str_replace('\\', '/', APP_ROOT);
        if (stripos($appPath, $docPath) === 0) {
            $baseUrl = trim(substr($appPath, strlen($docPath)), '/');
            $baseUrl = $baseUrl === '' ? '' : '/' . $baseUrl;
        }
    }
}
define('BASE_URL', $baseUrl);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/totp.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/whatsapp.php';
require_once __DIR__ . '/includes/login_history.php';
require_once __DIR__ . '/includes/security_monitor.php';
require_once __DIR__ . '/includes/recovery.php';

try {
    $pdo = db_connect();
    // Jika database sudah ada tetapi tabel belum dibuat, jalankan inisialisasi otomatis
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'kantin'")->fetch();
    if (!$tableCheck) {
        $pdo = install_database();
    }
    ensure_schema($pdo);
} catch (PDOException $exception) {
    $driverCode = (int) ($exception->errorInfo[1] ?? 0);
    if ($driverCode === 1049 || str_contains($exception->getMessage(), 'Unknown database')) {
        try {
            $pdo = install_database();
        } catch (Throwable $installError) {
            db_error_page('Instalasi otomatis gagal: ' . $installError->getMessage());
        }
    } else {
        db_error_page($exception->getMessage());
    }
} catch (Throwable $exception) {
    // Gagal saat instalasi otomatis (mis. database.sql rusak/tidak ada).
    db_error_page('Instalasi database otomatis gagal: ' . $exception->getMessage());
}

/*
 * Blokir IP yang ada di daftar blokir. Localhost & CLI dikecualikan agar
 * admin tidak mengunci dirinya sendiri saat mengembangkan di komputer lokal.
 */
if (!$isCli) {
    $currentIp = client_ip();
    if (!in_array($currentIp, ['127.0.0.1', '::1'], true)) {
        try {
            $blockStmt = $pdo->prepare(
                'SELECT id FROM ip_block
                 WHERE ip = ? AND (expires_at IS NULL OR expires_at > NOW())
                 LIMIT 1'
            );
            $blockStmt->execute([$currentIp]);
            $blockedId = (int) $blockStmt->fetchColumn();

            if ($blockedId > 0) {
                $pdo->prepare(
                    'UPDATE ip_block SET hit_count = hit_count + 1, last_hit_at = NOW() WHERE id = ?'
                )->execute([$blockedId]);

                http_response_code(403);
                header('Content-Type: text/html; charset=UTF-8');
                echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
                    . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
                    . '<title>Akses diblokir · ' . e(APP_NAME) . '</title>'
                    . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;'
                    . 'background:#f4f1e9;color:#16211b;font-family:Segoe UI,system-ui,sans-serif;'
                    . 'padding:24px}main{max-width:460px;background:#fffefa;border:1px solid #e5dfd2;'
                    . 'border-radius:22px;padding:32px;text-align:center;box-shadow:0 18px 44px -22px rgba(0,0,0,.25)}'
                    . 'h1{font-size:22px;margin:12px 0 8px}p{color:#6c756e;line-height:1.7;margin:0}'
                    . '.ip{display:inline-block;margin-top:16px;padding:6px 12px;border-radius:999px;'
                    . 'background:#fde8e5;color:#b32d24;font-family:Consolas,monospace;font-size:13px}'
                    . '</style></head><body><main><div style="font-size:40px">🚫</div>'
                    . '<h1>Akses diblokir</h1>'
                    . '<p>Alamat IP Anda diblokir karena aktivitas yang mencurigakan. '
                    . 'Hubungi admin E-Kantin jika menurut Anda ini sebuah kesalahan.</p>'
                    . '<span class="ip">' . e($currentIp) . '</span></main></body></html>';
                exit;
            }
        } catch (Throwable $exception) {
            error_log('[E-Kantin] Pemeriksaan blokir IP gagal: ' . $exception->getMessage());
        }
    }
}

/*
 * Catat percobaan serangan umum (SQLi, XSS, path traversal, probing file,
 * command injection, scanner) ke tabel security_event. Hanya mencatat:
 * pemblokiran tetap dilakukan manual dari Pusat Keamanan atau otomatis
 * untuk brute force login.
 */
if (!$isCli) {
    security_monitor_request($pdo);
}
