<?php
require __DIR__ . '/config.php';

if (current_user()) {
    redirect(dashboard_for(current_user()['role']));
}

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$request = $token !== '' ? recovery_valid_request($pdo, $token) : null;
$error = '';

if ($request && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if (strlen($password) < 8) {
        $error = 'Password minimal 8 karakter.';
    } elseif (strlen($password) > 72) {
        $error = 'Password maksimal 72 karakter.';
    } elseif (!hash_equals($password, $confirm)) {
        $error = 'Konfirmasi password tidak sama.';
    } else {
        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), (int) $request['user_id']]);

        recovery_consume_password_request($pdo, (int) $request['id'], (int) $request['user_id']);

        flash('success', 'Password berhasil diubah. Silakan masuk dengan password baru.');
        redirect(in_array((string) $request['role'], ['admin', 'kantin'], true)
            ? 'admin/login.php'
            : 'login.php');
    }
}

$staff = $request && in_array((string) $request['role'], ['admin', 'kantin'], true);
$pageTitle = 'Atur ulang password';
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

        <?php if (!$request): ?>
            <span class="eyebrow">Tautan tidak berlaku</span>
            <h1>Tautan sudah kedaluwarsa</h1>
            <p class="auth-sub">Tautan reset hanya berlaku 60 menit dan hanya bisa dipakai sekali.
                Silakan buat permintaan baru.</p>
            <a class="btn btn-primary btn-block" href="<?= e(url('lupa-password.php')) ?>">Buat tautan baru</a>
            <p class="auth-switch">
                <a href="<?= e(url('login.php')) ?>">Kembali ke halaman masuk</a>
            </p>
        <?php else: ?>
            <span class="eyebrow">Password baru</span>
            <h1>Buat password baru</h1>
            <p class="auth-sub">
                Akun <strong><?= e((string) $request['email']) ?></strong>.
                Masukkan password baru minimal 8 karakter.
            </p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" class="stack-form">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <label class="field">
                    <span>Password baru</span>
                    <div class="password-wrap">
                        <input type="password" name="password" placeholder="Minimal 8 karakter"
                               autocomplete="new-password" minlength="8" maxlength="72" required data-password>
                        <button type="button" class="password-toggle" data-password-toggle
                                aria-label="Tampilkan password">👁️</button>
                    </div>
                </label>
                <label class="field">
                    <span>Ulangi password baru</span>
                    <input type="password" name="password_confirm" placeholder="Ketik ulang password"
                           autocomplete="new-password" minlength="8" maxlength="72" required>
                </label>
                <button class="btn btn-primary btn-block" type="submit">Simpan password baru</button>
            </form>

            <p class="auth-switch">
                <a href="<?= e(url($staff ? 'admin/login.php' : 'login.php')) ?>">Batal dan kembali masuk</a>
            </p>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
