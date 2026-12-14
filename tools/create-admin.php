<?php
declare(strict_types=1);

/**
 * Membuat akun admin. Khusus CLI, tidak bisa diakses lewat browser.
 *
 * Contoh:
 *   php tools/create-admin.php --email=admin@domain.com --name="Admin Utama"
 *   php tools/create-admin.php --email=admin@domain.com --name="Admin" --password="RahasiaKuat123"
 *
 * Jika password tidak diisi, tool akan memintanya secara interaktif.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config.php';

/** @var PDO $pdo */

$options = getopt('', ['email:', 'name::', 'password::']);

$email = strtolower(trim((string) ($options['email'] ?? '')));
$name = trim((string) ($options['name'] ?? ''));
$password = (string) ($options['password'] ?? '');

if ($email === '') {
    fwrite(STDOUT, 'Email admin: ');
    $email = strtolower(trim((string) fgets(STDIN)));
}
if ($name === '') {
    fwrite(STDOUT, 'Nama admin [Administrator]: ');
    $name = trim((string) fgets(STDIN));
    if ($name === '') {
        $name = 'Administrator';
    }
}
if ($password === '') {
    fwrite(STDOUT, 'Password (minimal 8 karakter, input terlihat): ');
    $password = trim((string) fgets(STDIN));
}

$errors = [];
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
    $errors[] = 'Email tidak valid atau terlalu panjang (maksimal 150 karakter).';
}
if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
    $errors[] = 'Nama harus 3-100 karakter.';
}
if (strlen($password) < 8 || strlen($password) > 72) {
    $errors[] = 'Password harus 8-72 karakter.';
}

if ($errors) {
    foreach ($errors as $error) {
        fwrite(STDERR, '- ' . $error . PHP_EOL);
    }
    exit(1);
}

$check = $pdo->prepare('SELECT id, role, is_active FROM users WHERE email = ? LIMIT 1');
$check->execute([$email]);
$existing = $check->fetch();

if ($existing) {
    fwrite(STDERR, 'Gagal: email sudah terdaftar (role=' . $existing['role'] . ', aktif=' . $existing['is_active'] . ').' . PHP_EOL);
    fwrite(STDERR, 'Gunakan email lain, atau aktifkan akun tersebut lewat halaman admin.' . PHP_EOL);
    exit(1);
}

$stmt = $pdo->prepare(
    "INSERT INTO users (nama, email, password, role, no_hp, kantin_id, is_active)
     VALUES (?, ?, ?, 'admin', NULL, NULL, 1)"
);
$stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);

fwrite(STDOUT, 'Admin berhasil dibuat.' . PHP_EOL);
fwrite(STDOUT, 'Email : ' . $email . PHP_EOL);
fwrite(STDOUT, 'Segera ganti password setelah login pertama.' . PHP_EOL);
