<?php
declare(strict_types=1);

/* =========================================================
   Pemulihan akun: lupa password (token sekali pakai) dan
   lupa email akun. Token disimpan sebagai hash, bukan teks asli.
   ========================================================= */

function recovery_token_ttl(): int
{
    return 3600; // 60 menit
}

function recovery_hash_token(string $token): string
{
    return hash('sha256', $token);
}

function recovery_new_token(): string
{
    return bin2hex(random_bytes(32));
}

function recovery_normalize_phone(string $phone): string
{
    $digits = (string) preg_replace('/\D+/', '', $phone);
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        return '62' . substr($digits, 1);
    }
    if (str_starts_with($digits, '8')) {
        return '62' . $digits;
    }

    return $digits;
}

function recovery_throttled(PDO $pdo, string $ip, string $email = ''): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM account_recovery
         WHERE permintaan_ip = ? AND created_at >= NOW() - INTERVAL 15 MINUTE'
    );
    $stmt->execute([$ip]);
    if ((int) $stmt->fetchColumn() >= 5) {
        return true;
    }

    if ($email !== '') {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM account_recovery
             WHERE email_input = ? AND created_at >= NOW() - INTERVAL 60 MINUTE'
        );
        $stmt->execute([$email]);
        if ((int) $stmt->fetchColumn() >= 3) {
            return true;
        }
    }

    return false;
}

/**
 * Buat permintaan reset password + token baru.
 * Token lama untuk akun yang sama otomatis dibatalkan.
 */
function recovery_create_password_request(PDO $pdo, array $user, string $ip): array
{
    $token = recovery_new_token();
    $expiresAt = date('Y-m-d H:i:s', time() + recovery_token_ttl());

    $pdo->prepare(
        "UPDATE account_recovery
         SET status = 'dibatalkan', diproses_at = NOW()
         WHERE user_id = ? AND jenis = 'password' AND status IN ('menunggu','terkirim')"
    )->execute([(int) $user['id']]);

    $stmt = $pdo->prepare(
        "INSERT INTO account_recovery
            (jenis, user_id, email_input, token_hash, status, permintaan_ip, expires_at)
         VALUES ('password', ?, ?, ?, 'menunggu', ?, ?)"
    );
    $stmt->execute([
        (int) $user['id'],
        (string) $user['email'],
        recovery_hash_token($token),
        $ip,
        $expiresAt,
    ]);

    return [
        'id'         => (int) $pdo->lastInsertId(),
        'token'      => $token,
        'expires_at' => $expiresAt,
        'user'       => $user,
    ];
}

function recovery_create_account_request(
    PDO $pdo,
    string $ip,
    string $nama,
    string $noHp,
    ?array $user
): int {
    $stmt = $pdo->prepare(
        "INSERT INTO account_recovery
            (jenis, user_id, email_input, nama_input, no_hp_input, status, permintaan_ip)
         VALUES ('akun', ?, ?, ?, ?, 'menunggu', ?)"
    );
    $stmt->execute([
        $user ? (int) $user['id'] : null,
        $user ? (string) $user['email'] : null,
        mb_substr($nama, 0, 100),
        mb_substr($noHp, 0, 20),
        $ip,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Cari akun berdasarkan nama + nomor HP. Nomor dinormalisasi agar
 * 08xx, 628xx, dan +62 8xx dianggap sama.
 */
function recovery_find_user_identity(PDO $pdo, string $nama, string $noHp): ?array
{
    $nama = trim($nama);
    $phone = recovery_normalize_phone($noHp);
    if ($nama === '' || $phone === '') {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, nama, email, role, no_hp, is_active, kantin_id
         FROM users
         WHERE LOWER(nama) = LOWER(?)
         LIMIT 50'
    );
    $stmt->execute([$nama]);

    foreach ($stmt->fetchAll() as $row) {
        if (recovery_normalize_phone((string) ($row['no_hp'] ?? '')) === $phone) {
            return $row;
        }
    }

    return null;
}

function recovery_valid_request(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT r.*, u.nama, u.email, u.role, u.is_active
         FROM account_recovery r
         JOIN users u ON u.id = r.user_id
         WHERE r.token_hash = ?
           AND r.jenis = 'password'
           AND r.status IN ('menunggu','terkirim')
           AND r.expires_at IS NOT NULL
           AND r.expires_at > NOW()
         LIMIT 1"
    );
    $stmt->execute([recovery_hash_token($token)]);
    $row = $stmt->fetch();

    return $row ?: null;
}

function recovery_consume_password_request(PDO $pdo, int $requestId, int $userId): void
{
    $pdo->prepare(
        "UPDATE account_recovery SET status = 'dipakai', diproses_at = NOW() WHERE id = ?"
    )->execute([$requestId]);

    $pdo->prepare(
        "UPDATE account_recovery
         SET status = 'dibatalkan', diproses_at = NOW()
         WHERE user_id = ? AND jenis = 'password'
           AND status IN ('menunggu','terkirim') AND id <> ?"
    )->execute([$userId, $requestId]);
}

/**
 * Buat ulang token untuk permintaan yang sudah ada (dipakai admin).
 */
function recovery_reissue_token(PDO $pdo, array $request, int $adminId): array
{
    $token = recovery_new_token();
    $expiresAt = date('Y-m-d H:i:s', time() + recovery_token_ttl());

    $pdo->prepare(
        "UPDATE account_recovery
         SET token_hash = ?, expires_at = ?, status = 'terkirim',
             diproses_oleh = ?, diproses_at = NOW()
         WHERE id = ?"
    )->execute([recovery_hash_token($token), $expiresAt, $adminId, (int) $request['id']]);

    return ['token' => $token, 'expires_at' => $expiresAt];
}

function recovery_absolute_url(string $path): string
{
    if (defined('APP_URL') && trim((string) APP_URL) !== '') {
        return rtrim((string) APP_URL, '/') . url($path);
    }

    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return url($path);
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

    return ($https ? 'https://' : 'http://') . $host . url($path);
}

function recovery_reset_link(string $token): string
{
    return recovery_absolute_url('reset-password.php?token=' . rawurlencode($token));
}

function recovery_send_password_email(array $user, string $token, string $expiresAt): bool
{
    $link = recovery_reset_link($token);
    $until = date('d/m/Y H:i', strtotime($expiresAt));

    $subject = '[E-Kantin] Atur ulang password';
    $text = 'Halo ' . $user['nama'] . ",\n\n"
        . "Kami menerima permintaan untuk mengatur ulang password akun E-Kantin Anda.\n"
        . "Buka tautan berikut (berlaku sampai {$until}):\n{$link}\n\n"
        . "Jika bukan Anda yang meminta, abaikan email ini. Password lama tetap berlaku.\n";

    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#1c1917;line-height:1.7">'
        . '<h2 style="margin:0 0 8px">Atur ulang password</h2>'
        . '<p>Halo <strong>' . e((string) $user['nama']) . '</strong>,</p>'
        . '<p>Kami menerima permintaan untuk mengatur ulang password akun E-Kantin Anda. '
        . 'Tautan ini berlaku sampai <strong>' . e($until) . '</strong>.</p>'
        . '<p><a href="' . e($link) . '" style="background:#1c1917;color:#fff;'
        . 'padding:10px 16px;border-radius:8px;text-decoration:none">Buat password baru</a></p>'
        . '<p style="color:#57534e;font-size:13px">Jika bukan Anda yang meminta, abaikan email ini. '
        . 'Password lama tetap berlaku.</p></div>';

    return send_email((string) $user['email'], $subject, $html, $text);
}

function recovery_send_account_email(array $user): bool
{
    $isStaff = in_array((string) $user['role'], ['admin', 'kantin'], true);
    $loginUrl = recovery_absolute_url($isStaff ? 'admin/login.php' : 'login.php');
    $role = function_exists('role_label') ? role_label((string) $user['role']) : (string) $user['role'];

    $subject = '[E-Kantin] Informasi akun';
    $text = 'Halo ' . $user['nama'] . ",\n\n"
        . "Email akun E-Kantin Anda: {$user['email']}\n"
        . "Peran: {$role}\n"
        . "Masuk di: {$loginUrl}\n\n"
        . "Jika bukan Anda yang meminta, abaikan email ini.\n";

    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#1c1917;line-height:1.7">'
        . '<h2 style="margin:0 0 8px">Informasi akun</h2>'
        . '<p>Halo <strong>' . e((string) $user['nama']) . '</strong>,</p>'
        . '<p>Email akun E-Kantin Anda adalah:</p>'
        . '<p style="font-size:20px;font-weight:700">' . e((string) $user['email']) . '</p>'
        . '<p>Peran: ' . e($role) . '</p>'
        . '<p><a href="' . e($loginUrl) . '" style="background:#1c1917;color:#fff;'
        . 'padding:10px 16px;border-radius:8px;text-decoration:none">Buka halaman masuk</a></p>'
        . '<p style="color:#57534e;font-size:13px">Jika bukan Anda yang meminta, abaikan email ini.</p></div>';

    return send_email((string) $user['email'], $subject, $html, $text);
}
