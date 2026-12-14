<?php
require __DIR__ . '/../config.php';

$user = require_role('admin');

$totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$totalAdmin = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
$pendingRecovery = (int) $pdo->query("SELECT COUNT(*) FROM account_recovery WHERE status = 'menunggu'")->fetchColumn();
$suspicious24 = (int) $pdo->query(
    'SELECT COUNT(*) FROM login_history WHERE is_suspicious = 1 AND created_at >= NOW() - INTERVAL 24 HOUR'
)->fetchColumn();
$attack24 = (int) $pdo->query(
    'SELECT COALESCE(SUM(hit_count), 0) FROM security_event WHERE last_seen_at >= NOW() - INTERVAL 24 HOUR'
)->fetchColumn();
$lastLogin = $pdo->query(
    "SELECT created_at, email FROM login_history WHERE status = 'success' ORDER BY id DESC LIMIT 1"
)->fetch();

$pageTitle = 'Pengaturan sistem';
$active = 'sistem';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="page-head">
        <div>
            <span class="eyebrow">🔧 Area sistem</span>
            <h1>Pengaturan sistem</h1>
            <p class="section-sub">Alat administrasi akun, pemulihan, dan keamanan. Pengelolaan kantin sehari-hari ada di menu utama.</p>
        </div>
        <div class="head-actions">
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/index.php')) ?>">← Dashboard kantin</a>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-icon blue">👥</span>
            <div><strong><?= $totalUsers ?></strong><span>Total akun · <?= $totalAdmin ?> admin aktif</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon amber">🔑</span>
            <div><strong><?= $pendingRecovery ?></strong><span>Permintaan pemulihan</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon brand">🕵️</span>
            <div><strong><?= $suspicious24 ?></strong><span>Login mencurigakan (24 jam)</span></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon green">🛡️</span>
            <div><strong><?= (int) $attack24 ?></strong><span>Percobaan serangan (24 jam)</span></div>
        </div>
    </div>

    <div class="two-col">
        <div class="panel">
            <div class="panel-head">
                <h2>Akun &amp; akses</h2>
                <p>Kelola pengguna, pemulihan akun, dan keamanan akun admin.</p>
            </div>
            <div class="quick-grid">
                <a class="quick-card" href="<?= e(url('admin/pengguna.php')) ?>">
                    <span>👥</span><strong>Kelola pengguna</strong><small><?= $totalUsers ?> akun · tambah admin, ubah peran, reset password</small>
                </a>
                <a class="quick-card" href="<?= e(url('admin/pemulihan-akun.php')) ?>">
                    <span>🔑</span>
                    <strong>Pemulihan akun<?php if ($pendingRecovery > 0): ?> <span class="nav-badge"><?= $pendingRecovery ?></span><?php endif; ?></strong>
                    <small>Tinjau permintaan lupa password &amp; lupa email</small>
                </a>
                <a class="quick-card" href="<?= e(url('admin/keamanan.php')) ?>">
                    <span>📱</span><strong>Keamanan akun</strong><small>Aktifkan atau atur verifikasi 2FA</small>
                </a>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">
                <h2>Keamanan &amp; audit</h2>
                <p>Pantau aktivitas masuk dan percobaan serangan.</p>
            </div>
            <div class="quick-grid">
                <a class="quick-card" href="<?= e(url('admin/pusat-keamanan.php')) ?>">
                    <span>🛡️</span><strong>Pusat keamanan</strong><small><?= (int) $attack24 ?> hit serangan · blokir IP &amp; ekspor log</small>
                </a>
                <a class="quick-card" href="<?= e(url('admin/login-history.php')) ?>">
                    <span>🕵️</span><strong>Riwayat login</strong><small><?= $suspicious24 ?> mencurigakan · siapa masuk dari mana</small>
                </a>
            </div>

            <div class="alert" style="margin-top: 1rem;">
                <span>
                    Aktivitas masuk terakhir:
                    <strong><?= $lastLogin ? e(date('d M Y H:i', strtotime((string) $lastLogin['created_at']))) : 'belum ada' ?></strong>
                    <?php if ($lastLogin): ?>oleh <?= e($lastLogin['email']) ?><?php endif; ?>
                </span>
            </div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <h2>Tentang portal ini</h2>
            <p>Portal admin difokuskan untuk pengelolaan kantin.</p>
        </div>
        <ul class="check-list">
            <li><span>🏪</span><div><strong>Menu utama</strong><small>Dashboard, Kantin, Pengajuan, Kategori, dan Laporan untuk operasional kantin.</small></div></li>
            <li><span>🔧</span><div><strong>Area sistem</strong><small>Pengguna, pemulihan akun, dan keamanan dipisah di halaman ini agar tidak mengganggu pekerjaan harian.</small></div></li>
            <li><span>🔒</span><div><strong>Keamanan tetap berjalan</strong><small>Pemantauan login dan proteksi serangan aktif di latar belakang meskipun tidak selalu ditampilkan di dashboard.</small></div></li>
        </ul>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
