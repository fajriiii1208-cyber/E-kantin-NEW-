<?php
declare(strict_types=1);

/**
 * Menonaktifkan akun demo dan menghapus kredensial publiknya. Khusus CLI.
 *
 * Akun tidak dihapus permanen karena pesanan/stok lama masih mereferensikannya
 * (foreign key RESTRICT). Sebagai gantinya:
 *   - is_active diubah menjadi 0,
 *   - email diganti menjadi deleted-demo-<id>@invalid.local,
 *   - password diganti dengan hash acak.
 *
 * Jalankan SEBELUM aplikasi dipakai publik:
 *   php tools/create-admin.php --email=admin@domain.com
 *   php tools/remove-demo.php
 *
 * Aman dijalankan berulang (idempotent).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config.php';

/** @var PDO $pdo */

const DEMO_EMAILS = [
    'admin@ekantin.test',
    'sari@ekantin.test',
    'budi@ekantin.test',
    'siswa@ekantin.test',
    'rina@ekantin.test',
];

$placeholders = implode(',', array_fill(0, count(DEMO_EMAILS), '?'));

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT id, email FROM users WHERE email IN ($placeholders) FOR UPDATE");
    $stmt->execute(DEMO_EMAILS);
    $users = $stmt->fetchAll();

    $update = $pdo->prepare(
        'UPDATE users
         SET email = ?, password = ?, is_active = 0
         WHERE id = ? AND email = ?'
    );

    $count = 0;
    foreach ($users as $user) {
        $newEmail = 'deleted-demo-' . (int) $user['id'] . '@invalid.local';
        $update->execute([
            $newEmail,
            password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
            (int) $user['id'],
            $user['email'],
        ]);
        $count += $update->rowCount();
    }

    $activeAdmins = (int) $pdo->query(
        "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1"
    )->fetchColumn();

    if ($activeAdmins === 0) {
        $pdo->rollBack();
        fwrite(STDERR, 'Dibatalkan: tidak ada admin aktif tersisa.' . PHP_EOL);
        fwrite(STDERR, 'Buat admin baru dulu: php tools/create-admin.php --email=admin@domain.com' . PHP_EOL);
        exit(1);
    }

    $pdo->commit();

    fwrite(STDOUT, 'Selesai. Akun demo dinonaktifkan: ' . $count . PHP_EOL);
    if ($count === 0) {
        fwrite(STDOUT, 'Tidak ada akun demo yang cocok (mungkin sudah dibersihkan).' . PHP_EOL);
    }
    fwrite(STDOUT, 'Admin aktif tersisa: ' . $activeAdmins . PHP_EOL);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Gagal: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
