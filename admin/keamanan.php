<?php
require __DIR__ . '/../config.php';

$user = require_role('admin');
$isEnabled = (int) ($user['totp_enabled'] ?? 0) === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = post_str('action');

    if ($action === 'start') {
        if ($isEnabled) {
            flash('error', '2FA sudah aktif. Nonaktifkan dulu sebelum mengganti perangkat.');
            redirect('admin/keamanan.php');
        }
        $_SESSION['_totp_setup'] = [
            'secret'  => totp_generate_secret(),
            'created' => time(),
        ];
        flash('info', 'Pindai QR atau masukkan kunci manual, lalu konfirmasi dengan kode 6 digit.');
        redirect('admin/keamanan.php');
    }

    if ($action === 'cancel') {
        unset($_SESSION['_totp_setup']);
        flash('info', 'Pengaturan 2FA dibatalkan.');
        redirect('admin/keamanan.php');
    }

    if ($action === 'confirm') {
        $setup = $_SESSION['_totp_setup'] ?? null;
        $code = post_str('code');

        if (!is_array($setup) || empty($setup['secret']) || time() - (int) ($setup['created'] ?? 0) > 600) {
            unset($_SESSION['_totp_setup']);
            flash('error', 'Sesi pengaturan 2FA sudah berakhir. Silakan mulai ulang.');
        } elseif (($slice = totp_verify((string) $setup['secret'], $code)) === null) {
            flash('error', 'Kode tidak cocok. Pastikan jam perangkat benar, lalu coba lagi.');
        } else {
            $plainCodes = totp_generate_recovery_codes();
            $stmt = $pdo->prepare(
                'UPDATE users
                 SET totp_secret = ?, totp_enabled = 1, totp_recovery = ?,
                     totp_last_slice = ?, totp_confirmed_at = NOW()
                 WHERE id = ?'
            );
            $stmt->execute([
                (string) $setup['secret'],
                totp_hash_recovery_codes($plainCodes),
                $slice,
                (int) $user['id'],
            ]);
            unset($_SESSION['_totp_setup']);
            $_SESSION['_totp_new_recovery'] = $plainCodes;
            flash('success', '2FA berhasil diaktifkan. Simpan kode pemulihan di tempat aman.');
        }
        redirect('admin/keamanan.php');
    }

    if ($action === 'disable') {
        $password = (string) ($_POST['password'] ?? '');
        if (!password_verify($password, (string) $user['password'])) {
            flash('error', 'Password salah. 2FA tidak dinonaktifkan.');
        } else {
            $stmt = $pdo->prepare(
                'UPDATE users
                 SET totp_secret = NULL, totp_enabled = 0, totp_recovery = NULL,
                     totp_last_slice = NULL, totp_confirmed_at = NULL
                 WHERE id = ?'
            );
            $stmt->execute([(int) $user['id']]);
            unset($_SESSION['_totp_setup']);
            flash('success', '2FA dinonaktifkan. Akun kembali dilindungi password saja.');
        }
        redirect('admin/keamanan.php');
    }

    if ($action === 'regenerate') {
        $code = post_str('code');
        $lastSlice = isset($user['totp_last_slice']) ? (int) $user['totp_last_slice'] : null;
        $slice = totp_verify((string) ($user['totp_secret'] ?? ''), $code, 1, $lastSlice);

        if ($slice === null) {
            flash('error', 'Kode 2FA salah. Kode pemulihan tidak diubah.');
        } else {
            $plainCodes = totp_generate_recovery_codes();
            $stmt = $pdo->prepare('UPDATE users SET totp_recovery = ?, totp_last_slice = ? WHERE id = ?');
            $stmt->execute([totp_hash_recovery_codes($plainCodes), $slice, (int) $user['id']]);
            $_SESSION['_totp_new_recovery'] = $plainCodes;
            flash('success', 'Kode pemulihan baru dibuat. Kode lama tidak berlaku lagi.');
        }
        redirect('admin/keamanan.php');
    }
}

$setup = $_SESSION['_totp_setup'] ?? null;
if (!is_array($setup)
    || empty($setup['secret'])
    || time() - (int) ($setup['created'] ?? 0) > 600) {
    unset($_SESSION['_totp_setup']);
    $setup = null;
}
$newRecovery = $_SESSION['_totp_new_recovery'] ?? null;
unset($_SESSION['_totp_new_recovery']);

$recoveryCount = 0;
if (!empty($user['totp_recovery'])) {
    $decoded = json_decode((string) $user['totp_recovery'], true);
    if (is_array($decoded)) {
        $recoveryCount = count($decoded);
    }
}

$otpauthUri = $setup
    ? totp_provisioning_uri((string) $setup['secret'], (string) $user['email'])
    : '';

$pageTitle = 'Keamanan akun';
$active = 'keamanan';
require __DIR__ . '/../includes/header.php';
?>

<section class="section narrow">
    <div class="page-head">
        <div>
            <span class="eyebrow">🔐 Keamanan akun</span>
            <h1>Verifikasi dua langkah (2FA)</h1>
            <p class="section-sub">Lindungi akun admin dengan kode sekali pakai dari aplikasi authenticator.</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/index.php')) ?>">← Dashboard</a>
    </div>

    <?php if (is_array($newRecovery) && $newRecovery): ?>
        <div class="alert alert-warning">
            <strong>Simpan kode pemulihan ini sekarang.</strong>
            Kode hanya ditampilkan sekali. Setiap kode bisa dipakai satu kali jika perangkat hilang.
            <div class="totp-recovery-grid">
                <?php foreach ($newRecovery as $code): ?>
                    <code><?= e($code) ?></code>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="panel">
        <div class="panel-head">
            <h2><?= $isEnabled ? '2FA aktif' : '2FA belum aktif' ?></h2>
            <p>
                <?php if ($isEnabled): ?>
                    Akun ini meminta kode authenticator setiap kali masuk. Kode pemulihan tersisa: <strong><?= $recoveryCount ?></strong>.
                <?php else: ?>
                    Disarankan untuk semua akun admin. Login tetap memakai password, ditambah kode 6 digit.
                <?php endif; ?>
            </p>
        </div>

        <?php if ($isEnabled): ?>
            <div class="stack-form">
                <div class="form-actions">
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="regenerate">
                        <label class="field">
                            <span>Buat kode pemulihan baru</span>
                            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="Kode 6 digit saat ini" required maxlength="10">
                        </label>
                        <button class="btn btn-ghost btn-sm" type="submit">Buat ulang kode pemulihan</button>
                    </form>
                </div>

                <hr>

                <form method="post" class="stack-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="disable">
                    <label class="field">
                        <span>Nonaktifkan 2FA (konfirmasi password)</span>
                        <input type="password" name="password" autocomplete="current-password" placeholder="Password akun" required>
                    </label>
                    <button class="btn btn-ghost btn-sm" type="submit">Nonaktifkan 2FA</button>
                </form>
            </div>
        <?php elseif ($setup): ?>
            <div class="two-col">
                <div>
                    <h3>1. Pindai kode QR</h3>
                    <p class="section-sub">Buka aplikasi authenticator, pilih “Tambah akun”, lalu pindai QR ini.</p>
                    <div class="totp-qr" id="totp-qr" data-uri="<?= e($otpauthUri) ?>"></div>
                    <p class="section-sub">Tidak bisa memindai? Masukkan kunci manual:</p>
                    <p><code class="totp-secret"><?= e(chunk_split((string) $setup['secret'], 4, ' ')) ?></code></p>
                </div>
                <div>
                    <h3>2. Konfirmasi kode</h3>
                    <p class="section-sub">Masukkan kode 6 digit yang tampil di aplikasi untuk mengaktifkan 2FA.</p>
                    <form method="post" class="stack-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="confirm">
                        <label class="field">
                            <span>Kode 6 digit</span>
                            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="123456" required maxlength="10" autofocus>
                        </label>
                        <div class="form-actions">
                            <button class="btn btn-primary" type="submit">Aktifkan 2FA</button>
                        </div>
                    </form>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel">
                        <button class="btn btn-ghost btn-sm" type="submit">Batalkan</button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <form method="post" class="stack-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="start">
                <p class="section-sub">Kamu akan memindai QR dengan aplikasi seperti Google Authenticator, Authy, atau Microsoft Authenticator.</p>
                <div class="form-actions">
                    <button class="btn btn-primary" type="submit">Aktifkan 2FA</button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-head">
            <h2>Catatan penting</h2>
        </div>
        <ul class="section-sub" style="line-height:1.9;padding-left:20px;">
            <li>Simpan kode pemulihan di tempat aman (password manager atau cetak).</li>
            <li>Pastikan jam ponsel dan server benar; kode TOTP bergantung pada waktu.</li>
            <li>Jika perangkat dan kode pemulihan hilang, admin lain dapat mematikan 2FA lewat CLI: <code>php tools/disable-2fa.php --email=...</code>.</li>
            <li>2FA melindungi akun admin; pengelola kantin tetap dapat memakai password saja.</li>
        </ul>
    </div>
</section>

<?php if ($setup): ?>
    <script src="<?= e(url('assets/qrcode.min.js')) ?>"></script>
    <script>
        (function () {
            var el = document.getElementById('totp-qr');
            if (!el) { return; }
            var uri = el.getAttribute('data-uri') || '';
            if (!uri) { return; }
            if (typeof QRCode === 'function') {
                new QRCode(el, {
                    text: uri,
                    width: 200,
                    height: 200,
                    correctLevel: QRCode.CorrectLevel.M
                });
            } else {
                el.textContent = 'QR tidak tersedia. Gunakan kunci manual di bawah.';
            }
        })();
    </script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
