<?php
declare(strict_types=1);

/* =========================================================
   Monitor serangan tingkat aplikasi
   Mencatat percobaan SQL injection, XSS, path traversal,
   probing file sensitif, command injection, dan scanner umum.
   ========================================================= */

function security_attack_categories(): array
{
    return [
        'sql_injection'     => ['label' => 'SQL Injection', 'class' => 'badge-red'],
        'xss'               => ['label' => 'XSS', 'class' => 'badge-red'],
        'path_traversal'    => ['label' => 'Path traversal', 'class' => 'badge-red'],
        'sensitive_file'    => ['label' => 'Probing file', 'class' => 'badge-amber'],
        'command_injection' => ['label' => 'Command injection', 'class' => 'badge-red'],
        'scanner'           => ['label' => 'Scanner', 'class' => 'badge-amber'],
        'other'             => ['label' => 'Lainnya', 'class' => 'badge-gray'],
    ];
}

function security_attack_meta(string $kategori): array
{
    $categories = security_attack_categories();

    return $categories[$kategori] ?? $categories['other'];
}

/**
 * Deteksi pola serangan dari URL mentah dan User-Agent.
 * Pola dibuat spesifik agar tidak menandai pencarian biasa.
 */
function security_detect_attack(string $raw): ?array
{
    $decoded = rawurldecode($raw);

    $checks = [
        ['sql_injection', 'Pola UNION SELECT', '/(\bunion\b[\s+%09]+(\ball\b|\bselect\b))/i'],
        ['sql_injection', 'Pola OR/AND tautologi', '/\b(or|and)\b\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+/i'],
        ['sql_injection', 'Fungsi sleep/benchmark', '/\b(sleep|benchmark|pg_sleep)\s*\(/i'],
        ['sql_injection', 'Akses information_schema', '/\binformation_schema\b/i'],
        ['sql_injection', 'Pola DROP/TRUNCATE/ALTER TABLE', '/\b(drop|truncate|alter)\s+table\b/i'],
        ['sql_injection', 'Komentar SQL', '/\b(select|insert|update|delete)\b.+(--|#|\/\*)/i'],

        ['xss', 'Tag script', '/<\s*script\b/i'],
        ['xss', 'Protokol javascript:', '/javascript\s*:/i'],
        ['xss', 'Event handler inline', '/\bon(error|load|click|mouseover|focus|submit)\s*=/i'],
        ['xss', 'Tag iframe/object/embed/svg', '/<\s*(iframe|object|embed|svg)\b/i'],

        ['path_traversal', 'Urutan ../', '/(\.\.\/|\.\.\\\\)/'],
        ['path_traversal', 'Akses /etc/passwd', '/\/etc\/(passwd|shadow)/i'],
        ['path_traversal', 'Wrapper php:// atau file://', '/(php|file|data|expect):\/\//i'],

        ['sensitive_file', 'Probing file .env/.git', '/(^|[\/\\\\])\.(env|git|svn|htaccess|htpasswd|ds_store)([\/\\\\]|$)/i'],
        ['sensitive_file', 'Probing wp-config/phpmyadmin/adminer', '/(wp-config|wp-login|xmlrpc|phpmyadmin|pma|adminer|phpinfo|server-status|actuator|console)(\.php)?([\/\\\\]|$)/i'],
        ['sensitive_file', 'Probing file backup/database', '/(backup|dump|database|db)\.(sql|zip|tar|gz|bak|old)([\/\\\\]|$)/i'],

        ['command_injection', 'Pemanggilan shell setelah ; atau |', '/[;|`]\s*(cat|ls|id|whoami|uname|curl|wget|nc|bash|sh|powershell)\b/i'],
        ['command_injection', 'Pola $(...)', '/\$\([^)]{1,80}\)\s*;/'],
        ['command_injection', 'Fungsi eval/system/passthru', '/\b(eval|system|passthru|shell_exec|exec)\s*\(/i'],

        ['scanner', 'User-Agent scanner dikenal', '/(sqlmap|nikto|nuclei|wpscan|masscan|zgrab|acunetix|nessus|openvas|dirbuster|gobuster|ffuf|feroxbuster)/i'],
    ];

    foreach ($checks as [$kategori, $detail, $pattern]) {
        if (preg_match($pattern, $decoded)) {
            return ['kategori' => $kategori, 'detail' => $detail];
        }
    }

    return null;
}

function security_event_log(PDO $pdo, string $ip, array $detection): void
{
    $method = strtoupper(substr((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), 0, 10));
    $path = mb_substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 255);
    $userAgent = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $kategori = (string) ($detection['kategori'] ?? 'other');
    $detail = mb_substr((string) ($detection['detail'] ?? ''), 0, 255);

    if ($ip === '' || strlen($ip) > 45) {
        return;
    }

    $fingerprint = hash('sha256', $ip . '|' . $kategori . '|' . strtolower($path));

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO security_event
                (fingerprint, ip, method, path, kategori, detail, user_agent, hit_count, last_seen_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())
             ON DUPLICATE KEY UPDATE
                hit_count = hit_count + 1,
                method = VALUES(method),
                detail = VALUES(detail),
                user_agent = VALUES(user_agent),
                last_seen_at = NOW()"
        );
        $stmt->execute([$fingerprint, $ip, $method, $path, $kategori, $detail, $userAgent]);

        // Bersihkan event lama sekali-sekali agar tabel tidak menggelembung.
        if (random_int(1, 200) === 1) {
            $pdo->exec('DELETE FROM security_event WHERE last_seen_at < NOW() - INTERVAL 90 DAY');
        }
    } catch (Throwable $exception) {
        error_log('[E-Kantin] Gagal mencatat event keamanan: ' . $exception->getMessage());
    }
}

function security_monitor_request(PDO $pdo): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }

    $raw = (string) ($_SERVER['REQUEST_URI'] ?? '') . ' ' . (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $detection = security_detect_attack($raw);
    if ($detection === null) {
        return;
    }

    security_event_log($pdo, client_ip(), $detection);
}
