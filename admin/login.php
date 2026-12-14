<?php
require __DIR__ . '/../config.php';

$existingUser = current_user();
if ($existingUser) {
    if (in_array($existingUser['role'], ['admin', 'kantin'], true)) {
        redirect(dashboard_for($existingUser['role']));
    }
    flash('error', 'Portal ini khusus untuk Admin dan Pengelola Kantin.');
    redirect('index.php');
}

/* Lanjutkan verifikasi 2FA yang belum selesai (berlaku 5 menit). */
$pending = $_SESSION['2fa_pending'] ?? null;
if (is_array($pending)) {
    if (time() - (int) ($pending['created'] ?? 0) < 300) {
        redirect('admin/2fa.php');
    }
    unset($_SESSION['2fa_pending']);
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
        login_throttle_wait('staff'),
        login_attempt_wait($pdo, 'staff', $email, $clientIp)
    );
    if ($waitSeconds > 0) {
        login_history_record($pdo, [
            'email'  => $email,
            'scope'  => 'staff',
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
                    'scope'   => 'staff',
                    'status'  => 'inactive',
                    'reason'  => 'inactive',
                    'ip'      => $clientIp,
                ]);
                login_attempt_fail($pdo, 'staff', $email, $clientIp);
                $lockedFor = login_throttle_hit('staff');
                $error = $lockedFor > 0
                    ? 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu ' . $lockedFor . ' detik sebelum mencoba lagi.'
                    : 'Akun kamu belum aktif. Menunggu persetujuan admin.';
            } elseif (!in_array($account['role'], ['admin', 'kantin'], true)) {
                login_history_record($pdo, [
                    'user_id' => (int) $account['id'],
                    'email'   => $email,
                    'nama'    => (string) $account['nama'],
                    'role'    => (string) $account['role'],
                    'scope'   => 'staff',
                    'status'  => 'wrong_portal',
                    'reason'  => 'wrong_portal',
                    'ip'      => $clientIp,
                ]);
                login_attempt_fail($pdo, 'staff', $email, $clientIp);
                $lockedFor = login_throttle_hit('staff');
                $error = $lockedFor > 0
                    ? 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu ' . $lockedFor . ' detik sebelum mencoba lagi.'
                    : 'Akun mahasiswa silakan masuk melalui halaman Masuk utama.';
            } else {
                // Akun dengan 2FA aktif harus melewati verifikasi kode dulu.
                if ((int) ($account['totp_enabled'] ?? 0) === 1) {
                    login_history_record($pdo, [
                        'user_id' => (int) $account['id'],
                        'email'   => $email,
                        'nama'    => (string) $account['nama'],
                        'role'    => (string) $account['role'],
                        'scope'   => 'staff',
                        'status'  => 'pending_2fa',
                        'reason'  => 'password_ok',
                        'ip'      => $clientIp,
                    ]);
                    login_throttle_clear('staff');
                    login_attempt_clear($pdo, 'staff', $email);
                    session_regenerate_id(true);
                    $_SESSION['2fa_pending'] = [
                        'user_id'  => (int) $account['id'],
                        'email'    => $email,
                        'next'     => $next,
                        'created'  => time(),
                        'attempts' => 0,
                    ];
                    redirect('admin/2fa.php');
                }

                login_history_record($pdo, [
                    'user_id' => (int) $account['id'],
                    'email'   => $email,
                    'nama'    => (string) $account['nama'],
                    'role'    => (string) $account['role'],
                    'scope'   => 'staff',
                    'status'  => 'success',
                    'ip'      => $clientIp,
                ]);
                login_throttle_clear('staff');
                login_attempt_clear($pdo, 'staff', $email);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $account['id'];
                flash('success', 'Selamat datang di Portal Pengelola, ' . $account['nama'] . '!');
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
                'scope'   => 'staff',
                'status'  => 'failed',
                'reason'  => $account ? 'wrong_password' : 'unknown_email',
                'ip'      => $clientIp,
            ]);
            login_attempt_fail($pdo, 'staff', $email, $clientIp);
            $lockedFor = login_throttle_hit('staff');
            $error = $lockedFor > 0
                ? 'Terlalu banyak percobaan masuk yang gagal. Silakan tunggu ' . $lockedFor . ' detik sebelum mencoba lagi.'
                : 'Email atau password salah. Silakan coba lagi.';
        }
    }
}

$pageTitle = 'Portal Pengelola Kantin';
$active = 'login';
require __DIR__ . '/../includes/header.php';
?>

<section class="auth-layout single">
    <div class="auth-card">
        <a class="auth-brand" href="<?= e(url('index.php')) ?>">
            <span class="brand-mark">🛡️</span>
            <span class="auth-brand-text">
                <strong>Portal Pengelola Kantin</strong>
                <small>Admin &amp; pengelola kantin</small>
            </span>
        </a>
        <span class="eyebrow">Akses internal</span>
        <h1>Masuk Pengelola</h1>
        <p class="auth-sub">Khusus Administrator dan Pengelola Kantin. Kelola kantin, menu, stok, dan pesanan masuk.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" class="stack-form">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <label class="field">
                <span>Email pengelola / admin</span>
                <input type="email" name="email" value="<?= e($email) ?>" placeholder="nama@email.com" autocomplete="email" required>
            </label>
            <label class="field">
                <span>Password</span>
                <div class="password-wrap">
                    <input type="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required data-password>
                    <button type="button" class="password-toggle" data-password-toggle aria-label="Tampilkan password">👁️</button>
                </div>
            </label>
            <button class="btn btn-primary btn-block" type="submit">Masuk ke Panel</button>
        </form>

        <p class="auth-switch">Pengelola kantin baru? <a href="<?= e(url('daftar-kantin.php')) ?>">Daftar di sini</a></p>
        <p class="auth-switch">Bukan pengelola? <a href="<?= e(url('login.php')) ?>">Masuk sebagai Mahasiswa</a></p>
        <p class="auth-switch">
            <a href="<?= e(url('lupa-password.php')) ?>">Lupa password?</a>
            ·
            <a href="<?= e(url('lupa-akun.php')) ?>">Lupa email akun?</a>
        </p>
        <p class="auth-help">
            Ada kendala masuk? <a href="<?= e(url('bantuan.php')) ?>">Buka Bantuan</a>.
        </p>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
