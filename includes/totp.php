<?php
declare(strict_types=1);

/*
 * Implementasi TOTP (RFC 6238) sederhana tanpa dependensi eksternal.
 * Dipakai untuk 2FA akun admin/pengelola. Rahasia disimpan sebagai Base32.
 */

const TOTP_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
const TOTP_PERIOD = 30;
const TOTP_DIGITS = 6;

/**
 * Encode data biner ke Base32 tanpa padding (format yang dipakai authenticator).
 */
function totp_base32_encode(string $data): string
{
    if ($data === '') {
        return '';
    }

    $bits = '';
    $length = strlen($data);
    for ($i = 0; $i < $length; $i++) {
        $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
    }

    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        $out .= TOTP_ALPHABET[bindec($chunk)];
    }

    return $out;
}

/**
 * Decode Base32 menjadi data biner. Karakter tidak valid diabaikan.
 */
function totp_base32_decode(string $secret): string
{
    $secret = strtoupper((string) preg_replace('/[^A-Z2-7]/i', '', $secret));
    if ($secret === '') {
        return '';
    }

    $bits = '';
    $length = strlen($secret);
    for ($i = 0; $i < $length; $i++) {
        $position = strpos(TOTP_ALPHABET, $secret[$i]);
        if ($position === false) {
            continue;
        }
        $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
    }

    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) < 8) {
            break;
        }
        $out .= chr(bindec($byte));
    }

    return $out;
}

/**
 * Buat rahasia acak baru (20 byte = 32 karakter Base32).
 */
function totp_generate_secret(int $bytes = 20): string
{
    return totp_base32_encode(random_bytes($bytes));
}

/**
 * Hitung kode TOTP untuk time-slice tertentu.
 */
function totp_code(string $secret, int $timeSlice): string
{
    $key = totp_base32_decode($secret);
    if ($key === '') {
        return '';
    }

    // 8 byte big-endian: high 32 bit nol + low 32 bit time-slice.
    $time = pack('N*', 0) . pack('N*', $timeSlice);
    $hash = hash_hmac('sha1', $time, $key, true);
    $offset = ord($hash[19]) & 0x0F;

    $value = ((ord($hash[$offset]) & 0x7F) << 24)
        | ((ord($hash[$offset + 1]) & 0xFF) << 16)
        | ((ord($hash[$offset + 2]) & 0xFF) << 8)
        | (ord($hash[$offset + 3]) & 0xFF);

    $modulo = 10 ** TOTP_DIGITS;

    return str_pad((string) ($value % $modulo), TOTP_DIGITS, '0', STR_PAD_LEFT);
}

/**
 * Verifikasi kode TOTP. Mengembalikan time-slice yang cocok atau null.
 * $minSlice mencegah pemakaian ulang kode yang sudah pernah diterima.
 */
function totp_verify(string $secret, string $code, int $window = 1, ?int $minSlice = null): ?int
{
    $code = (string) preg_replace('/\D/', '', $code);
    if (strlen($code) !== TOTP_DIGITS || $secret === '') {
        return null;
    }

    $current = intdiv(time(), TOTP_PERIOD);
    for ($offset = -$window; $offset <= $window; $offset++) {
        $slice = $current + $offset;
        if ($slice < 0) {
            continue;
        }
        if ($minSlice !== null && $slice <= $minSlice) {
            continue;
        }
        $expected = totp_code($secret, $slice);
        if ($expected !== '' && hash_equals($expected, $code)) {
            return $slice;
        }
    }

    return null;
}

/**
 * URI otpauth:// yang bisa dipindai aplikasi authenticator.
 */
function totp_provisioning_uri(string $secret, string $accountLabel, string $issuer = APP_NAME): string
{
    $label = rawurlencode($issuer) . ':' . rawurlencode($accountLabel);
    $query = http_build_query([
        'secret'    => $secret,
        'issuer'    => $issuer,
        'algorithm' => 'SHA1',
        'digits'    => TOTP_DIGITS,
        'period'    => TOTP_PERIOD,
    ], '', '&', PHP_QUERY_RFC3986);

    return 'otpauth://totp/' . $label . '?' . $query;
}

/**
 * Buat kode pemulihan sekali pakai, contoh: A1B2-C3D4.
 */
function totp_generate_recovery_codes(int $count = 8): array
{
    $codes = [];
    for ($i = 0; $i < $count; $i++) {
        $raw = strtoupper(bin2hex(random_bytes(4)));
        $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
    }

    return $codes;
}

/**
 * Simpan hash kode pemulihan sebagai JSON.
 */
function totp_hash_recovery_codes(array $codes): string
{
    $hashes = [];
    foreach ($codes as $code) {
        $hashes[] = password_hash((string) $code, PASSWORD_DEFAULT);
    }

    return (string) json_encode($hashes);
}

/**
 * Normalisasi input kode pemulihan: buang pemisah, jadikan huruf besar.
 */
function totp_normalize_recovery_code(string $code): string
{
    return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
}

/**
 * Cari indeks kode pemulihan yang cocok. Mengembalikan indeks atau null.
 */
function totp_find_recovery_index(?string $storedJson, string $code): ?int
{
    if ($storedJson === null || trim($storedJson) === '') {
        return null;
    }

    $hashes = json_decode($storedJson, true);
    if (!is_array($hashes)) {
        return null;
    }

    $normalized = totp_normalize_recovery_code($code);
    if (strlen($normalized) !== 8) {
        return null;
    }
    $candidate = substr($normalized, 0, 4) . '-' . substr($normalized, 4, 4);

    foreach ($hashes as $index => $hash) {
        if (!is_string($hash)) {
            continue;
        }
        if (password_verify($candidate, $hash)) {
            return (int) $index;
        }
    }

    return null;
}

/**
 * Hapus satu kode pemulihan yang sudah terpakai dari JSON.
 */
function totp_remove_recovery_index(?string $storedJson, int $index): string
{
    if ($storedJson === null || trim($storedJson) === '') {
        return '';
    }

    $hashes = json_decode($storedJson, true);
    if (!is_array($hashes)) {
        return '';
    }

    unset($hashes[$index]);

    return (string) json_encode(array_values($hashes));
}
