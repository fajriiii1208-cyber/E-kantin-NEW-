<?php
require __DIR__ . '/../config.php';

if (current_user()) {
    redirect(dashboard_for(current_user()['role']));
}

/* Batalkan proses verifikasi. */
if (($_GET['cancel'] ?? '') === '1') {
    unset($_SESSION['2fa_pending']);
    flash('info', 'Verifikasi 2FA dibatalkan. Silakan masuk kembali.');
    redirect('admin/login.php');
}

$pending = $_SESSION['2fa_pending'] ?? null;
if (!is_array($pending) || time() - (int) ($pending['created'] ?? 0) >= 300) {
    unset($_SESSION['2fa_pending']);
    flash('error', 'Sesi verifikasi sudah berakhir. Silakan masuk kembali.');
    redirect('admin/login.php');
}

$email = (string) ($pending['email'] ?? '');
$next = (string) ($pending['next'] ?? '');
$error = '';

$stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
$stmt->execute([(int) ($pending['user_id'] ?? 0)]);
$account = $stmt->fetch();

if (!$account
    || !in_array($account['role'], ['admin', 'kantin'], true)
    || (int) ($account['totp_enabled'] ?? 0) !== 1
    || empty($account['totp_secret'])) {
    unset($_SESSION['2fa_pending']);
    flash('error', 'Akun ini tidak dapat diverifikasi dengan 2FA.');
    redirect('admin/login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $code = post_str('code');
    $clientIp = client_ip();

    $waitSeconds = max(
        login_throttle_wait('2fa'),
        login_attempt_wait($pdo, '2fa', $email, $clientIp)
    );

    if ($waitSeconds > 0) {
        login_history_record($pdo, [
            'user_id' => (int) $account['id'],
            'email'   => $email,
            'nama'    => (string) $account['nama'],
            'role'    => (string) $account['role'],
            'scope'   => '2fa',
            'status'  => 'blocked',
            'reason'  => 'throttle',
            'ip'      => $clientIp,
        ]);
        $error = 'Terlalu banyak percobaan yang gagal. Silakan tunggu ' . $waitSeconds . ' detik.';
    } elseif ($code === '') {
        $error = 'Masukkan kode dari aplikasi authenticator.';
    } else {
        $lastSlice = isset($account['totp_last_slice']) ? (int) $account['totp_last_slice'] : null;
        $slice = totp_verify((string) $account['totp_secret'], $code, 1, $lastSlice);
        $recoveryIndex = $slice === null
            ? totp_find_recovery_index($account['totp_recovery'] ?? null, $code)
            : null;

        if ($slice !== null || $recoveryIndex !== null) {
            $updates = [];
            $params = [];
            if ($slice !== null) {
                $updates[] = 'totp_last_slice = ?';
                $params[] = $slice;
            }
            if ($recoveryIndex !== null) {
                $updates[] = 'totp_recovery = ?';
                $params[] = totp_remove_recovery_index($account['totp_recovery'] ?? null, $recoveryIndex);
            }
            $params[] = (int) $account['id'];

            $update = $pdo->prepare('UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = ?');
            $update->execute($params);

            login_throttle_clear('2fa');
            login_attempt_clear($pdo, '2fa', $email);
            session_regenerate_id(true);
            unset($_SESSION['2fa_pending']);
            $_SESSION['user_id'] = (int) $account['id'];

            login_history_record($pdo, [
                'user_id' => (int) $account['id'],
                'email'   => $email,
                'nama'    => (string) $account['nama'],
                'role'    => (string) $account['role'],
                'scope'   => '2fa',
                'status'  => 'success',
                'reason'  => $recoveryIndex !== null ? 'recovery_code' : 'totp',
                'ip'      => $clientIp,
            ]);

            flash('success', 'Verifikasi berhasil. Selamat datang, ' . $account['nama'] . '!');
            if ($recoveryIndex !== null) {
                flash('info', 'Kode pemulihan sudah dipakai dan tidak berlaku lagi.');
            }

            if ($next !== '') {
                redirect_raw(safe_next($next, url(dashboard_for($account['role']))));
            }
            redirect(dashboard_for($account['role']));
        }

        $pending['attempts'] = (int) ($pending['attempts'] ?? 0) + 1;
        $_SESSION['2fa_pending'] = $pending;
        login_attempt_fail($pdo, '2fa', $email, $clientIp);
        login_history_record($pdo, [
            'user_id' => (int) $account['id'],
            'email'   => $email,
            'nama'    => (string) $account['nama'],
            'role'    => (string) $account['role'],
            'scope'   => '2fa',
            'status'  => '2fa_failed',
            'reason'  => 'wrong_code',
            'ip'      => $clientIp,
        ]);
        $lockedFor = login_throttle_hit('2fa');

        if ($pending['attempts'] >= 5 || $lockedFor > 0) {
            login_history_record($pdo, [
                'user_id' => (int) $account['id'],
                'email'   => $email,
                'nama'    => (string) $account['nama'],
                'role'    => (string) $account['role'],
                'scope'   => '2fa',
                'status'  => 'blocked',
                'reason'  => 'too_many_2fa',
                'ip'      => $clientIp,
            ]);
            unset($_SESSION['2fa_pending']);
            flash('error', 'Terlalu banyak kode yang salah. Silakan masuk kembali.');
            redirect('admin/login.php');
        }

        $error = 'Kode salah atau sudah kedaluwarsa. Silakan coba lagi.';
    }
}

$pageTitle = 'Verifikasi 2FA';
$active = 'login';
require __DIR__ . '/../includes/header.php';
?>

<section class="auth-layout single">
    <div class="auth-card">
        <a class="auth-brand" href="<?= e(url('index.php')) ?>">
            <span class="brand-mark">🔐</span>
            <span class="auth-brand-text">
                <strong>Verifikasi Dua Langkah</strong>
                <small>Perlindungan tambahan akun admin</small>
            </span>
        </a>
        <span class="eyebrow">Langkah 2 dari 2</span>
        <h1>Masukkan kode 2FA</h1>
        <p class="auth-sub">Buka aplikasi authenticator (Google Authenticator, Authy, Microsoft Authenticator) lalu masukkan kode 6 digit untuk <strong><?= e($email) ?></strong>.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" class="stack-form">
            <?= csrf_field() ?>
            <label class="field">
                <span>Kode 6 digit atau kode pemulihan</span>
                <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus required placeholder="123456 atau A1B2-C3D4" maxlength="20">
            </label>
            <button class="btn btn-primary btn-block" type="submit">Verifikasi</button>
        </form>

        <p class="auth-switch">
            <a href="<?= e(url('admin/2fa.php?cancel=1')) ?>">Batalkan dan kembali ke halaman masuk</a>
        </p>
        <p class="auth-sub" style="margin-top:8px;font-size:13px;">Kehilangan perangkat? Gunakan salah satu kode pemulihan yang kamu simpan saat mengaktifkan 2FA.</p>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
