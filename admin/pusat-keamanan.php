<?php
require __DIR__ . '/../config.php';

$user = require_role('admin');

/* Ekspor log login (CSV) */
if (($_GET['export'] ?? '') === 'csv') {
    $rows = $pdo->query(
        "SELECT * FROM login_history
         WHERE status IN ('failed','blocked','2fa_failed') OR is_suspicious = 1
         ORDER BY created_at DESC
         LIMIT 5000"
    )->fetchAll();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="keamanan-login-' . date('Ymd-His') . '.csv"');
    echo login_history_csv($rows);
    exit;
}

/* Ekspor event serangan aplikasi (CSV) */
if (($_GET['export'] ?? '') === 'serangan') {
    $rows = $pdo->query(
        "SELECT * FROM security_event
         ORDER BY last_seen_at DESC
         LIMIT 5000"
    )->fetchAll();

    $handle = fopen('php://temp', 'r+');
    if ($handle !== false) {
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Pertama terlihat', 'Terakhir terlihat', 'IP', 'Metode', 'Kategori', 'Path', 'Detail', 'Hit', 'User-Agent']);
        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['first_seen_at'],
                $row['last_seen_at'],
                $row['ip'],
                $row['method'],
                security_attack_meta((string) $row['kategori'])['label'],
                $row['path'],
                $row['detail'],
                $row['hit_count'],
                $row['user_agent'],
            ]);
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);
    } else {
        $csv = '';
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="keamanan-serangan-' . date('Ymd-His') . '.csv"');
    echo $csv;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = post_str('action');

    if ($action === 'blokir') {
        $ip = trim(post_str('ip'));
        $alasan = mb_substr(post_str('alasan'), 0, 255);
        $durasi = (int) ($_POST['durasi'] ?? 0);
        $durasi = max(0, min(720, $durasi));

        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            flash('error', 'Alamat IP tidak valid.');
        } elseif (in_array($ip, ['127.0.0.1', '::1'], true)) {
            flash('error', 'Localhost tidak boleh diblokir.');
        } elseif ($ip === client_ip()) {
            flash('error', 'Tidak bisa memblokir IP yang sedang Anda pakai.');
        } else {
            $expiresAt = $durasi > 0 ? date('Y-m-d H:i:s', time() + ($durasi * 3600)) : null;

            $stmt = $pdo->prepare(
                'INSERT INTO ip_block (ip, alasan, dibuat_oleh, expires_at)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    alasan = ?, dibuat_oleh = ?, expires_at = ?,
                    created_at = NOW(), hit_count = 0, last_hit_at = NULL'
            );
            $stmt->execute([
                $ip,
                $alasan !== '' ? $alasan : null,
                (int) $user['id'],
                $expiresAt,
                $alasan !== '' ? $alasan : null,
                (int) $user['id'],
                $expiresAt,
            ]);

            flash('success', 'IP ' . $ip . ' diblokir' . ($expiresAt ? ' sampai ' . $expiresAt . '.' : ' permanen.'));
        }
    } elseif ($action === 'buka') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM ip_block WHERE id = ?');
        $stmt->execute([$id]);
        flash($stmt->rowCount() > 0 ? 'success' : 'error',
            $stmt->rowCount() > 0 ? 'Blokir IP dibuka.' : 'Blokir tidak ditemukan.');
    } elseif ($action === 'bersihkan') {
        $deleted = $pdo->exec('DELETE FROM ip_block WHERE expires_at IS NOT NULL AND expires_at <= NOW()');
        flash('success', ($deleted ?: 0) . ' blokir kedaluwarsa dibersihkan.');
    }

    redirect('admin/pusat-keamanan.php');
}

$stats = $pdo->query(
    "SELECT
        COUNT(CASE WHEN status IN ('failed','blocked','2fa_failed') AND created_at >= CURDATE() THEN 1 END) AS gagal_hari,
        COUNT(CASE WHEN status IN ('failed','blocked','2fa_failed') AND created_at >= NOW() - INTERVAL 24 HOUR THEN 1 END) AS gagal_24,
        COUNT(CASE WHEN status IN ('failed','blocked','2fa_failed') AND created_at >= NOW() - INTERVAL 7 DAY THEN 1 END) AS gagal_7,
        COUNT(CASE WHEN is_suspicious = 1 AND created_at >= NOW() - INTERVAL 24 HOUR THEN 1 END) AS curiga_24,
        COUNT(DISTINCT CASE WHEN status IN ('failed','blocked','2fa_failed') AND created_at >= NOW() - INTERVAL 7 DAY THEN ip END) AS ip_7,
        COUNT(CASE WHEN status = 'success' AND created_at >= CURDATE() THEN 1 END) AS sukses_hari
     FROM login_history"
)->fetch() ?: [];

$topIps = $pdo->query(
    "SELECT ip,
            COUNT(*) AS percobaan,
            COUNT(DISTINCT email) AS email_unik,
            SUM(is_suspicious) AS curiga,
            MAX(created_at) AS terakhir
     FROM login_history
     WHERE status IN ('failed','blocked','2fa_failed')
       AND created_at >= NOW() - INTERVAL 7 DAY
     GROUP BY ip
     ORDER BY percobaan DESC, terakhir DESC
     LIMIT 10"
)->fetchAll();

$topEmails = $pdo->query(
    "SELECT email, COUNT(*) AS percobaan, MAX(created_at) AS terakhir
     FROM login_history
     WHERE status IN ('failed','blocked','2fa_failed')
       AND created_at >= NOW() - INTERVAL 7 DAY
     GROUP BY email
     ORDER BY percobaan DESC, terakhir DESC
     LIMIT 8"
)->fetchAll();

$recentSuspicious = $pdo->query(
    "SELECT * FROM login_history
     WHERE is_suspicious = 1
     ORDER BY created_at DESC
     LIMIT 15"
)->fetchAll();

$blocks = $pdo->query(
    "SELECT b.*, u.nama AS admin_nama
     FROM ip_block b
     LEFT JOIN users u ON u.id = b.dibuat_oleh
     ORDER BY b.created_at DESC
     LIMIT 100"
)->fetchAll();

$activeBlocks = 0;
foreach ($blocks as $block) {
    if ($block['expires_at'] === null || strtotime((string) $block['expires_at']) > time()) {
        $activeBlocks++;
    }
}

$daily = $pdo->query(
    "SELECT DATE(created_at) AS tanggal,
            COUNT(*) AS percobaan,
            COUNT(DISTINCT ip) AS ip_unik,
            SUM(is_suspicious) AS curiga
     FROM login_history
     WHERE status IN ('failed','blocked','2fa_failed')
       AND created_at >= CURDATE() - INTERVAL 6 DAY
     GROUP BY DATE(created_at)
     ORDER BY tanggal DESC"
)->fetchAll();

/* ---- Serangan tingkat aplikasi (security_event) ---- */
$attackStats = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN last_seen_at >= NOW() - INTERVAL 24 HOUR THEN hit_count ELSE 0 END), 0) AS serangan_24,
        COUNT(DISTINCT CASE WHEN last_seen_at >= NOW() - INTERVAL 24 HOUR THEN ip END) AS ip_24,
        COALESCE(SUM(CASE WHEN last_seen_at >= NOW() - INTERVAL 7 DAY THEN hit_count ELSE 0 END), 0) AS serangan_7,
        COUNT(DISTINCT CASE WHEN last_seen_at >= NOW() - INTERVAL 7 DAY THEN kategori END) AS jenis_7
     FROM security_event"
)->fetch() ?: [];

$attackEvents = $pdo->query(
    "SELECT * FROM security_event
     WHERE last_seen_at >= NOW() - INTERVAL 7 DAY
     ORDER BY last_seen_at DESC
     LIMIT 50"
)->fetchAll();

$attackCategories = $pdo->query(
    "SELECT kategori,
            SUM(hit_count) AS total,
            COUNT(DISTINCT ip) AS ip_unik,
            MAX(last_seen_at) AS terakhir
     FROM security_event
     WHERE last_seen_at >= NOW() - INTERVAL 7 DAY
     GROUP BY kategori
     ORDER BY total DESC"
)->fetchAll();

/* ---- Pemeriksaan konfigurasi keamanan ---- */
$checks = [];
$addCheck = static function (string $label, bool $ok, string $detail = '') use (&$checks): void {
    $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
};

$addCheck('Mode debug mati', !APP_DEBUG,
    APP_DEBUG ? 'APP_DEBUG masih true — detail error bisa terlihat pengunjung.' : 'Detail error tidak ditampilkan ke pengunjung.');

$addCheck('Data demo mati', !APP_DEMO,
    APP_DEMO ? 'APP_DEMO masih true — akun demo bisa dibuat otomatis.' : 'Tidak ada akun/data demo yang dibuat otomatis.');

$addCheck('2FA admin aktif', (int) ($user['totp_enabled'] ?? 0) === 1,
    (int) ($user['totp_enabled'] ?? 0) === 1 ? 'Login admin dilindungi kode 6 digit.' : 'Aktifkan 2FA di halaman Pengaturan 2FA.');

$addCheck('HTTPS aktif', (bool) ($isHttps ?? false),
    (bool) ($isHttps ?? false) ? 'Koneksi terenkripsi.' : 'Lokal memakai HTTP. Wajib HTTPS setelah online.');

$addCheck('User database bukan root', DB_USER !== 'root',
    DB_USER === 'root' ? 'Masih memakai user root — buat user database khusus untuk produksi.' : 'Memakai user database: ' . DB_USER . '.');

$addCheck('config.local.php tersedia', is_file(APP_ROOT . '/config.local.php'),
    is_file(APP_ROOT . '/config.local.php') ? 'Konfigurasi lokal terpisah dari kode.' : 'Buat config.local.php untuk kredensial produksi.');

$htaccess = (string) @file_get_contents(APP_ROOT . '/.htaccess');
$htaccessOk = str_contains($htaccess, 'config') && str_contains($htaccess, 'sql')
    && str_contains($htaccess, 'includes') && str_contains($htaccess, 'Options -Indexes');
$addCheck('.htaccess melindungi file sensitif', $htaccessOk,
    $htaccessOk ? 'config, SQL, includes, dan directory listing diblokir.' : 'Aturan .htaccess belum lengkap.');

$router = (string) @file_get_contents(APP_ROOT . '/tools/router.php');
$routerOk = str_contains($router, '/includes/') && str_contains($router, '/tools/')
    && str_contains($router, 'config.php');
$addCheck('Router memblokir folder internal', $routerOk,
    $routerOk ? 'Akses langsung ke includes/tools/config ditolak.' : 'Router belum memblokir semua path sensitif.');

$uploadHtaccess = (string) @file_get_contents(APP_ROOT . '/uploads/menu/.htaccess');
$uploadOk = stripos($uploadHtaccess, 'php') !== false
    && (stripos($uploadHtaccess, 'Deny') !== false || stripos($uploadHtaccess, 'RemoveHandler') !== false);
$addCheck('Upload tidak bisa menjalankan PHP', $uploadOk,
    $uploadOk ? 'Skrip di folder upload ditolak/dimatikan.' : 'Tambahkan proteksi .htaccess di uploads.');

$addCheck('Cookie sesi HttpOnly', (bool) ini_get('session.cookie_httponly'),
    (bool) ini_get('session.cookie_httponly') ? 'Cookie tidak bisa dibaca JavaScript.' : 'Aktifkan session.cookie_httponly.');

$headerList = array_map('strtolower', headers_list());
$hasHeaders = false;
foreach ($headerList as $header) {
    if (str_starts_with($header, 'x-content-type-options:') || str_starts_with($header, 'x-frame-options:')) {
        $hasHeaders = true;
        break;
    }
}
$addCheck('Header keamanan aktif', $hasHeaders,
    $hasHeaders ? 'X-Content-Type-Options / X-Frame-Options terkirim.' : 'Header keamanan tidak terdeteksi.');

$backups = glob(APP_ROOT . '/backups/*.zip') ?: [];
$addCheck('Backup database tersedia', count($backups) > 0,
    count($backups) > 0 ? count($backups) . ' file backup ditemukan.' : 'Belum ada backup — jalankan tools/backup.ps1.');

$passed = count(array_filter($checks, static fn(array $check): bool => $check['ok']));
$totalChecks = count($checks);
$score = $totalChecks > 0 ? (int) round(($passed / $totalChecks) * 100) : 0;

$pageTitle = 'Pusat keamanan';
$active = 'pusat_keamanan';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="page-head">
        <div>
            <span class="eyebrow">🛡️ Monitor keamanan</span>
            <h1>Pusat keamanan</h1>
            <p class="section-sub">Pantau percobaan serangan, blokir IP penyerang, dan cek konfigurasi pertahanan aplikasi.</p>
        </div>
        <div class="head-actions">
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/pusat-keamanan.php?export=serangan')) ?>">⬇️ Ekspor serangan</a>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/pusat-keamanan.php?export=csv')) ?>">⬇️ Ekspor log login</a>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/keamanan.php')) ?>">🔐 Pengaturan 2FA</a>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-icon brand">🔐</span>
            <div><strong><?= (int) ($stats['sukses_hari'] ?? 0) ?></strong><span>Login sukses hari ini</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon amber">⚠️</span>
            <div><strong><?= (int) ($stats['gagal_24'] ?? 0) ?></strong><span>Login gagal 24 jam</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon blue">🚨</span>
            <div><strong><?= (int) ($stats['curiga_24'] ?? 0) ?></strong><span>Mencurigakan 24 jam</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon green">🚫</span>
            <div><strong><?= $activeBlocks ?></strong><span>IP diblokir aktif</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon red">💥</span>
            <div><strong><?= (int) ($attackStats['serangan_24'] ?? 0) ?></strong><span>Serangan aplikasi 24 jam</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon blue">🌐</span>
            <div><strong><?= (int) ($attackStats['ip_24'] ?? 0) ?></strong><span>IP penyerang 24 jam</span></div>
        </div>
    </div>

    <div class="two-col wide-left">
        <div class="panel">
            <div class="panel-head row-between">
                <div>
                    <h2>Skor pertahanan</h2>
                    <p><?= $passed ?> dari <?= $totalChecks ?> pemeriksaan lulus.</p>
                </div>
                <span class="badge <?= $score >= 80 ? 'badge-green' : ($score >= 60 ? 'badge-amber' : 'badge-red') ?>">
                    <?= $score ?>%
                </span>
            </div>

            <div class="score-bar" aria-hidden="true">
                <span style="width: <?= $score ?>%"></span>
            </div>

            <ul class="check-list">
                <?php foreach ($checks as $check): ?>
                    <li class="<?= $check['ok'] ? 'is-ok' : 'is-warn' ?>">
                        <span class="check-icon"><?= $check['ok'] ? '✅' : '⚠️' ?></span>
                        <div>
                            <strong><?= e($check['label']) ?></strong>
                            <?php if ($check['detail'] !== ''): ?>
                                <small><?= e($check['detail']) ?></small>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="stack">
            <div class="panel">
                <div class="panel-head">
                    <h2>Blokir IP manual</h2>
                    <p>Tambahkan alamat IP ke daftar blokir. IP dengan 50+ login gagal dalam 15 menit juga diblokir otomatis selama 6 jam.</p>
                </div>
                <form method="post" class="stack-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="blokir">
                    <label class="field">
                        <span>Alamat IP</span>
                        <input type="text" name="ip" placeholder="contoh: 203.0.113.10" required>
                    </label>
                    <label class="field">
                        <span>Alasan <small>(opsional)</small></span>
                        <input type="text" name="alasan" maxlength="255" placeholder="Brute force login">
                    </label>
                    <label class="field">
                        <span>Durasi</span>
                        <select name="durasi">
                            <option value="1">1 jam</option>
                            <option value="24" selected>24 jam</option>
                            <option value="168">7 hari</option>
                            <option value="0">Permanen</option>
                        </select>
                    </label>
                    <button class="btn btn-primary btn-block" type="submit">Blokir IP</button>
                </form>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h2>Email paling sering diserang</h2>
                    <p>7 hari terakhir.</p>
                </div>
                <?php if (!$topEmails): ?>
                    <p class="muted small">Belum ada percobaan gagal.</p>
                <?php else: ?>
                    <div class="attack-list">
                        <?php foreach ($topEmails as $row): ?>
                            <div class="attack-item">
                                <div>
                                    <strong><?= e($row['email']) ?></strong>
                                    <small><?= e(date('d M H:i', strtotime((string) $row['terakhir']))) ?></small>
                                </div>
                                <span class="badge badge-amber"><?= (int) $row['percobaan'] ?>×</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head row-between">
            <div>
                <h2>IP paling sering gagal login</h2>
                <p>7 hari terakhir. Blokir IP yang jelas melakukan brute force.</p>
            </div>
            <a class="link-more" href="<?= e(url('admin/login-history.php')) ?>">Riwayat lengkap →</a>
        </div>

        <?php if (!$topIps): ?>
            <div class="empty-inline"><span>🛡️</span><p>Belum ada percobaan login gagal.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>IP</th><th>Percobaan</th><th>Email unik</th><th>Mencurigakan</th><th>Terakhir</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topIps as $row): ?>
                            <?php
                            $isBlocked = false;
                            foreach ($blocks as $block) {
                                if ($block['ip'] === $row['ip']
                                    && ($block['expires_at'] === null || strtotime((string) $block['expires_at']) > time())) {
                                    $isBlocked = true;
                                    break;
                                }
                            }
                            ?>
                            <tr>
                                <td><strong><?= e($row['ip']) ?></strong></td>
                                <td><span class="badge <?= (int) $row['percobaan'] >= 10 ? 'badge-red' : 'badge-amber' ?>"><?= (int) $row['percobaan'] ?>×</span></td>
                                <td><?= (int) $row['email_unik'] ?></td>
                                <td><?= (int) $row['curiga'] ?></td>
                                <td class="nowrap muted"><?= e(date('d M Y H:i', strtotime((string) $row['terakhir']))) ?></td>
                                <td>
                                    <?php if ($isBlocked): ?>
                                        <span class="badge badge-gray">Diblokir</span>
                                    <?php else: ?>
                                        <form method="post" data-confirm="Blokir IP <?= e($row['ip']) ?> selama 24 jam?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="blokir">
                                            <input type="hidden" name="ip" value="<?= e($row['ip']) ?>">
                                            <input type="hidden" name="durasi" value="24">
                                            <input type="hidden" name="alasan" value="Brute force login (otomatis dari monitor)">
                                            <button class="btn btn-ghost btn-sm" type="submit">Blokir</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-head row-between">
            <div>
                <h2>Serangan ke aplikasi</h2>
                <p>SQL injection, XSS, path traversal, probing file sensitif, command injection, dan scanner. 7 hari terakhir.</p>
            </div>
            <span class="badge <?= (int) ($attackStats['serangan_7'] ?? 0) > 0 ? 'badge-amber' : 'badge-green' ?>">
                <?= (int) ($attackStats['serangan_7'] ?? 0) ?> percobaan
            </span>
        </div>

        <?php if (!$attackEvents): ?>
            <div class="empty-inline"><span>✅</span><p>Belum ada pola serangan yang terdeteksi.</p></div>
        <?php else: ?>
            <?php if ($attackCategories): ?>
                <div class="attack-summary">
                    <?php foreach ($attackCategories as $kategori): ?>
                        <?php $meta = security_attack_meta((string) $kategori['kategori']); ?>
                        <span class="badge <?= e($meta['class']) ?>">
                            <?= e($meta['label']) ?>: <?= (int) $kategori['total'] ?>× / <?= (int) $kategori['ip_unik'] ?> IP
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>Terakhir</th><th>IP</th><th>Jenis</th><th>Path / detail</th><th>Hit</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attackEvents as $event): ?>
                            <?php
                            $meta = security_attack_meta((string) $event['kategori']);
                            $eventBlocked = false;
                            foreach ($blocks as $block) {
                                if ($block['ip'] === $event['ip']
                                    && ($block['expires_at'] === null || strtotime((string) $block['expires_at']) > time())) {
                                    $eventBlocked = true;
                                    break;
                                }
                            }
                            ?>
                            <tr>
                                <td class="nowrap muted"><?= e(date('d M Y H:i', strtotime((string) $event['last_seen_at']))) ?></td>
                                <td><strong><?= e($event['ip']) ?></strong></td>
                                <td><span class="badge <?= e($meta['class']) ?>"><?= e($meta['label']) ?></span></td>
                                <td>
                                    <span class="path-cell"><?= e($event['path']) ?></span>
                                    <?php if (!empty($event['detail'])): ?>
                                        <small class="block muted"><?= e($event['detail']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?= (int) $event['hit_count'] >= 10 ? 'badge-red' : 'badge-amber' ?>"><?= (int) $event['hit_count'] ?>×</span></td>
                                <td>
                                    <?php if ($eventBlocked): ?>
                                        <span class="badge badge-gray">Diblokir</span>
                                    <?php elseif (in_array($event['ip'], ['127.0.0.1', '::1'], true) || $event['ip'] === client_ip()): ?>
                                        <span class="badge badge-gray">Lokal</span>
                                    <?php else: ?>
                                        <form method="post" data-confirm="Blokir IP <?= e($event['ip']) ?> selama 24 jam?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="blokir">
                                            <input type="hidden" name="ip" value="<?= e($event['ip']) ?>">
                                            <input type="hidden" name="durasi" value="24">
                                            <input type="hidden" name="alasan" value="Serangan aplikasi terdeteksi monitor">
                                            <button class="btn btn-ghost btn-sm" type="submit">Blokir</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-head row-between">
            <div>
                <h2>Aktivitas mencurigakan terbaru</h2>
                <p>Deteksi otomatis: email tak terdaftar, brute force, IP baru, dan kode 2FA salah.</p>
            </div>
            <a class="link-more" href="<?= e(url('admin/login-history.php?suspicious=1')) ?>">Lihat semua →</a>
        </div>

        <?php if (!$recentSuspicious): ?>
            <div class="empty-inline"><span>✅</span><p>Belum ada aktivitas mencurigakan.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>Waktu</th><th>Email</th><th>Status</th><th>IP</th><th>Alasan</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentSuspicious as $row): ?>
                            <?php $meta = login_history_status_meta((string) $row['status']); ?>
                            <tr>
                                <td class="nowrap"><?= e(date('d M Y H:i', strtotime((string) $row['created_at']))) ?></td>
                                <td><?= e($row['email']) ?></td>
                                <td><span class="badge <?= e($meta['class']) ?>"><?= e($meta['label']) ?></span></td>
                                <td><?= e($row['ip']) ?></td>
                                <td class="muted"><?= e($row['suspicion_reason'] ?: login_history_reason_label((string) $row['reason'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-head row-between">
            <div>
                <h2>Daftar IP diblokir</h2>
                <p><?= count($blocks) ?> entri. IP yang diblokir mendapat halaman 403 dan aksinya dihitung.</p>
            </div>
            <form method="post" data-confirm="Hapus semua blokir yang sudah kedaluwarsa?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="bersihkan">
                <button class="btn btn-ghost btn-sm" type="submit">Bersihkan kedaluwarsa</button>
            </form>
        </div>

        <?php if (!$blocks): ?>
            <div class="empty-inline"><span>🛡️</span><p>Belum ada IP yang diblokir.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>IP</th><th>Alasan</th><th>Diblokir oleh</th><th>Berlaku sampai</th><th>Hit</th><th>Terakhir hit</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($blocks as $block): ?>
                            <?php
                            $expired = $block['expires_at'] !== null && strtotime((string) $block['expires_at']) <= time();
                            ?>
                            <tr>
                                <td><strong><?= e($block['ip']) ?></strong></td>
                                <td class="muted"><?= e($block['alasan'] ?: '—') ?></td>
                                <td><?= e($block['admin_nama'] ?: '—') ?></td>
                                <td class="nowrap">
                                    <?php if ($block['expires_at'] === null): ?>
                                        <span class="badge badge-red">Permanen</span>
                                    <?php elseif ($expired): ?>
                                        <span class="badge badge-gray">Kedaluwarsa</span>
                                    <?php else: ?>
                                        <?= e(date('d M Y H:i', strtotime((string) $block['expires_at']))) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= (int) $block['hit_count'] ?></td>
                                <td class="nowrap muted"><?= e($block['last_hit_at'] ? date('d M Y H:i', strtotime((string) $block['last_hit_at'])) : '—') ?></td>
                                <td>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="buka">
                                        <input type="hidden" name="id" value="<?= (int) $block['id'] ?>">
                                        <button class="btn btn-ghost btn-sm" type="submit">Buka blokir</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-head">
            <h2>Tren 7 hari terakhir</h2>
            <p>Jumlah percobaan login gagal dan IP unik per hari.</p>
        </div>
        <?php if (!$daily): ?>
            <p class="muted small">Belum ada data.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>Tanggal</th><th>Percobaan gagal</th><th>IP unik</th><th>Mencurigakan</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($daily as $row): ?>
                            <tr>
                                <td><?= e(date('d M Y', strtotime((string) $row['tanggal']))) ?></td>
                                <td><?= (int) $row['percobaan'] ?></td>
                                <td><?= (int) $row['ip_unik'] ?></td>
                                <td><?= (int) $row['curiga'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
