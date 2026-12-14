<?php
declare(strict_types=1);

/**
 * Batalkan otomatis pesanan yang masih "menunggu" dan belum dibayar.
 * Stok dikembalikan lewat fungsi cancel_order() yang sama dengan aplikasi.
 *
 * Khusus CLI. Contoh:
 *   php tools/expire-orders.php --hours=2
 *   php tools/expire-orders.php --hours=2 --dry-run
 *
 * Jadwalkan lewat cron/Task Scheduler, misalnya tiap 30 menit:
 *   0,30 * * * * cd /path/e-kantin && php tools/expire-orders.php --hours=2
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config.php';

/** @var PDO $pdo */

$options = getopt('', ['hours::', 'dry-run', 'limit::']);
$hours = (int) ($options['hours'] ?? 2);
$limit = (int) ($options['limit'] ?? 200);
$dryRun = array_key_exists('dry-run', $options);

if ($hours < 1 || $hours > 168) {
    fwrite(STDERR, 'ERROR: --hours harus antara 1 dan 168.' . PHP_EOL);
    exit(1);
}
if ($limit < 1 || $limit > 1000) {
    fwrite(STDERR, 'ERROR: --limit harus antara 1 dan 1000.' . PHP_EOL);
    exit(1);
}

$stmt = $pdo->prepare(
    "SELECT *
     FROM pesanan
     WHERE status = 'menunggu'
       AND status_bayar = 'belum'
       AND created_at < DATE_SUB(NOW(), INTERVAL " . $hours . " HOUR)
     ORDER BY created_at ASC
     LIMIT " . $limit
);
$stmt->execute();
$orders = $stmt->fetchAll();

if (!$orders) {
    fwrite(STDOUT, 'Tidak ada pesanan menunggu yang kedaluwarsa.' . PHP_EOL);
    exit(0);
}

$cancelled = 0;
$failed = 0;

foreach ($orders as $order) {
    $kode = (string) ($order['kode'] ?? ('#' . $order['id']));

    if ($dryRun) {
        fwrite(STDOUT, '[dry-run] Akan dibatalkan: ' . $kode . PHP_EOL);
        continue;
    }

    try {
        cancel_order(
            $pdo,
            $order,
            null,
            'Kedaluwarsa otomatis: belum dibayar lebih dari ' . $hours . ' jam'
        );
        $cancelled++;
        fwrite(STDOUT, 'Dibatalkan: ' . $kode . PHP_EOL);
    } catch (Throwable $exception) {
        $failed++;
        fwrite(STDERR, 'Gagal ' . $kode . ': ' . $exception->getMessage() . PHP_EOL);
    }
}

if ($dryRun) {
    fwrite(STDOUT, 'Dry-run selesai. Kandidat: ' . count($orders) . PHP_EOL);
} else {
    fwrite(STDOUT, 'Selesai. Dibatalkan: ' . $cancelled . ', gagal: ' . $failed . PHP_EOL);
}
