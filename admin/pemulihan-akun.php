<?php
require __DIR__ . '/../config.php';

$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = post_str('action');
    $id = (int) ($_POST['id'] ?? 0);

    $stmt = $pdo->prepare(
        'SELECT r.*, u.nama AS user_nama, u.email AS user_email, u.role AS user_role,
                u.is_active AS user_active
         FROM account_recovery r
         LEFT JOIN users u ON u.id = r.user_id
         WHERE r.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $request = $stmt->fetch();

    if (!$request) {
        flash('error', 'Permintaan tidak ditemukan.');
        redirect('admin/pemulihan-akun.php');
    }

    if ($action === 'buat_link') {
        if ($request['jenis'] !== 'password' || !$request['user_id']) {
            flash('error', 'Permintaan ini bukan reset password.');
        } else {
            $issued = recovery_reissue_token($pdo, $request, (int) $user['id']);
            $_SESSION['_recovery_link'] = [
                'link'       => recovery_reset_link($issued['token']),
                'email'      => (string) $request['user_email'],
                'expires_at' => $issued['expires_at'],
            ];
            flash('success', 'Tautan reset baru dibuat. Salin dan kirim ke pengguna.');
        }
    } elseif ($action === 'kirim_email') {
        if (!mail_configured()) {
            flash('error', 'Email belum aktif. Isi MAIL_* di config.local.php atau kirim tautan manual.');
        } elseif ($request['jenis'] !== 'password' || !$request['user_id']) {
            flash('error', 'Permintaan ini bukan reset password.');
        } else {
            $issued = recovery_reissue_token($pdo, $request, (int) $user['id']);
            $sent = recovery_send_password_email(
                ['nama' => (string) $request['user_nama'], 'email' => (string) $request['user_email']],
                $issued['token'],
                $issued['expires_at']
            );

            if ($sent) {
                flash('success', 'Email reset terkirim ke ' . $request['user_email'] . '.');
            } else {
                $_SESSION['_recovery_link'] = [
                    'link'       => recovery_reset_link($issued['token']),
                    'email'      => (string) $request['user_email'],
                    'expires_at' => $issued['expires_at'],
                ];
                flash('error', 'Email gagal dikirim: ' . mail_last_error()
                    . ' Tautan tetap dibuat, salin manual di bawah.');
            }
        }
    } elseif ($action === 'kirim_info') {
        if (!mail_configured()) {
            flash('error', 'Email belum aktif. Sampaikan email akun secara manual.');
        } elseif ($request['jenis'] !== 'akun' || !$request['user_id']) {
            flash('error', 'Tidak ada akun yang cocok untuk permintaan ini.');
        } else {
            $sent = recovery_send_account_email([
                'nama'  => (string) $request['user_nama'],
                'email' => (string) $request['user_email'],
                'role'  => (string) $request['user_role'],
            ]);

            if ($sent) {
                $pdo->prepare(
                    "UPDATE account_recovery
                     SET status = 'terkirim', diproses_oleh = ?, diproses_at = NOW()
                     WHERE id = ?"
                )->execute([(int) $user['id'], $id]);
                flash('success', 'Info akun terkirim ke ' . $request['user_email'] . '.');
            } else {
                flash('error', 'Email gagal dikirim: ' . mail_last_error());
            }
        }
    } elseif ($action === 'selesai') {
        $pdo->prepare(
            "UPDATE account_recovery
             SET status = 'dibatalkan', diproses_oleh = ?, diproses_at = NOW()
             WHERE id = ?"
        )->execute([(int) $user['id'], $id]);
        flash('success', 'Permintaan ditandai selesai.');
    }

    redirect('admin/pemulihan-akun.php');
}

$linkFlash = $_SESSION['_recovery_link'] ?? null;
unset($_SESSION['_recovery_link']);

$rows = $pdo->query(
    'SELECT r.*, u.nama AS user_nama, u.email AS user_email, u.role AS user_role,
            u.is_active AS user_active
     FROM account_recovery r
     LEFT JOIN users u ON u.id = r.user_id
     ORDER BY r.created_at DESC, r.id DESC
     LIMIT 100'
)->fetchAll();

$activeRows = array_values(array_filter(
    $rows,
    static fn(array $row): bool => in_array((string) $row['status'], ['menunggu', 'terkirim'], true)
));
$historyRows = array_values(array_filter(
    $rows,
    static fn(array $row): bool => !in_array((string) $row['status'], ['menunggu', 'terkirim'], true)
));

$mailReady = mail_configured();

$statusMeta = static function (string $status): array {
    return match ($status) {
        'menunggu'   => ['Menunggu', 'badge-amber'],
        'terkirim'   => ['Terkirim', 'badge-blue'],
        'dipakai'    => ['Selesai', 'badge-green'],
        'dibatalkan' => ['Ditutup', 'badge-red'],
        default      => [ucfirst($status), 'badge-blue'],
    };
};

$pageTitle = 'Pemulihan akun';
$active = 'pemulihan';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="page-head">
        <div>
            <span class="eyebrow">🔑 Pemulihan</span>
            <h1>Pemulihan akun</h1>
            <p class="section-sub">Permintaan lupa password dan lupa email akun. Buat tautan reset, kirim lewat email, atau salin manual.</p>
        </div>
    </div>

    <?php if (is_array($linkFlash)): ?>
        <div class="alert alert-success">
            <strong>Tautan reset siap dikirim.</strong>
            Untuk <strong><?= e((string) ($linkFlash['email'] ?? '')) ?></strong>,
            berlaku sampai <?= e(date('d/m/Y H:i', strtotime((string) ($linkFlash['expires_at'] ?? 'now')))) ?>.
            <div style="margin-top:10px">
                <input type="text" readonly onclick="this.select()"
                       value="<?= e((string) ($linkFlash['link'] ?? '')) ?>"
                       style="width:100%;padding:9px 11px;border:1px solid var(--line);
                              border-radius:10px;font-family:Consolas,monospace;font-size:12px">
            </div>
            <small>Klik kotak di atas untuk memilih semua, lalu salin dan kirim ke pengguna.</small>
        </div>
    <?php endif; ?>

    <?php if (!$mailReady): ?>
        <div class="alert alert-warning">
            Email otomatis belum aktif. Permintaan tetap masuk ke daftar di bawah —
            gunakan tombol <strong>Buat link</strong> lalu kirim tautannya secara manual.
        </div>
    <?php endif; ?>

    <div class="panel">
        <div class="panel-head row-between">
            <div>
                <h2>Perlu ditindaklanjuti</h2>
                <p><?= count($activeRows) ?> permintaan aktif.</p>
            </div>
            <a class="link-more" href="<?= e(url('admin/pengguna.php')) ?>">Kelola pengguna →</a>
        </div>

        <?php if (!$activeRows): ?>
            <div class="empty-inline">
                <span>✅</span>
                <p>Tidak ada permintaan pemulihan yang menunggu.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Jenis</th>
                            <th>Pemohon</th>
                            <th>Akun cocok</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activeRows as $row): ?>
                            <?php [$label, $badge] = $statusMeta((string) $row['status']); ?>
                            <tr>
                                <td><?= e(date('d/m H:i', strtotime((string) $row['created_at']))) ?></td>
                                <td>
                                    <?= $row['jenis'] === 'password' ? '🔐 Password' : '🔎 Akun' ?>
                                </td>
                                <td>
                                    <strong><?= e((string) ($row['nama_input'] ?: ($row['user_nama'] ?? '—'))) ?></strong><br>
                                    <small>
                                        <?= e((string) ($row['email_input'] ?: ($row['user_email'] ?? '—'))) ?>
                                        <?php if (!empty($row['no_hp_input'])): ?>
                                            · <?= e((string) $row['no_hp_input']) ?>
                                        <?php endif; ?>
                                    </small>
                                </td>
                                <td>
                                    <?php if (!empty($row['user_email'])): ?>
                                        <strong><?= e((string) $row['user_email']) ?></strong><br>
                                        <small>
                                            <?= e(role_label((string) $row['user_role'])) ?>
                                            <?php if ((int) ($row['user_active'] ?? 1) !== 1): ?>
                                                · <span class="badge badge-amber">Nonaktif</span>
                                            <?php endif; ?>
                                        </small>
                                    <?php else: ?>
                                        <span class="muted">Tidak ada yang cocok</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?= e($badge) ?>"><?= e($label) ?></span></td>
                                <td>
                                    <div class="table-actions">
                                        <?php if ($row['jenis'] === 'password' && !empty($row['user_id'])): ?>
                                            <form method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="buat_link">
                                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                                <button class="btn btn-sm btn-primary" type="submit">Buat link</button>
                                            </form>
                                            <?php if ($mailReady): ?>
                                                <form method="post">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="kirim_email">
                                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                                    <button class="btn btn-sm btn-ghost" type="submit">Kirim email</button>
                                                </form>
                                            <?php endif; ?>
                                        <?php elseif ($row['jenis'] === 'akun' && !empty($row['user_id']) && $mailReady): ?>
                                            <form method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="kirim_info">
                                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                                <button class="btn btn-sm btn-primary" type="submit">Kirim info</button>
                                            </form>
                                        <?php endif; ?>

                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="selesai">
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <button class="btn btn-sm btn-ghost" type="submit">Tutup</button>
                                        </form>
                                    </div>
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
            <h2>Riwayat pemulihan</h2>
            <p>50 permintaan terakhir yang sudah selesai atau ditutup.</p>
        </div>

        <?php if (!$historyRows): ?>
            <div class="empty-inline"><span>🗂️</span><p>Belum ada riwayat.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Jenis</th>
                            <th>Pemohon</th>
                            <th>Akun</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historyRows as $row): ?>
                            <?php [$label, $badge] = $statusMeta((string) $row['status']); ?>
                            <tr>
                                <td><?= e(date('d/m/Y H:i', strtotime((string) $row['created_at']))) ?></td>
                                <td><?= $row['jenis'] === 'password' ? 'Password' : 'Akun' ?></td>
                                <td><?= e((string) ($row['nama_input'] ?: ($row['user_nama'] ?? '—'))) ?></td>
                                <td><?= e((string) ($row['user_email'] ?: ($row['email_input'] ?? '—'))) ?></td>
                                <td><span class="badge <?= e($badge) ?>"><?= e($label) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
