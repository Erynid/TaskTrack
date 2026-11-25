<?php
/**
 * TaskTrack - Security Module & Rate Limiting Engine
 * Security Review & Remediation (OWASP Top 10:2025)
 * 
 * Meliputi:
 * - A07:2025 Authentication Failures: Database & Session Rate Limiter (Brute Force Protection)
 * - A02:2025 Security Misconfiguration: Content Security Policy (CSP) & Security Headers
 * - A05:2025 Injection: Safe JSON serialization for HTML Script Context
 * - A10:2025 Exceptional Conditions: Fail-Closed Route & Auth Boundaries
 */

require_once __DIR__ . '/database.php';

/**
 * Pastikan tabel login_attempts tersedia pada basis data (Lazy Auto-Migration)
 */
function initSecurityTables(): void
{
    static $initialized = false;
    if ($initialized) {
        return;
    }

    try {
        $pdo = Database::getInstance();
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS login_attempts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ip_address VARCHAR(45) NOT NULL,
                email VARCHAR(100) NOT NULL,
                attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ip_attempt (ip_address, attempted_at),
                INDEX idx_email_attempt (email, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        $initialized = true;
    } catch (Throwable $e) {
        error_log('[TaskTrack Security Table Init Error] ' . $e->getMessage());
    }
}

/**
 * Dapatkan alamat IP klien dengan sanitasi
 */
function getClientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    // Validasi format IPv4 atau IPv6
    if (filter_var($ip, FILTER_VALIDATE_IP)) {
        return $ip;
    }
    return '127.0.0.1';
}

/**
 * Cek apakah IP atau Email sedang terkena limit percobaan login (A07:2025 Brute Force)
 * Aturan: Maksimal 5 kegagalan dalam jendela 15 menit (900 detik).
 *
 * @param string $email
 * @param string|null $ip
 * @return array ['limited' => bool, 'retry_after_minutes' => int, 'remaining_attempts' => int]
 */
function checkLoginRateLimit(string $email, ?string $ip = null): array
{
    initSecurityTables();
    $ip = $ip ?? getClientIp();
    $email = strtolower(trim($email));
    $maxAttempts = 5;
    $windowSeconds = 900; // 15 menit

    try {
        $pdo = Database::getInstance();
        // Hitung kegagalan berdasarkan IP atau target Email menggunakan waktu basis data internal
        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS total, 
                   TIMESTAMPDIFF(SECOND, MAX(attempted_at), NOW()) AS elapsed_seconds
            FROM login_attempts 
            WHERE (ip_address = :ip OR (email != '' AND email = :email))
              AND attempted_at >= DATE_SUB(NOW(), INTERVAL 900 SECOND)
        ");
        $stmt->execute([
            'ip' => $ip,
            'email' => $email
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $totalFailures = (int)($row['total'] ?? 0);

        if ($totalFailures >= $maxAttempts) {
            $elapsed = max(0, (int)($row['elapsed_seconds'] ?? 0));
            $remainingSeconds = max(60, $windowSeconds - $elapsed);
            $retryAfterMinutes = (int)ceil($remainingSeconds / 60);

            return [
                'limited' => true,
                'retry_after_minutes' => $retryAfterMinutes,
                'remaining_attempts' => 0,
                'total_failures' => $totalFailures
            ];
        }

        return [
            'limited' => false,
            'retry_after_minutes' => 0,
            'remaining_attempts' => max(0, $maxAttempts - $totalFailures),
            'total_failures' => $totalFailures
        ];
    } catch (Throwable $e) {
        error_log('[TaskTrack RateLimit Check Error] ' . $e->getMessage());
        return [
            'limited' => false,
            'retry_after_minutes' => 0,
            'remaining_attempts' => $maxAttempts,
            'total_failures' => 0
        ];
    }
}

/**
 * Catat kegagalan login untuk IP & Email terkait
 */
function recordFailedLogin(string $email, ?string $ip = null): void
{
    initSecurityTables();
    $ip = $ip ?? getClientIp();
    $email = strtolower(trim($email));

    try {
        $pdo = Database::getInstance();
        $stmt = $pdo->prepare("
            INSERT INTO login_attempts (ip_address, email, attempted_at)
            VALUES (:ip, :email, NOW())
        ");
        $stmt->execute([
            'ip' => $ip,
            'email' => $email
        ]);
    } catch (Throwable $e) {
        error_log('[TaskTrack Record Failed Login Error] ' . $e->getMessage());
    }
}

/**
 * Bersihkan riwayat kegagalan login setelah pengguna berhasil login (A07)
 */
function clearLoginAttempts(string $email, ?string $ip = null): void
{
    initSecurityTables();
    $ip = $ip ?? getClientIp();
    $email = strtolower(trim($email));

    try {
        $pdo = Database::getInstance();
        $stmt = $pdo->prepare("
            DELETE FROM login_attempts 
            WHERE ip_address = :ip OR (email != '' AND email = :email)
        ");
        $stmt->execute([
            'ip' => $ip,
            'email' => $email
        ]);
    } catch (Throwable $e) {
        error_log('[TaskTrack Clear Login Attempts Error] ' . $e->getMessage());
    }
}

/**
 * Serialisasi JSON yang kebal terhadap Stored XSS HTML Tag Breakout (A05:2025)
 * Mengubah karakter <, >, &, ', " menjadi unicode hex entities.
 *
 * @param mixed $data
 * @return string
 */
function secureJsonEncode($data): string
{
    return json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    ) ?: 'null';
}

/**
 * Terapkan HTTP Security Headers komprehensif pada level PHP (Defense in Depth)
 */
function applyAppSecurityHeaders(): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()");

    // Content-Security-Policy (CSP) - Izinkan origin lokal, Google Identity Services, dan Google Fonts
    $csp = "default-src 'self'; " .
           "script-src 'self' 'unsafe-inline' https://accounts.google.com https://apis.google.com; " .
           "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
           "font-src 'self' https://fonts.gstatic.com data:; " .
           "img-src 'self' data: https:; " .
           "connect-src 'self' https://accounts.google.com; " .
           "frame-src 'self' https://accounts.google.com; " .
           "object-src 'none'; " .
           "base-uri 'self';";

    header("Content-Security-Policy: $csp");
}

/**
 * Generate atau dapatkan CSRF Token sesi aktif (A01:2025 Broken Access Control / CSRF Protection)
 */
function generateCsrfToken(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verifikasi CSRF Token untuk request mutasi state (POST, PUT, PATCH, DELETE)
 * Memeriksa HTTP Header 'X-CSRF-Token' atau field 'csrf_token' dalam body.
 *
 * @param string|null $token
 * @return bool
 */
function verifyCsrfToken(?string $token = null): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (empty($sessionToken) || !is_string($sessionToken)) {
        return false;
    }

    if ($token === null) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? null);
        if ($token === null) {
            $raw = file_get_contents('php://input');
            if (!empty($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && isset($decoded['csrf_token'])) {
                    $token = $decoded['csrf_token'];
                }
            }
        }
    }

    if (empty($token) || !is_string($token)) {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

/**
 * Validasi URL aman di sisi server (A05:2025 Injection / A01:2025 SSRF)
 * Hanya mengizinkan skema http:// dan https://, menolak javascript:, data:, vbscript:, file:, serta metadata cloud.
 *
 * @param string|null $url
 * @return string|null Mengembalikan URL yang valid atau null jika berpotensi berbahaya
 */
function validateSafeUrl(?string $url): ?string
{
    if ($url === null) return null;
    $url = trim($url);
    if ($url === '') return '';

    // Cek filter URL standar PHP
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }

    // Ambil skema protokol
    $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? '');
    if (!in_array($scheme, ['http', 'https'], true)) {
        return null;
    }

    // Cegah karakter kontrol dan newline / CRLF injection
    if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
        return null;
    }

    // Cegah SSRF terhadap cloud metadata IP (AWS, GCP, DigitalOcean 169.254.169.254)
    $host = parse_url($url, PHP_URL_HOST);
    if ($host === '169.254.169.254' || $host === 'metadata.google.internal' || $host === 'instance-data') {
        return null;
    }

    return $url;
}

/**
 * Rate Limiter generik dalam sesi untuk mencegah abuse/flooding pada aksi sensitif (A07:2025 / A10:2025)
 *
 * @param string $actionKey Nama unik aksi (contoh: 'wa_test', 'wa_reminder')
 * @param int $maxAttempts Maksimum eksekusi yang diizinkan dalam rentang waktu
 * @param int $windowSeconds Rentang waktu dalam detik
 * @return bool True jika diizinkan, False jika terkena rate limit
 */
function checkActionRateLimit(string $actionKey, int $maxAttempts = 5, int $windowSeconds = 60): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $now = time();
    if (!isset($_SESSION['rate_limits'])) {
        $_SESSION['rate_limits'] = [];
    }

    if (!isset($_SESSION['rate_limits'][$actionKey])) {
        $_SESSION['rate_limits'][$actionKey] = [];
    }

    // Bersihkan riwayat yang berada di luar rentang jendela waktu
    $_SESSION['rate_limits'][$actionKey] = array_filter(
        $_SESSION['rate_limits'][$actionKey],
        function ($timestamp) use ($now, $windowSeconds) {
            return ($now - $timestamp) < $windowSeconds;
        }
    );

    if (count($_SESSION['rate_limits'][$actionKey]) >= $maxAttempts) {
        return false;
    }

    $_SESSION['rate_limits'][$actionKey][] = $now;
    return true;
}
