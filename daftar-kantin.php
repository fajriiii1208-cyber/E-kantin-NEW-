<?php
require __DIR__ . '/config.php';

if (current_user()) {
    redirect(dashboard_for(current_user()['role']));
}

$kantins = $pdo->query('SELECT id, nama, lokasi FROM kantin ORDER BY nama')->fetchAll();
$validKantinIds = array_map(static fn(array $row): int => (int) $row['id'], $kantins);

$errors = [];
$nama = $email = $noHp = '';
$kantinId = 0;
$namaKantin = $lokasiKantin = $deskripsiKantin = '';
$mode = $kantins ? 'existing' : 'new';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $mode = post_str('mode') === 'new' ? 'new' : 'existing';
    if (!$kantins && $mode === 'existing') {
        $mode = 'new';
    }

    $nama = post_str('nama');
    $email = strtolower(post_str('email'));
    $noHp = post_str('no_hp');
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password2'] ?? '');
    $kantinId = (int) ($_POST['kantin_id'] ?? 0);
    $namaKantin = post_str('nama_kantin');
    $lokasiKantin = mb_substr(post_str('lokasi_kantin'), 0, 150);
    $deskripsiKantin = mb_substr(post_str('deskripsi_kantin'), 0, 255);
    $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    $waitSeconds = login_attempt_wait($pdo, 'register_kantin', $email, $clientIp, 5, 300, 900, 20);
    if ($waitSeconds > 0) {
        $errors[] = 'Terlalu banyak percobaan pendaftaran. Coba lagi dalam ' . $waitSeconds . ' detik.';
    } else {
        if (mb_strlen($nama) < 3) {
            $errors[] = 'Nama minimal 3 karakter.';
        } elseif (mb_strlen($nama) > 100) {
            $errors[] = 'Nama maksimal 100 karakter.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            $errors[] = 'Format email tidak valid.';
        }
        if ($noHp !== '' && (!preg_match('/^[0-9+\-\s]{8,20}$/', $noHp) || mb_strlen($noHp) > 20)) {
            $errors[] = 'Nomor HP tidak valid.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password minimal 8 karakter.';
        } elseif (strlen($password) > 72) {
            $errors[] = 'Password maksimal 72 karakter.';
        }
        if ($password !== $password2) {
            $errors[] = 'Konfirmasi password tidak cocok.';
        }

        if ($mode === 'existing') {
            if (!in_array($kantinId, $validKantinIds, true)) {
                $errors[] = 'Pilih kantin yang akan dikelola.';
            }
        } else {
            if (mb_strlen($namaKantin) < 3) {
                $errors[] = 'Nama kantin minimal 3 karakter.';
            } elseif (mb_strlen($namaKantin) > 100) {
                $errors[] = 'Nama kantin maksimal 100 karakter.';
            }
        }

        if (!$errors) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $check->execute([$email]);
            if ((int) $check->fetchColumn() > 0) {
                $errors[] = 'Email tersebut sudah terdaftar. Silakan masuk atau gunakan email lain.';
            } else {
                $check = $pdo->prepare("SELECT COUNT(*) FROM pengajuan_kantin WHERE email = ? AND status = 'menunggu'");
                $check->execute([$email]);
                if ((int) $check->fetchColumn() > 0) {
                    $errors[] = 'Email tersebut masih punya pengajuan yang menunggu persetujuan admin.';
                }
            }
        }

        if (!$errors) {
            try {
                if ($mode === 'existing') {
                    $stmt = $pdo->prepare(
                        "INSERT INTO users (nama, email, password, role, no_hp, kantin_id, is_active)
                         VALUES (?, ?, ?, 'kantin', ?, ?, 0)"
                    );
                    $stmt->execute([
                        $nama,
                        $email,
                        password_hash($password, PASSWORD_DEFAULT),
                        $noHp !== '' ? $noHp : null,
                        $kantinId,
                    ]);

                    login_attempt_fail($pdo, 'register_kantin', $email, $clientIp);
                    flash('success', 'Pendaftaran berhasil. Akun kamu menunggu persetujuan admin sebelum bisa digunakan.');
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO pengajuan_kantin
                            (nama_kantin, deskripsi, lokasi, nama_pengelola, email, no_hp, password, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, 'menunggu')"
                    );
                    $stmt->execute([
                        $namaKantin,
                        $deskripsiKantin !== '' ? $deskripsiKantin : null,
                        $lokasiKantin !== '' ? $lokasiKantin : null,
                        $nama,
                        $email,
                        $noHp !== '' ? $noHp : null,
                        password_hash($password, PASSWORD_DEFAULT),
                    ]);

                    login_attempt_fail($pdo, 'register_kantin', $email, $clientIp);
                    flash('success', 'Pengajuan kantin "' . $namaKantin . '" diterima. Admin akan memeriksa dan menyetujui pengajuanmu.');
                }

                redirect('admin/login.php');
            } catch (PDOException $exception) {
                if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                    $errors[] = 'Email tersebut sudah terdaftar. Silakan masuk atau gunakan email lain.';
                } else {
                    throw $exception;
                }
            }
        }
    }
}

$pageTitle = 'Daftar Pengelola Kantin';
$active = 'register';
require __DIR__ . '/includes/header.php';
?>

<section class="auth-layout single">
    <div class="auth-card wide">
        <a class="auth-brand" href="<?= e(url('index.php')) ?>">
            <span class="brand-mark">👩‍🍳</span>
            <span class="auth-brand-text">
                <strong>E-Kantin</strong>
                <small>Pendaftaran pengelola kantin</small>
            </span>
        </a>
        <span class="eyebrow">Akun pengelola</span>
        <h1>Daftar sebagai pengelola kantin</h1>
        <p class="auth-sub">Pilih kantin yang sudah terdaftar, atau ajukan kantin baru kalau kantinmu belum ada. Akun aktif setelah disetujui admin.</p>

        <?php if ($errors): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $item): ?>
                    <div>• <?= e($item) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" class="stack-form">
            <?= csrf_field() ?>

            <div class="mode-switch" data-mode-switch>
                <?php if ($kantins): ?>
                    <label class="mode-option">
                        <input type="radio" name="mode" value="existing" <?= $mode === 'existing' ? 'checked' : '' ?>>
                        <span>
                            <strong>Kantin sudah terdaftar</strong>
                            <small>Pilih dari daftar kantin yang tersedia.</small>
                        </span>
                    </label>
                <?php endif; ?>
                <label class="mode-option">
                    <input type="radio" name="mode" value="new" <?= $mode === 'new' ? 'checked' : '' ?>>
                    <span>
                        <strong>Ajukan kantin baru</strong>
                        <small>Kantinmu belum ada di daftar E-Kantin.</small>
                    </span>
                </label>
            </div>

            <div data-mode-panel="existing" class="<?= $mode === 'existing' ? '' : 'is-hidden' ?>">
                <label class="field">
                    <span>Kantin yang dikelola</span>
                    <select name="kantin_id" data-required="1" <?= $mode === 'existing' ? 'required' : '' ?>>
                        <option value="">— Pilih kantin —</option>
                        <?php foreach ($kantins as $kantin): ?>
                            <option value="<?= (int) $kantin['id'] ?>" <?= $kantinId === (int) $kantin['id'] ? 'selected' : '' ?>>
                                <?= e($kantin['nama']) ?><?= !empty($kantin['lokasi']) ? ' — ' . e($kantin['lokasi']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div data-mode-panel="new" class="<?= $mode === 'new' ? '' : 'is-hidden' ?>">
                <label class="field">
                    <span>Nama kantin</span>
                    <input type="text" name="nama_kantin" value="<?= e($namaKantin) ?>" placeholder="Contoh: Kantin Bu Sari" maxlength="100" data-required="1" <?= $mode === 'new' ? 'required' : '' ?>>
                </label>
                <label class="field">
                    <span>Lokasi <small>(opsional)</small></span>
                    <input type="text" name="lokasi_kantin" value="<?= e($lokasiKantin) ?>" placeholder="Gedung A · Lantai 1" maxlength="150">
                </label>
                <label class="field">
                    <span>Deskripsi <small>(opsional)</small></span>
                    <textarea name="deskripsi_kantin" rows="2" maxlength="255" placeholder="Menu andalan atau info singkat kantin"><?= e($deskripsiKantin) ?></textarea>
                </label>
            </div>

            <div class="form-section">
                <h3>Akun pengelola</h3>
                <p>Data ini dipakai untuk masuk ke panel kantin setelah disetujui.</p>
            </div>
            <div class="form-row">
                <label class="field">
                    <span>Nama lengkap</span>
                    <input type="text" name="nama" value="<?= e($nama) ?>" placeholder="Nama pengelola" autocomplete="name" required>
                </label>
                <label class="field">
                    <span>Nomor HP <small>(opsional)</small></span>
                    <input type="tel" name="no_hp" value="<?= e($noHp) ?>" placeholder="08xxxxxxxxxx" autocomplete="tel">
                </label>
            </div>
            <label class="field">
                <span>Email (akun)</span>
                <input type="email" name="email" value="<?= e($email) ?>" placeholder="pengelola@email.com" autocomplete="email" required>
            </label>
            <div class="form-row">
                <label class="field">
                    <span>Password</span>
                    <div class="password-wrap">
                        <input type="password" name="password" placeholder="Minimal 8 karakter" autocomplete="new-password" required data-password>
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Tampilkan password">👁️</button>
                    </div>
                </label>
                <label class="field">
                    <span>Ulangi password</span>
                    <div class="password-wrap">
                        <input type="password" name="password2" placeholder="Ulangi password" autocomplete="new-password" required data-password>
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Tampilkan password">👁️</button>
                    </div>
                </label>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Kirim pendaftaran</button>
        </form>

        <p class="auth-switch">Sudah punya akun? <a href="<?= e(url('admin/login.php')) ?>">Masuk di sini</a></p>
        <p class="auth-help">
            Ada kendala saat daftar? <a href="<?= e(url('bantuan.php')) ?>">Buka Bantuan</a>.
        </p>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
