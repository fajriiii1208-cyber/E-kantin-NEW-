<?php
declare(strict_types=1);

/* =========================================================
   Notifikasi WhatsApp admin melalui gateway Fonnte.
   Isi WA_TOKEN di config.local.php untuk mengaktifkan.
   ========================================================= */

function wa_config(): array
{
    return [
        'provider' => defined('WA_PROVIDER') ? strtolower(trim((string) WA_PROVIDER)) : 'fonnte',
        'token'    => defined('WA_TOKEN') ? trim((string) WA_TOKEN) : '',
        'number'   => defined('WA_ALERT_NUMBER') ? trim((string) WA_ALERT_NUMBER) : '',
        'api_url'  => defined('WA_API_URL') ? trim((string) WA_API_URL) : 'https://api.fonnte.com/send',
    ];
}

function wa_normalize_number(string $number): string
{
    $digits = preg_replace('/\D+/', '', $number) ?? '';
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

function wa_configured(): bool
{
    $config = wa_config();
    $number = wa_normalize_number($config['number']);

    return $config['token'] !== ''
        && strlen($number) >= 8
        && strlen($number) <= 15
        && function_exists('curl_init');
}

function wa_last_error(): string
{
    return (string) ($GLOBALS['_ek_wa_error'] ?? '');
}

function wa_set_error(string $message): bool
{
    $GLOBALS['_ek_wa_error'] = $message;
    error_log('[E-Kantin WA] ' . $message);

    return false;
}

/**
 * Kirim pesan WhatsApp ke admin. Fonnte memakai POST form + header Authorization.
 * Pesan dipotong agar tidak melebihi batas gateway.
 */
function wa_send(string $message, ?string $to = null): bool
{
    $GLOBALS['_ek_wa_error'] = '';

    $config = wa_config();
    if ($config['token'] === '') {
        return wa_set_error('WA_TOKEN belum diisi di config.local.php.');
    }
    if (!function_exists('curl_init')) {
        return wa_set_error('Ekstensi cURL PHP tidak aktif.');
    }

    $target = wa_normalize_number($to ?? $config['number']);
    if ($target === '') {
        return wa_set_error('Nomor WhatsApp tujuan tidak valid.');
    }

    $message = trim($message);
    if ($message === '') {
        return wa_set_error('Pesan WhatsApp kosong.');
    }
    if (mb_strlen($message) > 3500) {
        $message = mb_substr($message, 0, 3490) . "\n…";
    }

    $payload = [
        'target'  => $target,
        'message' => $message,
    ];

    $curl = curl_init($config['api_url'] !== '' ? $config['api_url'] : 'https://api.fonnte.com/send');
    if ($curl === false) {
        return wa_set_error('Gagal memulai koneksi cURL.');
    }

    curl_setopt_array($curl, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => [
            'Authorization: ' . $config['token'],
            'Content-Type: application/x-www-form-urlencoded',
        ],
    ]);

    $response = curl_exec($curl);
    $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false) {
        return wa_set_error('Koneksi WhatsApp gagal: ' . $curlError);
    }

    $decoded = json_decode((string) $response, true);
    $ok = $statusCode >= 200 && $statusCode < 300
        && (!is_array($decoded) || ($decoded['status'] ?? true) !== false);

    if (!$ok) {
        $reason = is_array($decoded)
            ? (string) ($decoded['reason'] ?? $decoded['message'] ?? $response)
            : (string) $response;
        return wa_set_error('Gateway menolak pesan (HTTP ' . $statusCode . '): ' . mb_substr($reason, 0, 300));
    }

    return true;
}
