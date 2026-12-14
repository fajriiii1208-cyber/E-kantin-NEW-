<?php
require __DIR__ . '/config.php';

if (current_user()) {
    redirect(dashboard_for(current_user()['role']));
}

$next = (string) ($_GET['next'] ?? '');
$email = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = strtolower(post_str('email'));
    $password = (string) ($_POST['password'] ?? '');
    $next = post_str('next');
    $clientIp = client_ip();

    $waitSeconds = max(
        login_throttle_wait('siswa'),
        login_attempt_wait($pdo, 'siswa', $email, $clientIp)
    );
    if ($waitSeconds > 0) {
        login_history_record($pdo, [
            'email'  => $email,
            'scope'  => 'siswa',
            'status' => 'blocked',
            'reason' => 'throttle',
            'ip'     => $clientIp,
        ]);
        $error = 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu ' . $waitSeconds . ' detik sebelum mencoba lagi.';
    } elseif ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $account = $stmt->fetch();

        // Hash dummy menjaga waktu respons tetap mirip saat email tidak terdaftar.
        $passwordHash = $account['password'] ?? '$2y$10$huWrsckeWJGtxWE./XjuUOz9UeRk7dOW67oojNxfsE/6YZCjlrALW';
        $passwordOk = password_verify($password, $passwordHash);

        if ($account && $passwordOk) {
            if ((int) ($account['is_active'] ?? 0) !== 1) {
                login_history_record($pdo, [
                    'user_id' => (int) $account['id'],
                    'email'   => $email,
                    'nama'    => (string) $account['nama'],
                    'role'    => (string) $account['role'],
                    'scope'   => 'siswa',
                    'status'  => 'inactive',
                    'reason'  => 'inactive',
                    'ip'      => $clientIp,
                ]);
                login_attempt_fail($pdo, 'siswa', $email, $clientIp);
                $lockedFor = login_throttle_hit('siswa');
                $error = $lockedFor > 0
                    ? 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu ' . $lockedFor . ' detik sebelum mencoba lagi.'
                    : 'Email atau password salah. Silakan coba lagi.';
            } elseif ($account['role'] !== 'siswa') {
                login_history_record($pdo, [
                    'user_id' => (int) $account['id'],
                    'email'   => $email,
                    'nama'    => (string) $account['nama'],
                    'role'    => (string) $account['role'],
                    'scope'   => 'siswa',
                    'status'  => 'wrong_portal',
                    'reason'  => 'wrong_portal',
                    'ip'      => $clientIp,
                ]);
                login_attempt_fail($pdo, 'siswa', $email, $clientIp);
                $lockedFor = login_throttle_hit('siswa');
                $error = $lockedFor > 0
                    ? 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu ' . $lockedFor . ' detik sebelum mencoba lagi.'
                    : 'Email atau password salah. Silakan coba lagi.';
            } else {
                login_history_record($pdo, [
                    'user_id' => (int) $account['id'],
                    'email'   => $email,
                    'nama'    => (string) $account['nama'],
                    'role'    => (string) $account['role'],
                    'scope'   => 'siswa',
                    'status'  => 'success',
                    'ip'      => $clientIp,
                ]);
                login_throttle_clear('siswa');
                login_attempt_clear($pdo, 'siswa', $email);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $account['id'];
                flash('success', 'Selamat datang, ' . $account['nama'] . '!');
                if ($next !== '') {
                    redirect_raw(safe_next($next, url(dashboard_for($account['role']))));
                }
                redirect(dashboard_for($account['role']));
            }
        } else {
            login_history_record($pdo, [
                'user_id' => $account ? (int) $account['id'] : null,
                'email'   => $email,
                'nama'    => $account ? (string) $account['nama'] : null,
                'role'    => $account ? (string) $account['role'] : null,
                'scope'   => 'siswa',
                'status'  => 'failed',
                'reason'  => $account ? 'wrong_password' : 'unknown_email',
                'ip'      => $clientIp,
            ]);
            login_attempt_fail($pdo, 'siswa', $email, $clientIp);
            $lockedFor = login_throttle_hit('siswa');
            $error = $lockedFor > 0
                ? 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu ' . $lockedFor . ' detik sebelum mencoba lagi.'
                : 'Email atau password salah. Silakan coba lagi.';
        }
    }
}

$pageTitle = 'Masuk';
$active = 'login';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-layout">
    <div class="auth-card">
        <a class="auth-brand" href="<?= e(url('index.php')) ?>">
            <span class="brand-mark">🍱</span>
            <span class="auth-brand-text">
                <strong>E-Kantin</strong>
                <small>Kantin kampus online</small>
            </span>
        </a>
        <span class="eyebrow">Portal Mahasiswa</span>
        <h1>Masuk ke E-Kantin</h1>
        <p class="auth-sub">Masuk dengan akun mahasiswa untuk memesan makanan dan melacak status pesanan.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" class="stack-form">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <label class="field">
                <span>Email</span>
                <input type="email" name="email" value="<?= e($email) ?>" placeholder="nama@email.com" autocomplete="email" required>
            </label>
            <label class="field">
                <span>Password</span>
                <div class="password-wrap">
                    <input type="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required data-password>
                    <button type="button" class="password-toggle" data-password-toggle aria-label="Tampilkan password">👁️</button>
                </div>
            </label>
            <button class="btn btn-primary btn-block" type="submit">Masuk</button>
        </form>

        <p class="auth-switch">Belum punya akun? <a href="<?= e(url('register.php')) ?>">Daftar sebagai siswa</a></p>
        <p class="auth-switch">Pengelola kantin? <a href="<?= e(url('daftar-kantin.php')) ?>">Daftar akun kantin</a></p>
        <p class="auth-switch">
            <a href="<?= e(url('lupa-password.php')) ?>">Lupa password?</a>
            ·
            <a href="<?= e(url('lupa-akun.php')) ?>">Lupa email akun?</a>
        </p>
        <p class="auth-help">
            Ada kendala masuk? <a href="<?= e(url('bantuan.php')) ?>">Buka Bantuan</a>.
        </p>
    </div>

    <aside class="demo-card">
        <span class="eyebrow">Pengguna baru</span>
        <h2>Belum punya akun?</h2>
        <p>Buat akun siswa gratis dalam hitungan detik untuk mulai memesan makanan di seluruh kantin kampus.</p>

        <div class="demo-list">
            <div class="demo-item">
                <span class="demo-icon">🍱</span>
                <span class="demo-text">
                    <strong>Pesan dari banyak kantin</strong>
                    <small>Pilih menu favorit dan atur jumlah pesanan sekaligus.</small>
                </span>
            </div>
            <div class="demo-item">
                <span class="demo-icon">⏱️</span>
                <span class="demo-text">
                    <strong>Pantau status pesanan</strong>
                    <small>Tahu kapan makanan diproses dan siap diambil tanpa antre.</small>
                </span>
            </div>
            <div class="demo-item">
                <span class="demo-icon">💳</span>
                <span class="demo-text">
                    <strong>Tunai atau QRIS</strong>
                    <small>Pembayaran fleksibel langsung di counter kantin.</small>
                </span>
            </div>
        </div>

        <a class="btn btn-primary btn-block" href="<?= e(url('register.php')) ?>">Sign Up / Daftar sebagai Siswa</a>
    </aside>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
