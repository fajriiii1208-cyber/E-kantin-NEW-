<?php
declare(strict_types=1);

/**
 * Router untuk PHP built-in server (php -S).
 *
 * Apache sudah memakai .htaccess, tetapi PHP built-in server mengabaikannya.
 * Router ini menutup akses ke file sensitif saat aplikasi dijalankan dengan
 * `php -S` (termasuk saat dibagikan lewat LAN/tunnel).
 */

$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');
$path = rawurldecode($path);
$path = str_replace('\\', '/', $path);
$path = '/' . ltrim($path, '/');

$blocked = static function (): bool {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Not found\n";
    return true;
};

/* Tolak path traversal dan file/folder tersembunyi. */
if (str_contains($path, '..') || preg_match('#(^|/)\.#', $path)) {
    return $blocked();
}

/* Folder internal dan file konfigurasi tidak boleh diakses langsung. */
$blockedPrefixes = [
    '/tools/',
    '/includes/',
    '/backup-mockup/',
    '/deploy/',
    '/dist/',
    '/backups/',
    '/E-kantin/',
    '/.git/',
    '/.vscode/',
];
foreach ($blockedPrefixes as $prefix) {
    if (str_starts_with($path, $prefix)) {
        return $blocked();
    }
}

/* Laporan pengembangan lokal tidak boleh ikut terbuka saat diuji. */
if (str_starts_with($path, '/LAPORAN_')) {
    return $blocked();
}

$blockedFiles = [
    '/config.php',
    '/config.local.php',
    '/config.local.example.php',
];
if (in_array($path, $blockedFiles, true)) {
    return $blocked();
}

/* Ekstensi sensitif tidak boleh diunduh sebagai file statis. */
$blockedExtensions = [
    'sql', 'md', 'bat', 'ps1', 'exe', 'log', 'json', 'lock', 'ini', 'env', 'conf',
    'bak', 'sh', 'py', 'pl', 'cgi', 'jsp', 'asp', 'aspx', 'phar',
    'pem', 'key', 'crt', 'p12', 'zip', 'tar', 'gz',
];
$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
if ($extension !== '' && in_array($extension, $blockedExtensions, true)) {
    return $blocked();
}

/* Jangan pernah mengeksekusi file PHP dari folder unggahan. */
$phpExtensions = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8'];
if (str_starts_with($path, '/uploads/') && in_array($extension, $phpExtensions, true)) {
    return $blocked();
}

/* Biarkan server menangani file yang ada (termasuk PHP aplikasi dan aset). */
return false;
