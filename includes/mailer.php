<?php
declare(strict_types=1);

/* =========================================================
   Pengiriman email (SMTP atau mail()) tanpa library eksternal
   ========================================================= */

function mail_config(): array
{
    $hasHost = defined('MAIL_HOST') && trim((string) MAIL_HOST) !== '';
    $transport = defined('MAIL_TRANSPORT')
        ? strtolower(trim((string) MAIL_TRANSPORT))
        : ($hasHost ? 'smtp' : 'mail');

    return [
        'transport'  => $transport,
        'host'       => defined('MAIL_HOST') ? trim((string) MAIL_HOST) : '',
        'port'       => defined('MAIL_PORT') ? (int) MAIL_PORT : 587,
        'encryption' => defined('MAIL_ENCRYPTION') ? strtolower(trim((string) MAIL_ENCRYPTION)) : 'tls',
        'username'   => defined('MAIL_USERNAME') ? (string) MAIL_USERNAME : '',
        'password'   => defined('MAIL_PASSWORD') ? (string) MAIL_PASSWORD : '',
        'from'       => defined('MAIL_FROM') ? trim((string) MAIL_FROM) : '',
        'from_name'  => defined('MAIL_FROM_NAME') ? trim((string) MAIL_FROM_NAME) : APP_NAME,
    ];
}

function mail_configured(): bool
{
    $config = mail_config();
    if (!in_array($config['transport'], ['smtp', 'mail'], true)) {
        return false;
    }
    if (!filter_var($config['from'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if ($config['transport'] === 'smtp') {
        if ($config['host'] === '' || !function_exists('stream_socket_client')) {
            return false;
        }
        // Jika memakai autentikasi, username dan password harus sama-sama terisi.
        if (($config['username'] !== '' || $config['password'] !== '')
            && ($config['username'] === '' || $config['password'] === '')) {
            return false;
        }

        return true;
    }

    return function_exists('mail');
}

function mail_last_error(): string
{
    return (string) ($GLOBALS['_ek_mail_error'] ?? '');
}

function mail_set_error(string $message): bool
{
    $GLOBALS['_ek_mail_error'] = $message;
    error_log('[E-Kantin mail] ' . $message);

    return false;
}

function mail_recipients(array|string $to): array
{
    $list = is_array($to) ? $to : preg_split('/[,;]+/', $to);
    $clean = [];

    foreach ((array) $list as $address) {
        $address = trim((string) $address);
        if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL)) {
            $clean[] = $address;
        }
    }

    return array_values(array_unique($clean));
}

function admin_alert_recipients(PDO $pdo): array
{
    if (defined('LOGIN_ALERT_EMAIL') && trim((string) LOGIN_ALERT_EMAIL) !== '') {
        $recipients = mail_recipients((string) LOGIN_ALERT_EMAIL);
        if ($recipients) {
            return $recipients;
        }
    }

    try {
        $rows = $pdo->query(
            "SELECT email FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id LIMIT 10"
        )->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $exception) {
        return [];
    }

    return mail_recipients(array_map('strval', $rows));
}

function mail_header_safe(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
}

function mail_domain(): string
{
    $from = mail_config()['from'];
    $at = strrpos($from, '@');

    return $at !== false ? substr($from, $at + 1) : 'localhost';
}

function mail_build_message(array $config, array $recipients, string $subject, string $html, string $text, array $attachments): string
{
    $mixedBoundary = '=_ek_mixed_' . bin2hex(random_bytes(10));
    $altBoundary = '=_ek_alt_' . bin2hex(random_bytes(10));
    $fromName = mail_header_safe((string) $config['from_name']);

    $headers = [
        'Date: ' . date('r'),
        'From: ' . ($fromName !== '' ? '=?UTF-8?B?' . base64_encode($fromName) . '?= ' : '') . '<' . $config['from'] . '>',
        'To: ' . implode(', ', $recipients),
        'Subject: =?UTF-8?B?' . base64_encode(mail_header_safe($subject)) . '?=',
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . mail_domain() . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/mixed; boundary="' . $mixedBoundary . '"',
    ];

    $body = '--' . $mixedBoundary . "\r\n";
    $body .= 'Content-Type: multipart/alternative; boundary="' . $altBoundary . "\"\r\n\r\n";

    $body .= '--' . $altBoundary . "\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($text !== '' ? $text : strip_tags($html)), 76, "\r\n") . "\r\n";

    $body .= '--' . $altBoundary . "\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($html), 76, "\r\n") . "\r\n";

    $body .= '--' . $altBoundary . "--\r\n";

    foreach ($attachments as $attachment) {
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($attachment['name'] ?? 'lampiran.txt'));
        $type = (string) ($attachment['type'] ?? 'application/octet-stream');
        $data = (string) ($attachment['data'] ?? '');

        $body .= '--' . $mixedBoundary . "\r\n";
        $body .= 'Content-Type: ' . $type . '; name="' . $name . "\"\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n";
        $body .= 'Content-Disposition: attachment; filename="' . $name . "\"\r\n\r\n";
        $body .= chunk_split(base64_encode($data), 76, "\r\n") . "\r\n";
    }

    $body .= '--' . $mixedBoundary . "--\r\n";

    return implode("\r\n", $headers) . "\r\n\r\n" . $body;
}

/**
 * Baca satu balasan SMTP (mendukung balasan multi-baris).
 */
function smtp_read($socket): string
{
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (preg_match('/^\d{3} /', $line)) {
            break;
        }
    }

    if ($response === '') {
        throw new RuntimeException('Koneksi SMTP terputus.');
    }

    return $response;
}

function smtp_command($socket, string $command, array $expected, string $context): string
{
    if (fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException('Gagal mengirim perintah SMTP: ' . $context);
    }

    $response = smtp_read($socket);
    $code = (int) substr($response, 0, 3);
    if (!in_array($code, $expected, true)) {
        throw new RuntimeException('SMTP ' . $context . ' gagal (kode ' . $code . ').');
    }

    return $response;
}

function smtp_send(array $config, array $recipients, string $message): bool
{
    $host = $config['host'];
    $port = $config['port'] > 0 ? $config['port'] : 587;
    $encryption = $config['encryption'];

    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT);
    if ($socket === false) {
        return mail_set_error('Tidak bisa terhubung ke SMTP ' . $host . ':' . $port . ' — ' . $errstr);
    }

    stream_set_timeout($socket, 15);

    try {
        $greeting = smtp_read($socket);
        if ((int) substr($greeting, 0, 3) !== 220) {
            throw new RuntimeException('Server SMTP menolak koneksi (kode ' . substr($greeting, 0, 3) . ').');
        }

        $ehloHost = preg_replace('/[^A-Za-z0-9.-]/', '', (string) (gethostname() ?: 'localhost')) ?: 'localhost';
        smtp_command($socket, 'EHLO ' . $ehloHost, [250], 'EHLO');

        if ($encryption === 'tls') {
            smtp_command($socket, 'STARTTLS', [220], 'STARTTLS');
            $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                $crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            }
            if (!stream_socket_enable_crypto($socket, true, $crypto)) {
                throw new RuntimeException('Negosiasi TLS gagal.');
            }
            smtp_command($socket, 'EHLO ' . $ehloHost, [250], 'EHLO setelah TLS');
        }

        if ($config['username'] !== '') {
            smtp_command($socket, 'AUTH LOGIN', [334], 'AUTH LOGIN');
            smtp_command($socket, base64_encode($config['username']), [334], 'AUTH username');
            smtp_command($socket, base64_encode($config['password']), [235], 'AUTH password');
        }

        smtp_command($socket, 'MAIL FROM:<' . $config['from'] . '>', [250], 'MAIL FROM');
        foreach ($recipients as $recipient) {
            smtp_command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251], 'RCPT TO');
        }

        smtp_command($socket, 'DATA', [354], 'DATA');

        $data = preg_replace("/\r\n|\r|\n/", "\r\n", $message);
        $data = preg_replace('/^\./m', '..', (string) $data);
        if (fwrite($socket, $data . "\r\n.\r\n") === false) {
            throw new RuntimeException('Gagal mengirim isi email.');
        }

        $response = smtp_read($socket);
        if ((int) substr($response, 0, 3) !== 250) {
            throw new RuntimeException('Email ditolak server SMTP (kode ' . substr($response, 0, 3) . ').');
        }

        @fwrite($socket, "QUIT\r\n");
        fclose($socket);

        return true;
    } catch (Throwable $exception) {
        @fclose($socket);
        return mail_set_error($exception->getMessage());
    }
}

function send_email(array|string $to, string $subject, string $html, string $text = '', array $attachments = []): bool
{
    $GLOBALS['_ek_mail_error'] = '';

    if (!mail_configured()) {
        return mail_set_error('Email belum dikonfigurasi. Isi MAIL_* dan LOGIN_ALERT_EMAIL di config.local.php.');
    }

    $recipients = mail_recipients($to);
    if (!$recipients) {
        return mail_set_error('Alamat email tujuan tidak valid.');
    }

    $config = mail_config();
    $message = mail_build_message($config, $recipients, $subject, $html, $text, $attachments);

    if ($config['transport'] === 'mail') {
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . ($config['from_name'] !== '' ? '=?UTF-8?B?' . base64_encode(mail_header_safe($config['from_name'])) . '?= ' : '') . '<' . $config['from'] . '>',
        ];
        $ok = @mail(
            implode(', ', $recipients),
            '=?UTF-8?B?' . base64_encode(mail_header_safe($subject)) . '?=',
            $html,
            implode("\r\n", $headers)
        );
        if (!$ok) {
            return mail_set_error('Fungsi mail() gagal mengirim email. Server mungkin tidak mendukung email lokal.');
        }

        return true;
    }

    return smtp_send($config, $recipients, $message);
}
