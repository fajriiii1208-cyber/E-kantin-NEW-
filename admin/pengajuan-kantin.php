<?php
require __DIR__ . '/../config.php';

$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = post_str('action');
    $id = (int) ($_POST['id'] ?? 0);
    $catatan = mb_substr(post_str('catatan_admin'), 0, 255);

    if ($id <= 0 || !in_array($action, ['setujui', 'tolak'], true)) {
        flash('error', 'Aksi pengajuan tidak valid.');
        redirect('admin/pengajuan-kantin.php');
    }

    if ($action === 'setujui') {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT * FROM pengajuan_kantin WHERE id = ? AND status = 'menunggu' FOR UPDATE");
            $stmt->execute([$id]);
            $pengajuan = $stmt->fetch();

            if (!$pengajuan) {
                throw new RuntimeException('Pengajuan tidak ditemukan atau sudah diproses.');
            }

            $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $check->execute([$pengajuan['email']]);
            if ((int) $check->fetchColumn() > 0) {
                throw new RuntimeException('Email pengelola sudah dipakai akun lain. Minta pengaju memakai email berbeda.');
            }

            $insertKantin = $pdo->prepare(
                'INSERT INTO kantin (nama, deskripsi, lokasi, is_open) VALUES (?, ?, ?, 0)'
            );
            $insertKantin->execute([
                $pengajuan['nama_kantin'],
                $pengajuan['deskripsi'],
                $pengajuan['lokasi'],
            ]);
            $kantinId = (int) $pdo->lastInsertId();

            $insertUser = $pdo->prepare(
                "INSERT INTO users (nama, email, password, role, no_hp, kantin_id, is_active)
                 VALUES (?, ?, ?, 'kantin', ?, ?, 1)"
            );
            $insertUser->execute([
                $pengajuan['nama_pengelola'],
                $pengajuan['email'],
                $pengajuan['password'],
                $pengajuan['no_hp'],
                $kantinId,
            ]);

            $update = $pdo->prepare(
                "UPDATE pengajuan_kantin
                 SET status = 'disetujui', catatan_admin = ?, diproses_oleh = ?, diproses_at = NOW()
                 WHERE id = ?"
            );
            $update->execute([$catatan !== '' ? $catatan : null, (int) $user['id'], $id]);

            $pdo->commit();
            flash('success', 'Kantin "' . $pengajuan['nama_kantin'] . '" disetujui. Akun pengelola sudah aktif dan bisa login.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('error', $exception instanceof RuntimeException
                ? $exception->getMessage()
                : safe_error_message($exception, 'Gagal menyetujui pengajuan. Silakan coba lagi.'));
        }
    } else {
        $stmt = $pdo->prepare(
            "UPDATE pengajuan_kantin
             SET status = 'ditolak', catatan_admin = ?, diproses_oleh = ?, diproses_at = NOW()
             WHERE id = ? AND status = 'menunggu'"
        );
        $stmt->execute([$catatan !== '' ? $catatan : null, (int) $user['id'], $id]);

        flash($stmt->rowCount() > 0 ? 'success' : 'error',
            $stmt->rowCount() > 0 ? 'Pengajuan ditolak.' : 'Pengajuan tidak ditemukan atau sudah diproses.');
    }

    redirect('admin/pengajuan-kantin.php');
}

$menunggu = $pdo->query(
    "SELECT * FROM pengajuan_kantin WHERE status = 'menunggu' ORDER BY created_at ASC, id ASC"
)->fetchAll();

$riwayat = $pdo->query(
    "SELECT p.*, u.nama AS admin_nama
     FROM pengajuan_kantin p
     LEFT JOIN users u ON u.id = p.diproses_oleh
     WHERE p.status <> 'menunggu'
     ORDER BY p.diproses_at DESC, p.id DESC
     LIMIT 50"
)->fetchAll();

$pageTitle = 'Pengajuan kantin';
$active = 'pengajuan';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="page-head">
        <div>
            <span class="eyebrow">Manajemen kantin</span>
            <h1>Pengajuan kantin</h1>
            <p class="section-sub">Setujui pengajuan kantin baru dari calon pengelola. Setelah disetujui, kantin dan akun pengelola langsung dibuat.</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/kantin.php')) ?>">Kelola kantin →</a>
    </div>

    <?php if (!$menunggu): ?>
        <div class="empty-state">
            <span class="empty-emoji">📭</span>
            <h3>Tidak ada pengajuan menunggu</h3>
            <p>Pengajuan kantin baru dari halaman <a href="<?= e(url('daftar-kantin.php')) ?>">Daftar pengelola</a> akan muncul di sini.</p>
        </div>
    <?php else: ?>
        <div class="pengajuan-grid">
            <?php foreach ($menunggu as $item): ?>
                <article class="panel pengajuan-card">
                    <div class="pengajuan-head">
                        <div>
                            <h3><?= e($item['nama_kantin']) ?></h3>
                            <p><?= e($item['lokasi'] ?: 'Lokasi belum diisi') ?></p>
                        </div>
                        <span class="badge badge-amber">Menunggu</span>
                    </div>

                    <?php if (!empty($item['deskripsi'])): ?>
                        <p class="pengajuan-desc"><?= e($item['deskripsi']) ?></p>
                    <?php endif; ?>

                    <dl class="pengajuan-meta">
                        <div><dt>Pengelola</dt><dd><?= e($item['nama_pengelola']) ?></dd></div>
                        <div><dt>Email</dt><dd><?= e($item['email']) ?></dd></div>
                        <div><dt>No. HP</dt><dd><?= e($item['no_hp'] ?: '—') ?></dd></div>
                        <div><dt>Diajukan</dt><dd><?= e(date('d M Y H:i', strtotime((string) $item['created_at']))) ?></dd></div>
                    </dl>

                    <form method="post" class="pengajuan-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="setujui">
                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                        <input type="text" name="catatan_admin" maxlength="255" placeholder="Catatan untuk pengaju (opsional)">
                        <button class="btn btn-primary btn-sm" type="submit">Setujui</button>
                    </form>

                    <form method="post" class="pengajuan-reject" data-confirm="Tolak pengajuan kantin ini?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="tolak">
                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                        <button class="btn btn-ghost btn-sm" type="submit">Tolak pengajuan</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="panel">
        <div class="panel-head">
            <h2>Riwayat pengajuan</h2>
            <p><?= count($riwayat) ?> pengajuan sudah diproses.</p>
        </div>

        <?php if (!$riwayat): ?>
            <p class="muted small">Belum ada riwayat.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>Kantin</th><th>Pengelola</th><th>Status</th><th>Diproses oleh</th><th>Catatan</th><th>Tanggal</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($riwayat as $item): ?>
                            <tr>
                                <td>
                                    <strong><?= e($item['nama_kantin']) ?></strong>
                                    <small class="block muted"><?= e($item['lokasi'] ?: '—') ?></small>
                                </td>
                                <td>
                                    <?= e($item['nama_pengelola']) ?>
                                    <small class="block muted"><?= e($item['email']) ?></small>
                                </td>
                                <td>
                                    <span class="badge <?= $item['status'] === 'disetujui' ? 'badge-green' : 'badge-red' ?>">
                                        <?= e(ucfirst($item['status'])) ?>
                                    </span>
                                </td>
                                <td><?= e($item['admin_nama'] ?: '—') ?></td>
                                <td><?= e($item['catatan_admin'] ?: '—') ?></td>
                                <td><?= e($item['diproses_at'] ? date('d M Y H:i', strtotime((string) $item['diproses_at'])) : '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
