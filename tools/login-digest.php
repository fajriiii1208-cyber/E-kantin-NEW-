<?php
declare(strict_types=1);

/**
 * Ringkasan login harian ke email admin.
 * Khusus CLI, cocok dijalankan lewat cron setiap malam.
 *
 * Contoh:
 *   php tools/login-digest.php --dry-run
 *   php tools/login-digest.php --date=2026-12-05
 *   php tools/login-digest.php --to=admin@domain.com
 *   php tools/login-digest.php --suspicious
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config.php';

/** @var PDO $pdo */

$options = getopt('', ['to::', 'date::', 'dry-run', 'suspicious']);

$date = trim((string) ($options['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
    fwrite(STDERR, "Format tanggal tidak valid. Gunakan YYYY-MM-DD.\n");
    exit(1);
}

$filters = login_history_filters([
    'from'       => $date,
    'to'         => $date,
    'suspicious' => isset($options['suspicious']),
]);
$rows = login_history_fetch($pdo, $filters, 5000);

$onlySuspicious = isset($options['suspicious']);
$title = $onlySuspicious ? 'Aktivitas login mencurigakan' : 'Ringkasan login E-Kantin';
$label = date('d/m/Y', strtotime($date));

if (isset($options['dry-run'])) {
    $success = 0;
    $failed = 0;
    $suspicious = 0;
    foreach ($rows as $row) {
        $success += $row['status'] === 'success' ? 1 : 0;
        $failed += in_array($row['status'], ['failed', 'blocked', '2fa_failed'], true) ? 1 : 0;
        $suspicious += (int) $row['is_suspicious'] === 1 ? 1 : 0;
    }

    fwrite(STDOUT, $title . ' — ' . $label . "\n");
    fwrite(STDOUT, 'Total: ' . count($rows) . ' | Berhasil: ' . $success
        . ' | Gagal: ' . $failed . ' | Mencurigakan: ' . $suspicious . "\n\n");

    foreach ($rows as $row) {
        $meta = login_history_status_meta((string) $row['status']);
        fwrite(STDOUT, sprintf(
            "%s | %-28s | %-12s | %-15s | %s%s\n",
            date('d/m H:i', strtotime((string) $row['created_at'])),
            $row['email'],
            $meta['label'],
            $row['ip'],
            login_device_label($row['user_agent'] ?? ''),
            (int) $row['is_suspicious'] === 1 ? ' | CURIGA: ' . $row['suspicion_reason'] : ''
        ));
    }

    if (!$rows) {
        fwrite(STDOUT, "Tidak ada catatan login pada periode ini.\n");
    }
    exit(0);
}

if (!mail_configured()) {
    fwrite(STDERR, "Email belum dikonfigurasi. Isi MAIL_* dan LOGIN_ALERT_EMAIL di config.local.php.\n");
    exit(1);
}

$recipients = isset($options['to'])
    ? mail_recipients((string) $options['to'])
    : admin_alert_recipients($pdo);

if (!$recipients) {
    fwrite(STDERR, "Tidak ada alamat email tujuan yang valid.\n");
    exit(1);
}

$html = login_history_email_table($rows, $title, $label);
$text = $title . ' tanggal ' . $label . '. Total ' . count($rows) . ' catatan.';
$csv = login_history_csv($rows);

$sent = send_email(
    $recipients,
    '[E-Kantin] ' . $title . ' ' . $label,
    $html,
    $text,
    [[
        'name' => 'riwayat-login-' . str_replace('-', '', $date) . '.csv',
        'type' => 'text/csv',
        'data' => $csv,
    ]]
);

if (!$sent) {
    fwrite(STDERR, 'Gagal mengirim: ' . mail_last_error() . "\n");
    exit(1);
}

fwrite(STDOUT, 'Terkirim ke ' . implode(', ', $recipients) . ' (' . count($rows) . " catatan).\n");
exit(0);
