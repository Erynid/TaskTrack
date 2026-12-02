<?php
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
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/config/security.php';
applyAppSecurityHeaders();

// Inisialisasi Token CSRF jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Jika sudah login, langsung alihkan ke dashboard utama
if (isset($_SESSION['user'])) {
    header("Location: dashboard");
    exit;
}

$app_name = "TaskTrack";
$active_tab = isset($_GET['tab']) && $_GET['tab'] === 'register' ? 'register' : 'login';
$error_message = '';
$success_message = '';
$redirect_user = null;

require_once __DIR__ . '/config/google.php';
$googleConfig = getGoogleConfig();
$googleClientId = $googleConfig['client_id'];

if (isset($_SESSION['auth_error'])) {
    $error_message = $_SESSION['auth_error'];
    unset($_SESSION['auth_error']);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $submitted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $submitted_token)) {
        $error_message = 'Validasi keamanan (CSRF Token) gagal atau sesi Anda telah kedaluwarsa. Silakan muat ulang halaman.';
        $active_tab = $_POST['action'] ?? 'login';
    } else {
        $action = $_POST['action'] ?? 'login';

        if ($action === 'login') {
            $email = trim($_POST['email'] ?? '');
            $password = trim($_POST['password'] ?? '');

            // A07:2025 - Periksa batas frekuensi percobaan login (Brute Force Protection)
            $rateLimit = checkLoginRateLimit($email);
            if ($rateLimit['limited']) {
                http_response_code(429);
                $error_message = "Terlalu banyak percobaan masuk yang gagal. Demi keamanan akun Anda, silakan coba lagi dalam {$rateLimit['retry_after_minutes']} menit.";
                $active_tab = 'login';
            } elseif (empty($email) || empty($password)) {
                $error_message = 'Email dan kata sandi wajib diisi.';
                $active_tab = 'login';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error_message = 'Format alamat email tidak valid.';
                $active_tab = 'login';
            } else {
                try {
                    require_once __DIR__ . '/config/database.php';
                    $pdo = Database::getInstance();
                    $chk = $pdo->prepare('SELECT id, username, email, password_hash, role, google_id, avatar_url, email_verified_at FROM users WHERE email = :email LIMIT 1');
                    $chk->execute(['email' => $email]);
                    $usr = $chk->fetch(PDO::FETCH_ASSOC);

                    if (!$usr) {
                        recordFailedLogin($email);
                        $error_message = 'Email atau kata sandi yang Anda masukkan salah.';
                        $active_tab = 'login';
                    } elseif (!password_verify($password, $usr['password_hash'] ?? '')) {
                        recordFailedLogin($email);
                        if (!empty($usr['google_id'])) {
                            $error_message = 'Kata sandi tidak cocok. Akun ini terdaftar via Google, silakan gunakan tombol "Masuk dengan Google".';
                        } else {
                            $error_message = 'Email atau kata sandi yang Anda masukkan salah.';
                        }
                        $active_tab = 'login';
                    } else {
                        // Bersihkan riwayat kegagalan setelah login berhasil
                        clearLoginAttempts($email);

                        // Rehash jika algoritma default PHP diperbarui
                        if (password_needs_rehash($usr['password_hash'], PASSWORD_DEFAULT)) {
                            $newHash = password_hash($password, PASSWORD_DEFAULT);
                            $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                            $upd->execute(['hash' => $newHash, 'id' => $usr['id']]);
                        }

                        // Cegah Session Fixation & Simpan State Sesi
                        session_regenerate_id(true);
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        $_SESSION['user_id'] = (int)$usr['id'];

                        $_SESSION['user'] = [
                            'id' => (int)$usr['id'],
                            'name' => $usr['username'] ?: 'Pengguna',
                            'email' => $usr['email'],
                            'avatar' => $usr['avatar_url'] ?? null
                        ];
                        $redirect_user = $_SESSION['user'];
                    }
                } catch (Throwable $e) {
                    error_log('[TaskTrack Login Error] ' . $e->getMessage());
                    $error_message = 'Terjadi kesalahan sistem saat memproses login. Silakan coba lagi.';
                    $active_tab = 'login';
                }
            }
        } elseif ($action === 'register') {
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $password_confirm = $_POST['password_confirm'] ?? '';

            if (empty($name) || empty($email) || empty($password)) {
                $error_message = 'Nama lengkap, email, dan kata sandi wajib diisi.';
                $active_tab = 'register';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error_message = 'Format alamat email tidak valid.';
                $active_tab = 'register';
            } elseif ($password !== $password_confirm) {
                $error_message = 'Konfirmasi kata sandi tidak cocok.';
                $active_tab = 'register';
            } elseif (strlen($password) < 8) {
                $error_message = 'Kata sandi minimal harus terdiri dari 8 karakter demi keamanan akun Anda.';
                $active_tab = 'register';
            } else {
                try {
                    require_once __DIR__ . '/config/database.php';
                    $pdo = Database::getInstance();

                    // Cek apakah email sudah terdaftar
                    $chk = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                    $chk->execute(['email' => $email]);
                    if ($chk->fetch()) {
                        $error_message = 'Email sudah terdaftar. Silakan gunakan email lain atau langsung masuk.';
                        $active_tab = 'register';
                    } else {
                        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $email)[0]));
                        if (empty($baseUsername)) $baseUsername = 'user';
                        $username = $baseUsername;

                        $chkU = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :un');
                        $chkU->execute(['un' => $username]);
                        if ($chkU->fetchColumn() > 0) {
                            $username = $baseUsername . '_' . substr(bin2hex(random_bytes(2)), 0, 4);
                        }

                        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                        $displayName = !empty($name) ? $name : $username;

                        $ins = $pdo->prepare('
                            INSERT INTO users (username, email, password_hash, role, email_verified_at, verification_token, verification_expires_at, created_at)
                            VALUES (:username, :email, :password_hash, :role, NOW(), NULL, NULL, NOW())
                        ');
                        $ins->execute([
                            'username' => $displayName,
                            'email' => $email,
                            'password_hash' => $hashedPassword,
                            'role' => 'mahasiswa'
                        ]);
                        $newUserId = (int)$pdo->lastInsertId();

                        // Langsung login otomatis ke sesi (tanpa verifikasi email)
                        session_regenerate_id(true);
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $_SESSION['user_id'] = $newUserId;
                        $_SESSION['user'] = [
                            'id' => $newUserId,
                            'name' => $displayName,
                            'email' => $email,
                            'avatar' => null
                        ];
                        $redirect_user = $_SESSION['user'];
                    }
                } catch (Throwable $e) {
                    error_log('[TaskTrack Register Error] ' . $e->getMessage());
                    $error_message = 'Terjadi kesalahan sistem saat mendaftarkan akun. Silakan coba lagi.';
                    $active_tab = 'register';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TaskTrack</title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <link rel="apple-touch-icon" href="favicon.svg">
    <meta name="description" content="Halaman autentikasi masuk dan registrasi akun mahasiswa TaskTrack.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= @filemtime(__DIR__ . '/css/style.css') ?: '1' ?>">
    <!-- Google Identity Services (GIS) Client Library -->
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <script>
        (function () {
            try {
                const saved = localStorage.getItem('tasktrack_theme');
                if (saved === 'light' || saved === 'ronova') {
                    document.documentElement.setAttribute('data-theme', saved);
                }
            } catch (e) { }
        })();
    </script>
    <?php if ($redirect_user): ?>
    <script>
        const authData = <?= secureJsonEncode($redirect_user) ?>;
        localStorage.setItem('tasktrack_agro_auth', JSON.stringify(authData));
        window.location.href = 'dashboard';
    </script>
    <?php endif; ?>
</head>

<body>
    <div class="auth-wrapper">
        <div class="auth-container">
            <div class="auth-brand-header">
                <a href="index" class="auth-brand-logo" aria-label="Kembali ke Beranda TaskTrack">
                    <div class="brand-icon" aria-hidden="true">
                        <img src="assets/images/logo-app.png" alt="TaskTrack" class="dock-brand-img" width="34" height="34">
                    </div>
                    <span><?= $app_name ?></span>
                </a>
                <div style="display: flex; align-items: center; justify-content: center; gap: 0.75rem; margin-top: 0.45rem;">
                    <a href="index" class="auth-back-link">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="19" y1="12" x2="5" y2="12"></line>
                            <polyline points="12 19 5 12 12 5"></polyline>
                        </svg>
                        <span>Kembali ke Landing Page</span>
                    </a>
                    <span style="color: var(--border-color);" aria-hidden="true">|</span>
                    <button type="button" id="btn-theme-toggle" class="dock-icon-btn" title="Ganti Tampilan (Dark / Light / Ronova)" aria-label="Ganti Tema" style="width: 28px; height: 28px;">
                        <svg class="icon-svg" id="theme-toggle-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="5"></circle>
                            <line x1="12" y1="1" x2="12" y2="3"></line>
                            <line x1="12" y1="21" x2="12" y2="23"></line>
                            <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
                            <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
                            <line x1="1" y1="12" x2="3" y2="12"></line>
                            <line x1="21" y1="12" x2="23" y2="12"></line>
                            <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
                            <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="auth-card">
                <div class="auth-tabs-nav" role="tablist">
                    <button type="button" class="auth-tab-btn <?= $active_tab === 'login' ? 'active' : '' ?>" id="btn-tab-login" role="tab" aria-selected="<?= $active_tab === 'login' ? 'true' : 'false' ?>">
                        Masuk
                    </button>
                    <button type="button" class="auth-tab-btn <?= $active_tab === 'register' ? 'active' : '' ?>" id="btn-tab-register" role="tab" aria-selected="<?= $active_tab === 'register' ? 'true' : 'false' ?>">
                        Daftar Akun
                    </button>
                </div>

                <?php if (!empty($error_message)): ?>
                <div class="auth-alert-box auth-alert-error" role="alert">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span><?= $error_message ?></span>
                </div>
                <?php endif; ?>

                <?php if (!empty($success_message)): ?>
                <div class="auth-alert-box auth-alert-success" role="status">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                    <span><?= $success_message ?></span>
                </div>
                <?php endif; ?>

                <?php if (isset($_GET['logged_out'])): ?>
                <div class="auth-alert-box auth-alert-success" role="status">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                    <span>Anda telah berhasil keluar dari akun.</span>
                </div>
                <?php endif; ?>

                <!-- Form Login -->
                <form id="form-login" action="login" method="POST" style="display: <?= $active_tab === 'login' ? 'block' : 'none' ?>;">
                    <input type="hidden" name="action" value="login">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="auth-form-field">
                        <label for="login-email" class="auth-label">Email</label>
                        <input type="email" id="login-email" name="email" class="auth-input" placeholder="contoh: nama@email.com" autocomplete="off" required autofocus>
                    </div>

                    <div class="auth-form-field">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.45rem;">
                            <label for="login-password" class="auth-label" style="margin-bottom: 0;">Kata Sandi</label>
                            <button type="button" onclick="alert('Silakan hubungi administrator jika Anda lupa kata sandi.')" style="background: none; border: none; padding: 0; font-size: 0.78rem; color: var(--accent-primary); cursor: pointer; text-decoration: none;">Lupa sandi?</button>
                        </div>
                        <div class="password-input-wrapper">
                            <input type="password" id="login-password" name="password" class="auth-input" placeholder="Masukkan kata sandi" required>
                            <button type="button" class="btn-toggle-password" data-target="login-password" title="Tampilkan kata sandi" aria-label="Tampilkan kata sandi">
                                <svg class="eye-icon eye-show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="eye-icon eye-hide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: none;">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="auth-btn-submit">Masuk ke Dashboard</button>

                    <div class="auth-divider" style="margin: 1.5rem 0;">
                        <span>atau masuk dengan</span>
                    </div>

                    <a href="auth/google.php" id="btn-google-login" class="btn-sso-google" style="width: 100%; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 0.65rem;">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#EA4335" d="M12 5c1.6 0 3 .6 4.1 1.7l3.1-3.1C17.3 1.8 14.8 1 12 1 7.5 1 3.7 3.6 1.9 7.3l3.7 2.9C6.5 7.4 9 5 12 5z" />
                            <path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.5c-.3 1.5-1.1 2.8-2.4 3.7l3.7 2.9c2.2-2 3.7-5 3.7-8.8z" />
                            <path fill="#FBBC05" d="M5.6 14.8c-.2-.7-.4-1.5-.4-2.3s.2-1.6.4-2.3L1.9 7.3C.7 9.7 0 12.3 0 15.2s.7 5.5 1.9 7.9l3.7-2.9z" />
                            <path fill="#34A853" d="M12 23.5c3.2 0 6-1.1 8-3l-3.7-2.9c-1.1.7-2.5 1.2-4.3 1.2-3 0-5.5-2-6.4-4.8L1.9 16.9C3.7 20.6 7.5 23.5 12 23.5z" />
                        </svg>
                        <span>Masuk dengan Google</span>
                    </a>
                </form>

                <!-- Form Register -->
                <form id="form-register" action="login?tab=register" method="POST" style="display: <?= $active_tab === 'register' ? 'block' : 'none' ?>;">
                    <input type="hidden" name="action" value="register">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="auth-form-field">
                        <label for="reg-name" class="auth-label">Nama Lengkap</label>
                        <input type="text" id="reg-name" name="name" class="auth-input" placeholder="Contoh: Alex Pratama" required>
                    </div>

                    <div class="auth-form-field">
                        <label for="reg-email" class="auth-label">Email</label>
                        <input type="email" id="reg-email" name="email" class="auth-input" placeholder="nama@email.com" autocomplete="off" required>
                    </div>

                    <div class="auth-form-field">
                        <label for="reg-password" class="auth-label">Kata Sandi Baru</label>
                        <div class="password-input-wrapper">
                            <input type="password" id="reg-password" name="password" class="auth-input" placeholder="Minimal 8 karakter" required minlength="8">
                            <button type="button" class="btn-toggle-password" data-target="reg-password" title="Tampilkan kata sandi" aria-label="Tampilkan kata sandi">
                                <svg class="eye-icon eye-show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="eye-icon eye-hide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: none;">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="auth-form-field">
                        <label for="reg-confirm" class="auth-label">Ulangi Kata Sandi</label>
                        <div class="password-input-wrapper">
                            <input type="password" id="reg-confirm" name="password_confirm" class="auth-input" placeholder="Ketik ulang kata sandi" required minlength="8">
                            <button type="button" class="btn-toggle-password" data-target="reg-confirm" title="Tampilkan kata sandi" aria-label="Tampilkan kata sandi">
                                <svg class="eye-icon eye-show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="eye-icon eye-hide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display: none;">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="auth-btn-submit">Daftar Akun Mahasiswa</button>

                    <div class="auth-divider" style="margin: 1.5rem 0;">
                        <span>atau daftar dengan</span>
                    </div>

                    <a href="auth/google.php" id="btn-google-register" class="btn-sso-google" style="width: 100%; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 0.65rem;">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#EA4335" d="M12 5c1.6 0 3 .6 4.1 1.7l3.1-3.1C17.3 1.8 14.8 1 12 1 7.5 1 3.7 3.6 1.9 7.3l3.7 2.9C6.5 7.4 9 5 12 5z" />
                            <path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.5c-.3 1.5-1.1 2.8-2.4 3.7l3.7 2.9c2.2-2 3.7-5 3.7-8.8z" />
                            <path fill="#FBBC05" d="M5.6 14.8c-.2-.7-.4-1.5-.4-2.3s.2-1.6.4-2.3L1.9 7.3C.7 9.7 0 12.3 0 15.2s.7 5.5 1.9 7.9l3.7-2.9z" />
                            <path fill="#34A853" d="M12 23.5c3.2 0 6-1.1 8-3l-3.7-2.9c-1.1.7-2.5 1.2-4.3 1.2-3 0-5.5-2-6.4-4.8L1.9 16.9C3.7 20.6 7.5 23.5 12 23.5z" />
                        </svg>
                        <span>Daftar dengan Google</span>
                    </a>
                </form>
            </div>
        </div>
    </div>

    <script>
        const btnTabLogin = document.getElementById('btn-tab-login');
        const btnTabRegister = document.getElementById('btn-tab-register');
        const formLogin = document.getElementById('form-login');
        const formRegister = document.getElementById('form-register');
        const btnGoogleLogin = document.getElementById('btn-google-login');

        btnTabLogin.addEventListener('click', () => {
            btnTabLogin.classList.add('active');
            btnTabRegister.classList.remove('active');
            formLogin.style.display = 'block';
            formRegister.style.display = 'none';
        });

        btnTabRegister.addEventListener('click', () => {
            btnTabRegister.classList.add('active');
            btnTabLogin.classList.remove('active');
            formRegister.style.display = 'block';
            formLogin.style.display = 'none';
        });

        // Toggle visibilitas kata sandi (Show/Hide Password)
        document.querySelectorAll('.btn-toggle-password').forEach(btn => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-target');
                const input = document.getElementById(targetId);
                if (!input) return;

                const isPassword = input.type === 'password';
                input.type = isPassword ? 'text' : 'password';

                const eyeShow = btn.querySelector('.eye-show');
                const eyeHide = btn.querySelector('.eye-hide');

                if (isPassword) {
                    if (eyeShow) eyeShow.style.display = 'none';
                    if (eyeHide) eyeHide.style.display = 'inline-block';
                    btn.setAttribute('aria-label', 'Sembunyikan kata sandi');
                    btn.setAttribute('title', 'Sembunyikan kata sandi');
                } else {
                    if (eyeShow) eyeShow.style.display = 'inline-block';
                    if (eyeHide) eyeHide.style.display = 'none';
                    btn.setAttribute('aria-label', 'Tampilkan kata sandi');
                    btn.setAttribute('title', 'Tampilkan kata sandi');
                }
            });
        });

        function handleGoogleCredentialResponse(response) {
            if (response && response.credential) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = 'auth/google-callback.php';
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'credential';
                input.value = response.credential;
                form.appendChild(input);
                document.body.appendChild(form);
                form.submit();
            }
        }

        window.addEventListener('load', () => {
            // Theme toggle listener (Dark / Light / Ronova)
            const THEMES = ['dark', 'light', 'ronova'];
            const themeBtn = document.getElementById('btn-theme-toggle');
            if (themeBtn) {
                themeBtn.addEventListener('click', () => {
                    const html = document.documentElement;
                    const current = html.getAttribute('data-theme') || 'dark';
                    const currentIndex = THEMES.indexOf(current);
                    const next = THEMES[(currentIndex + 1) % THEMES.length];
                    html.setAttribute('data-theme', next);
                    localStorage.setItem('tasktrack_theme', next);
                });
            }

            // Catatan: Google One Tap otomatis (prompt) dinonaktifkan agar tidak muncul
            // kotak popup melayang di sudut layar. Pengguna menggunakan tombol resmi "Masuk dengan Google".
            const googleClientId = <?= secureJsonEncode($googleClientId) ?>;
            if (googleClientId && window.google && window.google.accounts && window.google.accounts.id) {
                try {
                    google.accounts.id.initialize({
                        client_id: googleClientId,
                        callback: handleGoogleCredentialResponse,
                        auto_select: false,
                        cancel_on_tap_outside: true
                    });
                } catch (e) {
                    console.warn('Google Identity Services notice:', e);
                }
            }
        });
    </script>
</body>

</html>
