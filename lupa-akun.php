<?php
require __DIR__ . '/config.php';

if (current_user()) {
    redirect(dashboard_for(current_user()['role']));
}

$nama = '';
$noHp = '';
$error = '';
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $nama = post_str('nama');
    $noHp = post_str('no_hp');
    $ip = client_ip();

    if (mb_strlen($nama) < 3) {
        $error = 'Nama minimal 3 karakter.';
    } elseif (recovery_normalize_phone($noHp) === '') {
        $error = 'Nomor HP wajib diisi.';
    } elseif (recovery_throttled($pdo, $ip)) {
        $error = 'Terlalu banyak permintaan. Coba lagi dalam beberapa menit.';
    } else {
        $target = recovery_find_user_identity($pdo, $nama, $noHp);
        $requestId = recovery_create_account_request($pdo, $ip, $nama, $noHp, $target);

        if ($target && mail_configured()) {
            $sent = recovery_send_account_email($target);
            if ($sent) {
                $pdo->prepare("UPDATE account_recovery SET status = 'terkirim', diproses_at = NOW()
                               WHERE id = ?")
                    ->execute([$requestId]);
            }
        }

        // Pesan sama baik akun ditemukan maupun tidak.
        $done = true;
    }
}

$mailReady = mail_configured();
$pageTitle = 'Lupa akun';
$active = 'login';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-layout single">
    <div class="auth-card">
        <a class="auth-brand" href="<?= e(url('index.php')) ?>">
            <span class="brand-mark">🔎</span>
            <span class="auth-brand-text">
                <strong>E-Kantin</strong>
                <small>Pemulihan akun</small>
            </span>
        </a>
        <span class="eyebrow">Lupa akun</span>
        <h1>Cari email akun</h1>

        <?php if ($done): ?>
            <div class="alert alert-success">
                Jika nama dan nomor HP cocok dengan akun terdaftar, informasi akun sudah diproses.
                <?php if ($mailReady): ?>
                    Cek inbox dan folder spam pada email yang terdaftar.
                <?php else: ?>
                    Email otomatis belum aktif, jadi permintaan diteruskan ke admin.
                <?php endif; ?>
            </div>
            <p class="auth-sub">Tetap tidak menemukan akun? Coba ejaan nama dan nomor HP yang dipakai saat mendaftar.</p>
            <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>">Kembali ke halaman masuk</a>
        <?php else: ?>
            <p class="auth-sub">Masukkan nama lengkap dan nomor HP yang dipakai saat mendaftar. Kami akan mengirim email akun ke alamat yang terdaftar.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" class="stack-form">
                <?= csrf_field() ?>
                <label class="field">
                    <span>Nama lengkap</span>
                    <input type="text" name="nama" value="<?= e($nama) ?>"
                           placeholder="Nama saat mendaftar" autocomplete="name" required>
                </label>
                <label class="field">
                    <span>Nomor HP</span>
                    <input type="tel" name="no_hp" value="<?= e($noHp) ?>"
                           placeholder="08xxxxxxxxxx" autocomplete="tel" required>
                </label>
                <button class="btn btn-primary btn-block" type="submit">Cari akun</button>
            </form>

            <?php if (!$mailReady): ?>
                <div class="alert alert-warning" style="margin-top:14px">
                    Pengiriman email otomatis belum aktif. Permintaan akan masuk ke antrean admin.
                </div>
            <?php endif; ?>

            <p class="auth-switch">
                Ingat akunmu? <a href="<?= e(url('login.php')) ?>">Masuk di sini</a>
            </p>
            <p class="auth-switch">
                Lupa password? <a href="<?= e(url('lupa-password.php')) ?>">Atur ulang password</a>
            </p>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
