<?php
declare(strict_types=1);

/* =========================================================
   Riwayat login & deteksi aktivitas mencurigakan
   ========================================================= */

/**
 * IP klien yang dicatat. Secara default memakai REMOTE_ADDR karena
 * header X-Forwarded-For bisa dipalsukan. Aktifkan TRUST_PROXY_HEADERS
 * hanya jika aplikasi memang berada di belakang reverse proxy tepercaya.
 */
function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    if (defined('TRUST_PROXY_HEADERS') && TRUST_PROXY_HEADERS) {
        $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        foreach (explode(',', $forwarded) as $candidate) {
            $candidate = trim($candidate);
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                $ip = $candidate;
                break;
            }
        }
    }

    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function login_device_label(?string $userAgent): string
{
    $userAgent = trim((string) $userAgent);
    if ($userAgent === '') {
        return 'Tidak diketahui';
    }

    $browser = 'Peramban lain';
    foreach ([
        'Edg/'            => 'Edge',
        'OPR/'            => 'Opera',
        'Chrome/'         => 'Chrome',
        'Firefox/'        => 'Firefox',
        'Safari/'         => 'Safari',
        'curl/'           => 'curl',
        'PostmanRuntime/' => 'Postman',
    ] as $needle => $label) {
        if (stripos($userAgent, $needle) !== false) {
            $browser = $label;
            break;
        }
    }

    $os = 'Sistem lain';
    foreach ([
        'Windows'   => 'Windows',
        'Android'   => 'Android',
        'iPhone'    => 'iPhone',
        'iPad'      => 'iPad',
        'Mac OS X'  => 'macOS',
        'Linux'     => 'Linux',
    ] as $needle => $label) {
        if (stripos($userAgent, $needle) !== false) {
            $os = $label;
            break;
        }
    }

    return $browser . ' · ' . $os;
}

function login_history_status_meta(string $status): array
{
    return match ($status) {
        'success'     => ['label' => 'Berhasil', 'class' => 'badge-green'],
        'pending_2fa' => ['label' => 'Menunggu 2FA', 'class' => 'badge-blue'],
        'logout'      => ['label' => 'Keluar', 'class' => 'badge-gray'],
        'blocked'     => ['label' => 'Diblokir', 'class' => 'badge-red'],
        '2fa_failed'  => ['label' => 'Kode 2FA salah', 'class' => 'badge-red'],
        'inactive'    => ['label' => 'Akun nonaktif', 'class' => 'badge-amber'],
        'wrong_portal'=> ['label' => 'Portal salah', 'class' => 'badge-amber'],
        default       => ['label' => 'Gagal', 'class' => 'badge-red'],
    };
}

function login_history_statuses(): array
{
    return ['success', 'failed', 'blocked', 'pending_2fa', '2fa_failed', 'inactive', 'wrong_portal', 'logout'];
}

function login_history_scope_label(string $scope): string
{
    return match ($scope) {
        'staff' => 'Admin / Kantin',
        '2fa'   => 'Verifikasi 2FA',
        default => 'Siswa',
    };
}

function login_history_reason_label(?string $reason): string
{
    return match ((string) $reason) {
        'unknown_email' => 'Email tidak terdaftar',
        'wrong_password'=> 'Password salah',
        'inactive'      => 'Akun belum aktif / dinonaktifkan',
        'wrong_portal'  => 'Peran akun tidak sesuai portal',
        'throttle'      => 'Terlalu banyak percobaan',
        'wrong_code'    => 'Kode 2FA salah',
        'too_many_2fa'  => 'Kode 2FA salah terlalu sering',
        'recovery_code' => 'Memakai kode pemulihan',
        'totp'          => 'Kode authenticator',
        'manual_logout' => 'Keluar sendiri',
        ''              => '-',
        default         => (string) $reason,
    };
}

/* =========================================================
   Pencatatan & penilaian risiko
   ========================================================= */

function login_history_record(PDO $pdo, array $event): void
{
    try {
        $email = strtolower(trim((string) ($event['email'] ?? '')));
        if ($email === '' || strlen($email) > 150) {
            return;
        }

        $status = (string) ($event['status'] ?? 'failed');
        if (!in_array($status, login_history_statuses(), true)) {
            $status = 'failed';
        }

        $scope = (string) ($event['scope'] ?? 'siswa');
        if (!in_array($scope, ['siswa', 'staff', '2fa'], true)) {
            $scope = 'siswa';
        }

        $userId = isset($event['user_id']) ? (int) $event['user_id'] : null;
        if ($userId !== null && $userId <= 0) {
            $userId = null;
        }

        $nama = isset($event['nama']) ? mb_substr(trim((string) $event['nama']), 0, 100) : null;
        $role = isset($event['role']) ? mb_substr(trim((string) $event['role']), 0, 20) : null;
        $reason = mb_substr(trim((string) ($event['reason'] ?? '')), 0, 255);
        $ip = trim((string) ($event['ip'] ?? client_ip()));
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = '0.0.0.0';
        }
        $userAgent = mb_substr(trim((string) ($event['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''))), 0, 255);

        [$suspicious, $suspicionReason] = login_history_assess($pdo, [
            'user_id' => $userId,
            'email'   => $email,
            'role'    => $role,
            'status'  => $status,
            'reason'  => $reason,
            'ip'      => $ip,
        ]);

        $stmt = $pdo->prepare(
            'INSERT INTO login_history
                (user_id, email, nama, role, scope, status, reason, ip, user_agent, is_suspicious, suspicion_reason)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $email,
            $nama !== '' ? $nama : null,
            $role !== '' ? $role : null,
            $scope,
            $status,
            $reason !== '' ? $reason : null,
            $ip,
            $userAgent !== '' ? $userAgent : null,
            $suspicious ? 1 : 0,
            $suspicious ? mb_substr($suspicionReason, 0, 255) : null,
        ]);

        $historyId = (int) $pdo->lastInsertId();

        if ($suspicious) {
            login_history_notify_suspicious($pdo, $historyId);
        }

        // Retensi 180 hari; dijalankan sesekali agar tidak membebani login.
        if (random_int(1, 200) === 1) {
            $pdo->exec('DELETE FROM login_history WHERE created_at < NOW() - INTERVAL 180 DAY');
        }
    } catch (Throwable $exception) {
        // Riwayat login tidak boleh membuat proses login gagal.
        error_log('[E-Kantin] Gagal mencatat riwayat login: ' . $exception->getMessage());
    }
}

/**
 * Tentukan apakah sebuah percobaan login perlu ditandai mencurigakan.
 * Semua alasan memakai bahasa manusia agar mudah dibaca di admin & email.
 */
function login_history_assess(PDO $pdo, array $event): array
{
    $reasons = [];
    $status = (string) ($event['status'] ?? '');
    $email = (string) ($event['email'] ?? '');
    $ip = (string) ($event['ip'] ?? '');
    $reason = (string) ($event['reason'] ?? '');
    $userId = (int) ($event['user_id'] ?? 0);

    if ($status === 'blocked') {
        $reasons[] = 'Percobaan saat akses sedang diblokir';
    }

    if ($status === 'failed' && $reason === 'unknown_email') {
        $reasons[] = 'Email tidak terdaftar';
    }

    if (in_array($status, ['failed', 'blocked', '2fa_failed'], true)) {
        $failIp = $pdo->prepare(
            "SELECT COUNT(*) FROM login_history
             WHERE ip = ? AND status IN ('failed','blocked','2fa_failed')
               AND created_at >= NOW() - INTERVAL 15 MINUTE"
        );
        // Hitungan di bawah belum termasuk percobaan saat ini, jadi ambang
        // dikurangi satu (5 percobaan = 4 baris lama + baris ini).
        $failIp->execute([$ip]);
        if ((int) $failIp->fetchColumn() >= 4) {
            $reasons[] = '≥5 percobaan gagal dari IP yang sama dalam 15 menit';
        }

        $failEmail = $pdo->prepare(
            "SELECT COUNT(*) FROM login_history
             WHERE email = ? AND status IN ('failed','blocked','2fa_failed')
               AND created_at >= NOW() - INTERVAL 15 MINUTE"
        );
        $failEmail->execute([$email]);
        if ((int) $failEmail->fetchColumn() >= 4) {
            $reasons[] = '≥5 percobaan gagal untuk akun ini dalam 15 menit';
        }

        $fail2fa = $pdo->prepare(
            "SELECT COUNT(*) FROM login_history
             WHERE email = ? AND status = '2fa_failed'
               AND created_at >= NOW() - INTERVAL 15 MINUTE"
        );
        $fail2fa->execute([$email]);
        if ((int) $fail2fa->fetchColumn() >= 2) {
            $reasons[] = '≥3 kode 2FA salah untuk akun ini dalam 15 menit';
        }
    }

    if ($status === 'success' && $userId > 0) {
        $prior = $pdo->prepare(
            "SELECT COUNT(*) FROM login_history
             WHERE email = ? AND status = 'success' AND created_at < NOW()"
        );
        $prior->execute([$email]);

        if ((int) $prior->fetchColumn() > 0) {
            $knownIp = $pdo->prepare(
                "SELECT COUNT(*) FROM login_history
                 WHERE email = ? AND status = 'success' AND ip = ?
                   AND created_at >= NOW() - INTERVAL 90 DAY"
            );
            $knownIp->execute([$email, $ip]);
            if ((int) $knownIp->fetchColumn() === 0) {
                $reasons[] = 'Login berhasil dari IP yang belum pernah dipakai';
            }
        }
    }

    return [$reasons !== [], implode('; ', $reasons)];
}

function login_history_notify_suspicious(PDO $pdo, int $historyId): void
{
    try {
        require_once __DIR__ . '/mailer.php';
        require_once __DIR__ . '/whatsapp.php';
        if (!mail_configured() && !wa_configured()) {
            return;
        }

        // Batasi notifikasi agar brute-force tidak membanjiri email/WhatsApp.
        $lastNotified = $pdo->query(
            'SELECT MAX(notified_at) FROM login_history WHERE notified_at IS NOT NULL'
        )->fetchColumn();
        if ($lastNotified && time() - (int) strtotime((string) $lastNotified) < 600) {
            return;
        }

        $stmt = $pdo->prepare('SELECT * FROM login_history WHERE id = ?');
        $stmt->execute([$historyId]);
        $row = $stmt->fetch();
        if (!$row) {
            return;
        }

        $recipients = mail_configured() ? admin_alert_recipients($pdo) : [];
        if (!$recipients && !wa_configured()) {
            return;
        }

        $statusMeta = login_history_status_meta((string) $row['status']);
        $details = [
            'Waktu'          => date('d/m/Y H:i:s', strtotime((string) $row['created_at'])),
            'Email'          => (string) $row['email'],
            'Nama'           => (string) ($row['nama'] ?? '-'),
            'Peran'          => $row['role'] ? role_label((string) $row['role']) : '-',
            'Portal'         => login_history_scope_label((string) $row['scope']),
            'Status'         => $statusMeta['label'],
            'Alasan'         => login_history_reason_label($row['reason'] ?? ''),
            'IP'             => (string) $row['ip'],
            'Perangkat'      => login_device_label($row['user_agent'] ?? ''),
            'Kecurigaan'     => (string) ($row['suspicion_reason'] ?? '-'),
        ];

        $rowsHtml = '';
        $textLines = [];
        foreach ($details as $label => $value) {
            $rowsHtml .= '<tr><td style="padding:6px 10px;border-bottom:1px solid #eee;color:#57534e;">'
                . e($label) . '</td><td style="padding:6px 10px;border-bottom:1px solid #eee;"><strong>'
                . e($value) . '</strong></td></tr>';
            $textLines[] = $label . ': ' . $value;
        }

        $link = url('admin/login-history.php?suspicious=1');
        $html = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#1c1917;">'
            . '<h2 style="margin:0 0 6px;">⚠️ Login mencurigakan terdeteksi</h2>'
            . '<p style="color:#57534e;">Sistem mencatat aktivitas yang tidak biasa pada E-Kantin.</p>'
            . '<table style="border-collapse:collapse;width:100%;max-width:640px;background:#fff;border:1px solid #eee;">'
            . $rowsHtml
            . '</table>'
            . '<p style="margin-top:16px;"><a href="' . e($link) . '" '
            . 'style="background:#1c1917;color:#fff;padding:10px 16px;border-radius:8px;text-decoration:none;">'
            . 'Buka riwayat login</a></p>'
            . '<p style="color:#78716c;font-size:12px;">Email otomatis dari E-Kantin.</p></div>';

        $text = "Login mencurigakan terdeteksi\n\n" . implode("\n", $textLines)
            . "\n\nBuka: " . $link;

        $sent = false;

        if ($recipients && mail_configured()
            && send_email($recipients, '[E-Kantin] Login mencurigakan terdeteksi', $html, $text)) {
            $sent = true;
        }

        if (wa_configured()) {
            $waText = "⚠️ *Login mencurigakan E-Kantin*\n\n"
                . implode("\n", $textLines)
                . "\n\nBuka: " . $link;
            if (wa_send($waText)) {
                $sent = true;
            }
        }

        if ($sent) {
            $pdo->prepare('UPDATE login_history SET notified_at = NOW() WHERE id = ?')->execute([$historyId]);
        }
    } catch (Throwable $exception) {
        error_log('[E-Kantin] Gagal mengirim peringatan login: ' . $exception->getMessage());
    }
}

/* =========================================================
   Query, filter, dan ekspor
   ========================================================= */

function login_history_filters(array $source): array
{
    $validDate = static function (string $value): bool {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    };

    $from = trim((string) ($source['from'] ?? ''));
    $to = trim((string) ($source['to'] ?? ''));
    $status = trim((string) ($source['status'] ?? ''));
    $scope = trim((string) ($source['scope'] ?? ''));

    return [
        'email'      => mb_substr(trim((string) ($source['email'] ?? '')), 0, 150),
        'ip'         => mb_substr(trim((string) ($source['ip'] ?? '')), 0, 45),
        'status'     => in_array($status, login_history_statuses(), true) ? $status : '',
        'scope'      => in_array($scope, ['siswa', 'staff', '2fa'], true) ? $scope : '',
        'suspicious' => !empty($source['suspicious']),
        'from'       => $validDate($from) ? $from : '',
        'to'         => $validDate($to) ? $to : '',
    ];
}

function login_history_build_where(array $filters): array
{
    $where = [];
    $params = [];

    if ($filters['email'] !== '') {
        $where[] = '(email LIKE ? OR nama LIKE ?)';
        $like = '%' . $filters['email'] . '%';
        $params[] = $like;
        $params[] = $like;
    }
    if ($filters['ip'] !== '') {
        $where[] = 'ip LIKE ?';
        $params[] = '%' . $filters['ip'] . '%';
    }
    if ($filters['status'] !== '') {
        $where[] = 'status = ?';
        $params[] = $filters['status'];
    }
    if ($filters['scope'] !== '') {
        $where[] = 'scope = ?';
        $params[] = $filters['scope'];
    }
    if ($filters['suspicious']) {
        $where[] = 'is_suspicious = 1';
    }
    if ($filters['from'] !== '') {
        $where[] = 'created_at >= ?';
        $params[] = $filters['from'] . ' 00:00:00';
    }
    if ($filters['to'] !== '') {
        $where[] = 'created_at < DATE_ADD(?, INTERVAL 1 DAY)';
        $params[] = $filters['to'];
    }

    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
}

function login_history_fetch(PDO $pdo, array $filters, int $limit = 50, int $offset = 0): array
{
    [$whereSql, $params] = login_history_build_where($filters);
    $limit = max(1, min(10000, $limit));
    $offset = max(0, $offset);

    $sql = "SELECT * FROM login_history $whereSql
            ORDER BY created_at DESC, id DESC
            LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function login_history_count(PDO $pdo, array $filters): int
{
    [$whereSql, $params] = login_history_build_where($filters);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_history $whereSql");
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

function login_history_summary(PDO $pdo): array
{
    return $pdo->query(
        "SELECT
            COUNT(CASE WHEN status = 'success' AND created_at >= CURDATE() THEN 1 END) AS sukses_hari_ini,
            COUNT(CASE WHEN status IN ('failed','blocked','2fa_failed') AND created_at >= CURDATE() THEN 1 END) AS gagal_hari_ini,
            COUNT(CASE WHEN is_suspicious = 1 AND created_at >= NOW() - INTERVAL 24 HOUR THEN 1 END) AS curiga_24jam,
            COUNT(DISTINCT CASE WHEN created_at >= CURDATE() THEN ip END) AS ip_hari_ini
         FROM login_history"
    )->fetch() ?: [];
}

function login_history_export_columns(): array
{
    return [
        'Waktu',
        'Email',
        'Terdaftar',
        'Nama',
        'Peran',
        'Portal',
        'Status',
        'Alasan',
        'IP',
        'Perangkat',
        'Mencurigakan',
        'Alasan Curiga',
    ];
}

function login_history_export_row(array $row): array
{
    $safe = static function (string $value): string {
        return preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
    };

    $email = (string) $row['email'];
    $statusMeta = login_history_status_meta((string) $row['status']);

    return [
        date('Y-m-d H:i:s', strtotime((string) $row['created_at'])),
        $safe($email),
        empty($row['user_id']) ? 'Tidak' : 'Ya',
        $safe((string) ($row['nama'] ?? '-')),
        $row['role'] ? role_label((string) $row['role']) : '-',
        login_history_scope_label((string) $row['scope']),
        $statusMeta['label'],
        login_history_reason_label($row['reason'] ?? ''),
        (string) $row['ip'],
        login_device_label($row['user_agent'] ?? ''),
        (int) $row['is_suspicious'] === 1 ? 'Ya' : 'Tidak',
        $safe((string) ($row['suspicion_reason'] ?? '-')),
    ];
}

function login_history_csv(array $rows): string
{
    $handle = fopen('php://temp', 'r+');
    if ($handle === false) {
        return '';
    }

    fwrite($handle, "\xEF\xBB\xBF");
    fputcsv($handle, login_history_export_columns());
    foreach ($rows as $row) {
        fputcsv($handle, login_history_export_row($row));
    }

    rewind($handle);
    $csv = (string) stream_get_contents($handle);
    fclose($handle);

    return $csv;
}

function login_history_email_table(array $rows, string $title, string $periodLabel): string
{
    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#1c1917;">'
        . '<h2 style="margin:0 0 4px;">' . e($title) . '</h2>'
        . '<p style="color:#57534e;margin:0 0 14px;">Periode: ' . e($periodLabel)
        . ' · ' . count($rows) . ' catatan.</p>';

    if (!$rows) {
        return $html . '<p>Tidak ada aktivitas login pada periode ini.</p></div>';
    }

    $html .= '<table style="border-collapse:collapse;width:100%;font-size:12px;background:#fff;">'
        . '<thead><tr style="background:#f5f1ea;">';
    foreach (['Waktu', 'Email', 'Nama', 'Status', 'IP', 'Perangkat', 'Curiga'] as $header) {
        $html .= '<th style="padding:7px 9px;text-align:left;border-bottom:2px solid #e7e0d5;">'
            . e($header) . '</th>';
    }
    $html .= '</tr></thead><tbody>';

    foreach ($rows as $row) {
        $statusMeta = login_history_status_meta((string) $row['status']);
        $highlight = (int) $row['is_suspicious'] === 1 ? 'background:#fef2f2;' : '';
        $html .= '<tr style="' . $highlight . '">'
            . '<td style="padding:6px 9px;border-bottom:1px solid #f1ece4;white-space:nowrap;">'
            . e(date('d/m/Y H:i', strtotime((string) $row['created_at']))) . '</td>'
            . '<td style="padding:6px 9px;border-bottom:1px solid #f1ece4;">' . e((string) $row['email']) . '</td>'
            . '<td style="padding:6px 9px;border-bottom:1px solid #f1ece4;">' . e((string) ($row['nama'] ?? '-')) . '</td>'
            . '<td style="padding:6px 9px;border-bottom:1px solid #f1ece4;">' . e($statusMeta['label']) . '</td>'
            . '<td style="padding:6px 9px;border-bottom:1px solid #f1ece4;">' . e((string) $row['ip']) . '</td>'
            . '<td style="padding:6px 9px;border-bottom:1px solid #f1ece4;">' . e(login_device_label($row['user_agent'] ?? '')) . '</td>'
            . '<td style="padding:6px 9px;border-bottom:1px solid #f1ece4;">'
            . ((int) $row['is_suspicious'] === 1 ? '⚠️ Ya' : 'Tidak') . '</td>'
            . '</tr>';
    }

    return $html . '</tbody></table>'
        . '<p style="color:#78716c;font-size:12px;margin-top:14px;">Email otomatis dari E-Kantin.</p></div>';
}
