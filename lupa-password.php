<?php
require __DIR__ . '/config.php';

if (current_user()) {
    redirect(dashboard_for(current_user()['role']));
}

$email = '';
$error = '';
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = strtolower(post_str('email'));
    $ip = client_ip();

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (recovery_throttled($pdo, $ip, $email)) {
        $error = 'Terlalu banyak permintaan. Coba lagi dalam beberapa menit.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $target = $stmt->fetch();

        if ($target) {
            $request = recovery_create_password_request($pdo, $target, $ip);

            if (mail_configured()) {
                $sent = recovery_send_password_email(
                    $target,
                    $request['token'],
                    $request['expires_at']
                );
                if ($sent) {
                    $pdo->prepare("UPDATE account_recovery SET status = 'terkirim' WHERE id = ?")
                        ->execute([$request['id']]);
                }
            }
        }

        // Selalu tampilkan pesan yang sama agar email tidak bisa ditebak.
        $done = true;
    }
}

$mailReady = mail_configured();
$pageTitle = 'Lupa password';
$active = 'login';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-layout single">
    <div class="auth-card">
        <a class="auth-brand" href="<?= e(url('index.php')) ?>">
            <span class="brand-mark">🔐</span>
            <span class="auth-brand-text">
                <strong>E-Kantin</strong>
                <small>Pemulihan akun</small>
            </span>
        </a>
        <span class="eyebrow">Lupa password</span>
        <h1>Atur ulang password</h1>

        <?php if ($done): ?>
            <div class="alert alert-success">
                Jika email tersebut terdaftar, tautan atur ulang password sudah dibuat.
                <?php if ($mailReady): ?>
                    Cek inbox dan folder spam. Tautan berlaku <strong>60 menit</strong>.
                <?php else: ?>
                    Email otomatis belum aktif, jadi permintaan diteruskan ke admin.
                    Admin akan mengirim tautan melalui kontak yang tersedia.
                <?php endif; ?>
            </div>
            <p class="auth-sub">Belum menerima tautan? Tunggu beberapa menit, lalu coba lagi.</p>
            <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>">Kembali ke halaman masuk</a>
        <?php else: ?>
            <p class="auth-sub">Masukkan email akunmu. Kami akan mengirim tautan untuk membuat password baru.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" class="stack-form">
                <?= csrf_field() ?>
                <label class="field">
                    <span>Email akun</span>
                    <input type="email" name="email" value="<?= e($email) ?>"
                           placeholder="nama@email.com" autocomplete="email" required>
                </label>
                <button class="btn btn-primary btn-block" type="submit">Buat tautan reset</button>
            </form>

            <?php if (!$mailReady): ?>
                <div class="alert alert-warning" style="margin-top:14px">
                    Pengiriman email otomatis belum aktif. Permintaan akan masuk ke antrean admin.
                </div>
            <?php endif; ?>

            <p class="auth-switch">
                Ingat password? <a href="<?= e(url('login.php')) ?>">Masuk di sini</a>
            </p>
            <p class="auth-switch">
                Lupa email akun? <a href="<?= e(url('lupa-akun.php')) ?>">Cari akun</a>
            </p>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
