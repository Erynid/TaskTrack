<?php
/**
 * TaskTrack - Shared API Bootstrap
 * Menyatukan konfigurasi sesi (HttpOnly, SameSite, Secure), security headers, dan helper validasi metode HTTP.
 */

if (!is_writable(session_save_path())) {
    session_save_path(sys_get_temp_dir());
}
if (session_status() === PHP_SESSION_NONE) {
    @ini_set('session.gc_maxlifetime', '2592000');
    session_set_cookie_params([
        'lifetime' => 2592000,
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
}

if (!function_exists('parseApiInput')) {
    /**
     * Parse payload JSON atau form POST secara aman
     */
    function parseApiInput(): array
    {
        $rawInput = file_get_contents('php://input');
        if (!empty($rawInput)) {
            $parsed = json_decode($rawInput, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) {
                return $parsed;
            }
        }
        return !empty($_POST) ? $_POST : [];
    }
}

if (!function_exists('requirePostWithCsrf')) {
    /**
     * Pastikan endpoint mutasi hanya dapat diakses via POST + CSRF token valid (mencegah bypass via GET)
     */
    function requirePostWithCsrf(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo json_encode([
                'status' => 'error',
                'message' => 'Method Not Allowed. Aksi ini hanya diizinkan menggunakan metode POST.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!verifyCsrfToken()) {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'Validasi CSRF Token gagal. Silakan muat ulang halaman.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}
