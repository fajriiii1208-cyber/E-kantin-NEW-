<?php
require __DIR__ . '/../config.php';

$user = require_role('admin');

/* Kirim ringkasan login hari ini ke email admin. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = post_str('action');

    if ($action === 'send_digest') {
        $recipients = admin_alert_recipients($pdo);
        $digestFilters = login_history_filters([
            'from' => date('Y-m-d'),
            'to'   => date('Y-m-d'),
        ]);
        $digestRows = login_history_fetch($pdo, $digestFilters, 5000);

        if (!$recipients) {
            flash('error', 'Belum ada email admin aktif untuk menerima ringkasan.');
        } elseif (!mail_configured()) {
            flash('error', 'Email belum dikonfigurasi. Isi MAIL_* di config.local.php terlebih dahulu.');
        } else {
            $html = login_history_email_table(
                $digestRows,
                'Ringkasan login E-Kantin',
                date('d/m/Y')
            );
            $text = 'Ringkasan login E-Kantin tanggal ' . date('d/m/Y')
                . '. Total ' . count($digestRows) . ' catatan. Buka panel admin untuk detail.';
            $csv = login_history_csv($digestRows);

            $sent = send_email(
                $recipients,
                '[E-Kantin] Ringkasan login ' . date('d/m/Y'),
                $html,
                $text,
                [[
                    'name' => 'riwayat-login-' . date('Ymd') . '.csv',
                    'type' => 'text/csv',
                    'data' => $csv,
                ]]
            );

            flash(
                $sent ? 'success' : 'error',
                $sent
                    ? 'Ringkasan login terkirim ke ' . implode(', ', $recipients) . '.'
                    : 'Gagal mengirim email: ' . mail_last_error()
            );
        }
    }

    redirect('admin/login-history.php');
}

$filters = login_history_filters($_GET);
$perPage = 40;
$total = login_history_count($pdo, $filters);
$pages = max(1, (int) ceil($total / $perPage));
$page = max(1, (int) ($_GET['page'] ?? 1));
if ($page > $pages) {
    $page = $pages;
}
$rows = login_history_fetch($pdo, $filters, $perPage, ($page - 1) * $perPage);
$summary = login_history_summary($pdo);

$queryParams = array_filter([
    'email'      => $filters['email'],
    'ip'         => $filters['ip'],
    'status'     => $filters['status'],
    'scope'      => $filters['scope'],
    'from'       => $filters['from'],
    'to'         => $filters['to'],
    'suspicious' => $filters['suspicious'] ? '1' : '',
], static fn (string $value): bool => $value !== '');
$queryString = http_build_query($queryParams);
$exportQuery = $queryString !== '' ? '&' . $queryString : '';

$mailReady = mail_configured();
$mailRecipients = admin_alert_recipients($pdo);

$pageTitle = 'Riwayat login';
$active = 'login_history';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="page-head">
        <div>
            <span class="eyebrow">🕵️ Keamanan akun</span>
            <h1>Riwayat login &amp; penyusup</h1>
            <p class="section-sub">Pantau siapa yang masuk, dari mana, dan aktivitas yang tidak biasa.</p>
        </div>
        <div class="head-actions">
            <a class="btn btn-primary btn-sm" href="<?= e(url('admin/login-history-export.php?format=xls' . $exportQuery)) ?>">⬇️ Excel</a>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/login-history-export.php?format=csv' . $exportQuery)) ?>">⬇️ CSV</a>
        </div>
    </div>

    <?php if ($mailReady): ?>
        <div class="alert alert-success">
            Peringatan login mencurigakan dikirim ke
            <strong><?= e(implode(', ', $mailRecipients) ?: 'email admin') ?></strong>.
        </div>
    <?php else: ?>
        <div class="alert alert-warning">
            Riwayat login tetap dicatat dan bisa diekspor ke Excel.
            Peringatan email otomatis belum aktif.
        </div>
    <?php endif; ?>

    <?php if ((int) ($summary['curiga_24jam'] ?? 0) > 0): ?>
        <div class="alert alert-error alert-action">
            <span>🚨 Ada <strong><?= (int) $summary['curiga_24jam'] ?> aktivitas mencurigakan</strong> dalam 24 jam terakhir.</span>
            <a class="btn btn-sm btn-primary" href="<?= e(url('admin/login-history.php?suspicious=1')) ?>">Lihat sekarang</a>
        </div>
    <?php endif; ?>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-icon green">✅</span>
            <div><strong><?= (int) ($summary['sukses_hari_ini'] ?? 0) ?></strong><span>Login berhasil hari ini</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon red">⛔</span>
            <div><strong><?= (int) ($summary['gagal_hari_ini'] ?? 0) ?></strong><span>Percobaan gagal hari ini</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon amber">🚨</span>
            <div><strong><?= (int) ($summary['curiga_24jam'] ?? 0) ?></strong><span>Mencurigakan (24 jam)</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon blue">🌐</span>
            <div><strong><?= (int) ($summary['ip_hari_ini'] ?? 0) ?></strong><span>IP unik hari ini</span></div>
        </div>
    </div>

    <form class="report-filter" method="get" action="<?= e(url('admin/login-history.php')) ?>">
        <label class="field">
            <span>Email / nama</span>
            <input type="text" name="email" value="<?= e($filters['email']) ?>" placeholder="cari email">
        </label>
        <label class="field">
            <span>IP</span>
            <input type="text" name="ip" value="<?= e($filters['ip']) ?>" placeholder="mis. 192.168">
        </label>
        <label class="field">
            <span>Status</span>
            <select name="status">
                <option value="">Semua status</option>
                <?php foreach (login_history_statuses() as $status): ?>
                    <?php $meta = login_history_status_meta($status); ?>
                    <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field">
            <span>Portal</span>
            <select name="scope">
                <option value="">Semua portal</option>
                <option value="siswa" <?= $filters['scope'] === 'siswa' ? 'selected' : '' ?>>Siswa</option>
                <option value="staff" <?= $filters['scope'] === 'staff' ? 'selected' : '' ?>>Admin / Kantin</option>
                <option value="2fa" <?= $filters['scope'] === '2fa' ? 'selected' : '' ?>>Verifikasi 2FA</option>
            </select>
        </label>
        <label class="field">
            <span>Dari tanggal</span>
            <input type="date" name="from" value="<?= e($filters['from']) ?>">
        </label>
        <label class="field">
            <span>Sampai tanggal</span>
            <input type="date" name="to" value="<?= e($filters['to']) ?>">
        </label>
        <label class="field">
            <span>Kecurigaan</span>
            <select name="suspicious">
                <option value="">Semua</option>
                <option value="1" <?= $filters['suspicious'] ? 'selected' : '' ?>>Hanya mencurigakan</option>
            </select>
        </label>
        <button class="btn btn-primary" type="submit">Terapkan</button>
    </form>

    <div class="panel">
        <div class="panel-head row-between">
            <div>
                <h2>Catatan login</h2>
                <p><?= number_format($total, 0, ',', '.') ?> catatan · halaman <?= $page ?> dari <?= $pages ?>.</p>
            </div>
            <?php if ($mailReady): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="send_digest">
                    <button class="btn btn-ghost btn-sm" type="submit">✉️ Kirim ringkasan hari ini</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (!$rows): ?>
            <div class="empty-inline"><span>🕵️</span><p>Tidak ada catatan login pada filter ini.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table login-history-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Email</th>
                            <th>Nama</th>
                            <th>Portal</th>
                            <th>Status</th>
                            <th>Alasan</th>
                            <th>IP</th>
                            <th>Perangkat</th>
                            <th>Curiga</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <?php $meta = login_history_status_meta((string) $row['status']); ?>
                            <tr class="<?= (int) $row['is_suspicious'] === 1 ? 'is-suspicious' : '' ?>">
                                <td class="nowrap muted"><?= e(date('d/m/Y H:i:s', strtotime((string) $row['created_at']))) ?></td>
                                <td>
                                    <strong><?= e($row['email']) ?></strong>
                                    <?php if (empty($row['user_id'])): ?>
                                        <br><small class="muted">tidak terdaftar</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= e($row['nama'] ?? '-') ?>
                                    <?php if (!empty($row['role'])): ?>
                                        <br><small class="muted"><?= e(role_label((string) $row['role'])) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(login_history_scope_label((string) $row['scope'])) ?></td>
                                <td><span class="badge <?= e($meta['class']) ?>"><?= e($meta['label']) ?></span></td>
                                <td class="muted"><?= e(login_history_reason_label($row['reason'] ?? '')) ?></td>
                                <td class="nowrap"><code><?= e($row['ip']) ?></code></td>
                                <td class="muted"><?= e(login_device_label($row['user_agent'] ?? '')) ?></td>
                                <td>
                                    <?php if ((int) $row['is_suspicious'] === 1): ?>
                                        <span class="badge badge-red" title="<?= e($row['suspicion_reason'] ?? '') ?>">⚠️ Ya</span>
                                        <br><small class="muted"><?= e($row['suspicion_reason'] ?? '') ?></small>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($pages > 1): ?>
                <?php
                $pageLink = static function (int $target) use ($queryParams): string {
                    $params = $queryParams;
                    $params['page'] = (string) $target;
                    return url('admin/login-history.php?' . http_build_query($params));
                };
                ?>
                <div class="pager">
                    <?php if ($page > 1): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= e($pageLink($page - 1)) ?>">← Sebelumnya</a>
                    <?php endif; ?>
                    <span class="muted">Halaman <?= $page ?> / <?= $pages ?></span>
                    <?php if ($page < $pages): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= e($pageLink($page + 1)) ?>">Berikutnya →</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-head">
            <h2>Cara kerja deteksi</h2>
        </div>
        <ul class="section-sub" style="line-height:1.9;padding-left:20px;">
            <li>Setiap percobaan login dicatat: email, status, IP, dan perangkat.</li>
            <li>Ditandai <strong>mencurigakan</strong> jika: email tidak terdaftar, ≥5 kegagalan dalam 15 menit, login berhasil dari IP baru, atau kode 2FA salah berulang.</li>
            <li>Peringatan email dikirim otomatis (maksimal sekali per 10 menit) bila email sudah dikonfigurasi.</li>
            <li>Riwayat disimpan 180 hari, lalu dibersihkan otomatis.</li>
        </ul>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
