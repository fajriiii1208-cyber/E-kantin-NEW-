<?php
declare(strict_types=1);

/**
 * Pemulihan darurat: matikan 2FA untuk satu akun.
 *
 * Jalankan hanya dari terminal:
 *   php tools/disable-2fa.php --email=admin@domain.com
 *
 * Gunakan jika perangkat authenticator dan semua kode pemulihan hilang.
 * File ini menolak akses web dan hanya mengubah kolom TOTP milik satu akun.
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

$email = '';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--email=')) {
        $email = strtolower(trim(substr($arg, 8)));
    }
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDOUT, "Penggunaan:\n  php tools/disable-2fa.php --email=admin@domain.com\n\n");
    fwrite(STDOUT, "Akun dengan 2FA aktif:\n");

    $rows = $pdo->query(
        "SELECT nama, email FROM users
         WHERE totp_enabled = 1
         ORDER BY role, nama"
    )->fetchAll();

    if (!$rows) {
        fwrite(STDOUT, "  (tidak ada)\n");
    } else {
        foreach ($rows as $row) {
            fwrite(STDOUT, '  - ' . $row['email'] . ' (' . $row['nama'] . ")\n");
        }
    }
    exit(0);
}

$stmt = $pdo->prepare('SELECT id, nama, email, totp_enabled FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$account = $stmt->fetch();

if (!$account) {
    fwrite(STDERR, "ERROR: akun dengan email tersebut tidak ditemukan.\n");
    exit(1);
}

if ((int) $account['totp_enabled'] !== 1) {
    fwrite(STDOUT, "2FA untuk {$account['email']} memang sudah nonaktif.\n");
    exit(0);
}

$update = $pdo->prepare(
    'UPDATE users
     SET totp_secret = NULL, totp_enabled = 0, totp_recovery = NULL,
         totp_last_slice = NULL, totp_confirmed_at = NULL
     WHERE id = ?'
);
$update->execute([(int) $account['id']]);

fwrite(STDOUT, "2FA dinonaktifkan untuk {$account['email']} ({$account['nama']}).\n");
fwrite(STDOUT, "Segera masuk dan aktifkan ulang 2FA dengan perangkat baru.\n");
