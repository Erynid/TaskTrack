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
generateCsrfToken();

// Route Guard: Wajib login untuk mengakses dashboard (Fail-Closed)
if (!isset($_SESSION['user'])) {
    header("Location: login");
    exit;
}

$logged_user = $_SESSION['user'];
$user_id = (int) ($logged_user['id'] ?? ($_SESSION['user_id'] ?? 0));
$user_name = htmlspecialchars($logged_user['name'] ?? 'Mahasiswa');
$user_email = htmlspecialchars($logged_user['email'] ?? '');
$user_avatar = $logged_user['avatar'] ?? ($logged_user['avatar_url'] ?? null);
// Ambil avatar atau ID dari database jika belum lengkap di sesi
if (empty($user_avatar) || $user_id <= 0) {
    try {
        require_once __DIR__ . '/config/database.php';
        $db = Database::getInstance();
        $raw_email = trim($logged_user['email'] ?? '');
        $st = $db->prepare('SELECT id, avatar_url, username FROM users WHERE (email != "" AND email = :email) OR id = :id LIMIT 1');
        $st->execute([
            'email' => $raw_email,
            'id' => $user_id
        ]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if ($user_id <= 0 && !empty($row['id'])) {
                $user_id = (int)$row['id'];
                $_SESSION['user_id'] = $user_id;
                $_SESSION['user']['id'] = $user_id;
            }
            if (empty($user_avatar) && !empty($row['avatar_url'])) {
                $user_avatar = $row['avatar_url'];
                $_SESSION['user']['avatar'] = $user_avatar;
            }
        }
    } catch (Throwable $e) {
        // Fallback gracefully
    }
}

$words = explode(' ', trim($logged_user['name'] ?? 'Mahasiswa'));
$initials = strtoupper(substr($words[0], 0, 1) . (isset($words[1]) ? substr($words[1], 0, 1) : ''));

require_once __DIR__ . '/components/task-card.php';
require_once __DIR__ . '/components/stat-card.php';

$app_name = "TaskTrack";
$current_year = date("Y");

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/openwa.php';
require_once __DIR__ . '/config/telegram.php';
require_once __DIR__ . '/models/TaskModel.php';

$is_wa_allowed = isWhatsAppAllowedForUser($user_id);
$telegram_config = getTelegramConfig();

$user_tasks = [];
$counts = ['todo' => 0, 'inprogress' => 0, 'done' => 0, 'overdue' => 0];

try {
    $taskModel = new TaskModel();
    $rawDbTasks = $taskModel->getTasksByUserId($user_id);
    foreach ($rawDbTasks as $t) {
        $st = $t['status'];
        if ($st === 'in_progress') $st = 'inprogress';

        $rawDue = $t['due_date'] ?? '';
        if (!$rawDue) {
            $deadlineStr = '';
        } elseif (strlen($rawDue) === 10 || substr($rawDue, 11, 8) === '00:00:00') {
            $deadlineStr = substr($rawDue, 0, 10) . 'T23:59';
        } else {
            $deadlineStr = str_replace(' ', 'T', substr($rawDue, 0, 16));
        }
        $isOverdue = false;
        if (!empty($deadlineStr) && $st !== 'done') {
            $diff = strtotime($deadlineStr) - time();
            if ($diff <= 0 || $diff < 86400) {
                $isOverdue = true;
            }
        }

        $formatted = [
            'id' => (string)$t['id'],
            'title' => $t['title'],
            'course' => $t['category_name'] ?: 'Umum',
            'category_id' => $t['category_id'] ?? null,
            'category_color' => $t['color_code'] ?? null,
            'deadline' => $deadlineStr,
            'status' => $st,
            'priority' => strtolower($t['priority'] ?: 'medium'),
            'lms_url' => $t['lms_url'] ?: '',
            'lms_label' => $t['lms_label'] ?: '',
            'instructions' => $t['description'] ?: '',
            'is_overdue' => $isOverdue
        ];
        $user_tasks[] = $formatted;

        if ($isOverdue && $st !== 'done') {
            $counts['overdue']++;
        } elseif (isset($counts[$st])) {
            $counts[$st]++;
        }
    }
} catch (Throwable $e) {
    $user_tasks = [];
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
    <title>TaskTrack</title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <link rel="apple-touch-icon" href="favicon.svg">
    <meta name="description"
        content="Workspace studio visual pelacak tugas perkuliahan mahasiswa berstandar Apple HIG dan WCAG AA.">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="theme-color" content="#0a0c10">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= @filemtime(__DIR__ . '/css/style.css') ?: '1' ?>">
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
</head>

<body class="studio-body">
    <a href="#main-content" class="skip-link">Loncat ke konten utama</a>
    <div id="a11y-announcer" class="sr-only" aria-live="polite" aria-atomic="true"></div>

    <!-- APPLE WORKSPACE SHELL -->
    <div class="apple-studio-shell">

        <!-- Sidebar navigation rail -->
        <aside class="studio-sidebar" id="studio-sidebar" role="navigation" aria-label="Navigasi Ruang Kerja Studio">
            <!-- Sidebar Header & Brand -->
            <div class="sidebar-header">
                <a href="dashboard" class="sidebar-brand-link" aria-label="TaskTrack Beranda Studio">
                    <div class="dock-brand-icon" aria-hidden="true">
                        <img src="assets/images/logo-app.png" alt="TaskTrack" class="dock-brand-img" width="34" height="34">
                    </div>
                    <div class="sidebar-brand-meta">
                        <span class="sidebar-brand-name"><?= $app_name ?></span>
                        <span class="sidebar-brand-edition">Studio Mahasiswa</span>
                    </div>
                </a>
            </div>

            <!-- Primary Action in Sidebar: + Tambah Tugas Baru -->
            <div class="sidebar-action-wrap">
                <button type="button" class="btn-apple-sidebar-action nav-tab-btn nav-form-cta" id="nav-btn-open-form"
                    aria-haspopup="dialog" aria-expanded="false" title="Tambah Tugas Baru (Alt + N)">
                    <span class="action-icon-pill">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                    </span>
                    <span class="action-label-text">Tugas Baru</span>
                    <kbd class="sidebar-action-kbd" hidden style="display: none;">⌘N</kbd>
                </button>
            </div>

            <!-- Workspace Views Group -->
            <div class="sidebar-nav-section">
                <span class="sidebar-section-title">Ruang Kerja</span>
                <ul class="sidebar-nav-list" role="tablist">
                    <li>
                        <button type="button" class="sidebar-nav-btn nav-tab-btn active" data-target="view-dashboard"
                            role="tab" aria-selected="true">
                            <svg class="nav-icon" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2">
                                <rect x="3" y="3" width="7" height="7" rx="1.5"></rect>
                                <rect x="14" y="3" width="7" height="7" rx="1.5"></rect>
                                <rect x="14" y="14" width="7" height="7" rx="1.5"></rect>
                                <rect x="3" y="14" width="7" height="7" rx="1.5"></rect>
                            </svg>
                            <span>Dashboard</span>
                            <span class="sidebar-kbd-hint" hidden style="display: none;">⌘1</span>
                        </button>
                    </li>
                    <li>
                        <button type="button" class="sidebar-nav-btn nav-tab-btn" data-target="view-tasks" role="tab"
                            aria-selected="false">
                            <svg class="nav-icon" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2">
                                <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                                <line x1="9" y1="3" x2="9" y2="21"></line>
                                <line x1="15" y1="3" x2="15" y2="21"></line>
                            </svg>
                            <span>Papan Tugas</span>
                            <span class="sidebar-kbd-hint" hidden style="display: none;">⌘2</span>
                        </button>
                    </li>
                    <li>
                        <button type="button" class="sidebar-nav-btn nav-tab-btn" data-target="view-calendar" role="tab"
                            aria-selected="false">
                            <svg class="nav-icon" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                            <span>Kalender</span>
                            <span class="sidebar-kbd-hint" hidden style="display: none;">⌘3</span>
                        </button>
                    </li>
                </ul>
            </div>

            <!-- Campus Portal Shortcuts (Customizable per user, default empty) -->
            <div class="sidebar-nav-section" id="sidebar-portal-section">
                <div class="sidebar-section-header">
                    <span class="sidebar-section-title">Portal Perkuliahan</span>
                    <button type="button" class="btn-add-portal-trigger" id="btn-add-portal-trigger"
                        title="Tambah Tautan Portal Baru" aria-label="Tambah portal perkuliahan">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                    </button>
                </div>
                <ul class="sidebar-nav-list" id="sidebar-portal-list">
                    <!-- Dinamis: Terisi sesuai link kustom pengguna (default kosong) -->
                </ul>
                <div id="portal-empty-notice" class="sidebar-portal-empty" style="display: none;">
                    <span class="empty-portal-text">Belum ada link portal.</span>
                    <button type="button" class="btn-portal-quick-add" id="btn-portal-quick-add">+ Tambah Link</button>
                </div>
            </div>

            <!-- Sidebar Bottom: User Profile & Offline Status -->
            <div class="sidebar-footer">
                <button type="button" class="sidebar-user-tile" id="btn-open-profile"
                    title="Buka Pengaturan Akun: <?= $user_name ?>">
                    <div class="sidebar-avatar"><?php if (!empty($user_avatar)): ?><img
                                src="<?= htmlspecialchars($user_avatar) ?>" alt="<?= $user_name ?>"
                                referrerpolicy="no-referrer" loading="eager" onerror="this.remove();"
                                style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; border-radius: 50%; z-index: 1;"><?php endif; ?><span><?= $initials ?></span>
                    </div>
                    <div class="sidebar-user-info">
                        <strong class="sidebar-user-name"><?= $user_name ?></strong>
                        <span style="font-size: 0.75rem; color: var(--text-muted);"><?= $user_email ?></span>
                    </div>
                </button>

                <div class="sidebar-bottom-controls">
                    <span id="footer-notif-status" class="system-status-chip">
                        <span class="status-orb" aria-hidden="true"></span>
                        <span>Lokal &bull; Siap</span>
                    </span>
                    <a href="index" class="sidebar-home-icon-btn" title="Kembali ke Landing Page">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2">
                            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                            <polyline points="9 22 9 12 15 12 15 22"></polyline>
                        </svg>
                    </a>
                </div>
            </div>
        </aside>

        <!-- Main workspace canvas -->
        <div class="studio-main-wrapper">

            <!-- Top Unified Command Bar (Frosted Glass Header) -->
            <header class="studio-topbar" role="banner">
                <div class="topbar-left-zone">
                    <!-- Mobile Hamburger Toggle -->
                    <button type="button" id="btn-toggle-sidebar" class="sidebar-mobile-toggle"
                        aria-label="Buka/Tutup Menu Samping">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2">
                            <line x1="3" y1="12" x2="21" y2="12"></line>
                            <line x1="3" y1="6" x2="21" y2="6"></line>
                            <line x1="3" y1="18" x2="21" y2="18"></line>
                        </svg>
                    </button>

                    <div class="topbar-breadcrumb">
                        <span class="crumb-root">TaskTrack</span>
                        <span class="crumb-slash">/</span>
                        <span class="crumb-current" id="topbar-active-view-label">Dashboard</span>
                    </div>
                </div>

                <!-- Spotlight Search Input -->
                <div class="topbar-search-zone">
                    <div class="spotlight-search-field">
                        <span class="spotlight-search-icon" aria-hidden="true">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                        <input type="search" id="search-task-input"
                            placeholder="Cari tugas kuliah, mata kuliah, atau tag..." aria-label="Cari tugas kuliah"
                            autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
                        <kbd class="spotlight-shortcut-badge" hidden style="display: none;">⌘K</kbd>
                    </div>
                </div>

                <!-- Topbar Control Cluster -->
                <div class="topbar-right-controls">
                    <!-- Quick Summary Button -->
                    <button type="button" id="btn-quick-summary" class="topbar-icon-action"
                        title="Buka Ringkasan &amp; Analitik (Alt + S)" aria-label="Buka Ringkasan">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2">
                            <line x1="18" y1="20" x2="18" y2="10"></line>
                            <line x1="12" y1="20" x2="12" y2="4"></line>
                            <line x1="6" y1="20" x2="6" y2="14"></line>
                        </svg>
                        <span class="btn-text-responsive">Ringkasan</span>
                    </button>

                    <!-- Theme Toggle -->
                    <button type="button" id="btn-theme-toggle" class="topbar-icon-action"
                        title="Ganti Tampilan (Dark / Light / Ronova)" aria-label="Ganti Tema">
                        <svg class="icon-svg" id="theme-toggle-icon" width="15" height="15" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2">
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

                    <!-- Settings Trigger -->
                    <button type="button" id="btn-open-settings" class="topbar-icon-action"
                        title="Pengaturan &amp; Notifikasi" aria-label="Pengaturan">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2">
                            <circle cx="12" cy="12" r="3"></circle>
                            <path
                                d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z">
                            </path>
                        </svg>
                        <span id="notif-badge" class="badge-dot" title="Notifikasi Aktif"></span>
                    </button>
                </div>
            </header>

            <!-- Main Studio Content Viewport -->
            <main id="main-content" class="studio-viewport" tabindex="-1">

                <!-- Dashboard view -->
                <section id="view-dashboard" class="app-view-section active-view" aria-labelledby="heading-dashboard">

                    <div class="academic-hero-hud">
                        <div class="hud-editorial">
                            <div class="hud-semester-badge">
                                <span>Semester Genap 2026/2027</span>
                                <span class="badge-sep">&bull;</span>
                                <span class="badge-sub">Status: Aktif</span>
                            </div>
                            <h1 class="hud-title" id="heading-dashboard">Selamat datang, <?= $user_name ?></h1>
                            <p class="hud-desc">Seluruh catatan tugas dan alur tenggat perkuliahan Anda siap ditinjau
                                secara terstruktur.</p>
                        </div>
                        <div class="hud-action-cluster">
                            <button type="button" class="btn-apple-prominent" id="btn-new-task-trigger">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2.5">
                                    <line x1="12" y1="5" x2="12" y2="19"></line>
                                    <line x1="5" y1="12" x2="19" y2="12"></line>
                                </svg>
                                <span>Tugas Baru</span>
                            </button>
                        </div>
                    </div>

                    <!-- 2. Bento Metrics HUD (Apple HIG Translucent Glass Cards) -->
                    <div class="bento-metrics-row" role="region" aria-label="Ringkasan Statistik">
                        <?php
                        renderStatCard([
                            'id' => 'stat-total-tasks',
                            'label' => 'Total Tugas',
                            'value' => '5',
                            'desc' => 'Tersimpan di ruang kerja',
                            'icon_svg' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>',
                            'color' => '#f8fafc'
                        ]);
                        renderStatCard([
                            'id' => 'stat-planned-tasks',
                            'label' => 'Rencana',
                            'value' => '2',
                            'desc' => 'Menunggu dikerjakan',
                            'icon_svg' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect></svg>',
                            'color' => '#38bdf8'
                        ]);
                        renderStatCard([
                            'id' => 'stat-progress-tasks',
                            'label' => 'Sedang Jalan',
                            'value' => '1',
                            'desc' => 'Aktif dikerjakan',
                            'icon_svg' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>',
                            'color' => '#f59e0b'
                        ]);
                        renderStatCard([
                            'id' => 'stat-overdue-tasks',
                            'label' => 'Mendekati Tenggat',
                            'value' => '1',
                            'desc' => 'Batas waktu < 24 jam',
                            'icon_svg' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>',
                            'color' => '#f43f5e'
                        ]);
                        ?>
                    </div>

                    <!-- 3. Studio Panels: Urgent Feed & Notification Control -->
                    <div class="dashboard-studio-panels">
                        <!-- Urgent Tasks Card -->
                        <div class="studio-card-panel">
                            <div class="panel-header-row">
                                <div class="panel-title-cluster">
                                    <span class="panel-icon-capsule rose-tint" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2">
                                            <circle cx="12" cy="12" r="10"></circle>
                                            <polyline points="12 6 12 12 16 14"></polyline>
                                        </svg>
                                    </span>
                                    <div>
                                        <h2 class="panel-main-title">Tugas Paling Mendesak (&lt; 24 Jam)</h2>
                                        <span class="panel-sub-desc">Kumpulkan sebelum portal e-learning kampus
                                            ditutup</span>
                                    </div>
                                </div>
                            </div>
                            <div id="urgent-tasks-list" class="urgent-task-feed"></div>
                        </div>

                        <!-- Push Notification Status Card -->
                        <div class="studio-card-panel">
                            <div class="panel-header-row">
                                <div class="panel-title-cluster">
                                    <span class="panel-icon-capsule blue-tint" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2">
                                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                                        </svg>
                                    </span>
                                    <div>
                                        <h2 class="panel-main-title">Pengingat &amp; Notifikasi Browser</h2>
                                        <span class="panel-sub-desc">Peringatan otomatis H-1 dan H-3 jam sebelum
                                            deadline</span>
                                    </div>
                                </div>
                            </div>
                            <div class="panel-body-content">
                                <p class="panel-text">
                                    Web Push Notification memberikan peringatan pop-up langsung pada peramban saat batas
                                    waktu penyerahan tugas mendekati masa kritis.
                                </p>
                                <button type="button" id="btn-dashboard-enable-notif"
                                    class="btn-apple-translucent-full">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2">
                                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                                    </svg>
                                    <span>Aktifkan Pengingat Browser</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Tasks Kanban view -->
                <section id="view-tasks" class="app-view-section" aria-labelledby="page-title">

                    <!-- Sub-header & Filter Toolbar (Redesigned) -->
                    <div class="tasks-command-toolbar">
                        <div class="toolbar-left-cluster">
                            <h1 id="page-title" class="tasks-page-title">Papan Alur Tugas</h1>

                            <!-- Filter Popover Component -->
                            <div class="filter-dropdown-wrapper">
                                <button type="button" id="btn-filter-toggle" class="btn-apple-control"
                                    aria-expanded="false" aria-haspopup="true" aria-label="Filter tugas kuliah">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2">
                                        <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
                                    </svg>
                                    <span id="filter-current-label">Filter Mata Kuliah</span>
                                </button>
                                <div id="filter-popover" class="filter-menu-popover" role="dialog"
                                    aria-label="Menu Filter Mata Kuliah">
                                    <label for="filter-course-select" class="filter-label">Mata Kuliah /
                                        Kategori:</label>
                                    <select id="filter-course-select" class="select-apple">
                                        <option value="all">Semua Kategori</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Sort Select -->
                            <div class="sort-dropdown-wrapper">
                                <label for="sort-task-select" class="sr-only">Urutkan Berdasarkan</label>
                                <div class="select-wrapper">
                                    <select id="sort-task-select" class="select-apple select-sort"
                                        aria-label="Urutkan tugas perkuliahan">
                                        <option value="deadline-asc">Tenggat Terdekat</option>
                                        <option value="deadline-desc">Tenggat Terjauh</option>
                                        <option value="priority-desc">Prioritas Tertinggi</option>
                                        <option value="priority-asc">Prioritas Terendah</option>
                                        <option value="title-asc">Judul (A-Z)</option>
                                        <option value="title-desc">Judul (Z-A)</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="toolbar-right-cluster">
                            <!-- Kanban / List Segmented Switcher -->
                            <div class="apple-segmented-control" role="tablist" aria-label="Pilih Mode Tampilan">
                                <button type="button" id="tab-view-kanban" class="seg-btn active" role="tab"
                                    aria-selected="true" aria-controls="kanban-view-container">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2">
                                        <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                                        <line x1="9" y1="3" x2="9" y2="21"></line>
                                        <line x1="15" y1="3" x2="15" y2="21"></line>
                                    </svg>
                                    <span>Kanban</span>
                                </button>
                                <button type="button" id="tab-view-list" class="seg-btn" role="tab"
                                    aria-selected="false" aria-controls="list-view-container">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2">
                                        <line x1="8" y1="6" x2="21" y2="6"></line>
                                        <line x1="8" y1="12" x2="21" y2="12"></line>
                                        <line x1="8" y1="18" x2="21" y2="18"></line>
                                        <line x1="3" y1="6" x2="3.01" y2="6"></line>
                                        <line x1="3" y1="12" x2="3.01" y2="12"></line>
                                        <line x1="3" y1="18" x2="3.01" y2="18"></line>
                                    </svg>
                                    <span>Daftar</span>
                                </button>
                            </div>

                            <!-- Density Segmented Switcher -->
                            <div class="apple-segmented-control density-switcher" role="group"
                                aria-label="Pilih Kerapatan Tampilan">
                                <button type="button" id="btn-density-comfortable" class="seg-btn active"
                                    title="Kerapatan Lega" aria-pressed="true">Lega</button>
                                <button type="button" id="btn-density-compact" class="seg-btn" title="Kerapatan Padat"
                                    aria-pressed="false">Padat</button>
                            </div>
                        </div>
                    </div>

                    <!-- Apple Kanban Board Grid (4 Columns) -->
                    <div id="kanban-view-container">
                        <section class="apple-kanban-board" aria-label="Papan Alur Tugas Kanban">
                            <!-- Column 1: Planned -->
                            <div class="kanban-column" aria-labelledby="col-planned" data-status="todo">

                                <!-- Ronova Chibi Border Peeker -->
                                <button type="button" class="ronova-chibi-peeker" id="ronova-chibi-peeker"
                                    aria-label="Ronova Chibi" title="Klik Ronova Chibi!">
                                    <div class="ronova-chibi-bubble" id="ronova-chibi-bubble">
                                        <span>Semangat nugasnya! ✦</span>
                                    </div>
                                    <img src="assets/images/ronova-chibi-peeker.png?v=<?= @filemtime(__DIR__ . '/assets/images/ronova-chibi-peeker.png') ?: '1' ?>"
                                        alt="Ronova Chibi Peeker" class="ronova-chibi-img" width="68" height="68" loading="lazy" decoding="async">
                                </button>

                                <div class="kanban-column-header">
                                    <div class="col-header-left">
                                        <span class="col-status-dot dot-blue" aria-hidden="true"></span>
                                        <span class="col-title" id="col-planned">Rencana</span>
                                    </div>
                                    <span class="col-counter" id="count-todo"><?= (int)($counts['todo'] ?? 0) ?></span>
                                </div>
                                <div class="column-dropzone" id="dropzone-todo" role="list"
                                    aria-label="Daftar tugas direncanakan">
                                    <?php
                                    foreach ($user_tasks as $task) {
                                        if ($task['status'] === 'todo' && empty($task['is_overdue'])) {
                                            renderTaskCard($task);
                                        }
                                    }
                                    ?>
                                </div>
                            </div>

                            <!-- Column 2: In Progress -->
                            <div class="kanban-column" aria-labelledby="col-progress" data-status="inprogress">
                                <div class="kanban-column-header">
                                    <div class="col-header-left">
                                        <span class="col-status-dot dot-amber" aria-hidden="true"></span>
                                        <span class="col-title" id="col-progress">Sedang Jalan</span>
                                    </div>
                                    <span class="col-counter" id="count-inprogress"><?= (int)($counts['inprogress'] ?? 0) ?></span>
                                </div>
                                <div class="column-dropzone" id="dropzone-inprogress" role="list"
                                    aria-label="Daftar tugas sedang dikerjakan">
                                    <?php
                                    foreach ($user_tasks as $task) {
                                        if ($task['status'] === 'inprogress' && empty($task['is_overdue'])) {
                                            renderTaskCard($task);
                                        }
                                    }
                                    ?>
                                </div>
                            </div>

                            <!-- Column 3: Completed -->
                            <div class="kanban-column" aria-labelledby="col-completed" data-status="done">
                                <div class="kanban-column-header">
                                    <div class="col-header-left">
                                        <span class="col-status-dot dot-green" aria-hidden="true"></span>
                                        <span class="col-title" id="col-completed">Selesai</span>
                                    </div>
                                    <span class="col-counter" id="count-done"><?= (int)($counts['done'] ?? 0) ?></span>
                                </div>
                                <div class="column-dropzone" id="dropzone-done" role="list"
                                    aria-label="Daftar tugas selesai">
                                    <?php
                                    foreach ($user_tasks as $task) {
                                        if ($task['status'] === 'done') {
                                            renderTaskCard($task);
                                        }
                                    }
                                    ?>
                                </div>
                            </div>

                            <!-- Column 4: Overdue -->
                            <div class="kanban-column" aria-labelledby="col-overdue" data-status="overdue">
                                <div class="kanban-column-header">
                                    <div class="col-header-left">
                                        <span class="col-status-dot dot-rose" aria-hidden="true"></span>
                                        <span class="col-title" id="col-overdue">Mendekati Tenggat</span>
                                    </div>
                                    <span class="col-counter counter-urgent" id="count-overdue"><?= (int)($counts['overdue'] ?? 0) ?></span>
                                </div>
                                <div class="column-dropzone" id="dropzone-overdue" role="list"
                                    aria-label="Daftar tugas mendesak atau terlewat">
                                    <?php
                                    foreach ($user_tasks as $task) {
                                        if (!empty($task['is_overdue']) && $task['status'] !== 'done') {
                                            renderTaskCard($task);
                                        }
                                    }
                                    ?>
                                </div>
                            </div>
                        </section>

                        <!-- Ronova Theme Corner Display (Active only in Ronova Theme) -->
                        <div class="ronova-grid-corner" id="ronova-corner-widget" aria-label="Karakter Tema Ronova">
                            <div class="ronova-corner-inner">
                                <div class="ronova-face-frame">
                                    <img src="assets/images/ronova-face.jpg?v=<?= @filemtime(__DIR__ . '/assets/images/ronova-face.jpg') ?: '1' ?>"
                                        alt="Ronova (Genshin Impact)" class="ronova-face-img" width="140" height="130" loading="lazy">
                                    <div class="ronova-face-vignette"></div>
                                    <div class="ronova-face-shimmer"></div>
                                </div>
                                <div class="ronova-corner-badge">
                                    <span class="ronova-badge-icon" aria-hidden="true">✦</span>
                                    <div class="ronova-badge-text">
                                        <span class="ronova-badge-title">Ronova</span>
                                        <span class="ronova-badge-sub">Shade of Death</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Apple List View Table -->
                    <div id="list-view-container" style="display: none;" aria-label="Tampilan Daftar Tugas">
                        <div class="apple-task-table">
                            <div class="task-table-header">
                                <span>Judul Tugas</span>
                                <span>Mata Kuliah</span>
                                <span>Tenggat Waktu</span>
                                <span>Prioritas</span>
                                <span>Portal LMS</span>
                                <span style="text-align: right;">Aksi</span>
                            </div>
                            <div id="list-view-rows"></div>
                        </div>
                    </div>
                </section>

                <!-- Calendar view -->
                <section id="view-calendar" class="app-view-section" aria-labelledby="heading-calendar">
                    <div class="calendar-studio-card">
                        <div class="calendar-header-toolbar">
                            <div class="cal-title-group">
                                <span class="cal-eyebrow">Kalender Akademik</span>
                                <h1 id="heading-calendar" class="sr-only">Calendar</h1>
                                <h2 id="calendar-month-year" class="cal-month-heading"><?= date('F Y') ?></h2>
                            </div>
                            <div class="calendar-controls-cluster">
                                <div class="cal-view-switcher" role="tablist" aria-label="Tampilan Kalender">
                                    <button type="button" class="cal-view-btn active" data-cal-view="month" role="tab" aria-selected="true">Bulan</button>
                                    <button type="button" class="cal-view-btn" data-cal-view="week" role="tab" aria-selected="false">Minggu</button>
                                    <button type="button" class="cal-view-btn" data-cal-view="agenda" role="tab" aria-selected="false">Agenda</button>
                                </div>
                                <div class="calendar-nav-buttons">
                                    <button type="button" class="btn-apple-control" id="btn-prev-month"
                                        aria-label="Periode sebelumnya">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2.5">
                                            <polyline points="15 18 9 12 15 6"></polyline>
                                        </svg>
                                    </button>
                                    <button type="button" class="btn-apple-control" id="btn-today-month">Hari Ini</button>
                                    <button type="button" class="btn-apple-control" id="btn-next-month"
                                        aria-label="Periode berikutnya">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2.5">
                                            <polyline points="9 18 15 12 9 6"></polyline>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="calendar-table-grid" id="calendar-grid-cells"></div>
                    </div>
                </section>

            </main>
        </div>
    </div>

    <!-- Modal 1: Form tugas -->
    <dialog id="task-modal" class="app-dialog task-dialog" aria-labelledby="form-title" aria-modal="true">
        <div class="dialog-content task-dialog-content">
            <div class="dialog-header">
                <div>
                    <h2 id="form-title" class="dialog-title">Tambah Tugas Kuliah Baru</h2>
                    <p class="form-subtitle">Masukkan rincian penugasan serta tautan e-learning untuk akses langsung
                        pengumpulan.</p>
                </div>
                <button type="button" id="btn-close-task-modal" class="btn-close-dialog"
                    aria-label="Tutup dialog tugas">
                    <svg class="icon-svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>

            <form id="task-form" action="javascript:void(0);" novalidate autocomplete="off">
                <input type="hidden" id="task-id" name="task_id" value="">

                <div id="form-error-summary" class="form-error-summary" role="alert" aria-live="assertive" tabindex="-1"
                    hidden>
                    <div class="error-summary-header">
                        <svg class="icon-svg error-summary-icon" width="16" height="16" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="8" x2="12" y2="12"></line>
                            <line x1="12" y1="16" x2="12.01" y2="16"></line>
                        </svg>
                        <strong id="error-summary-title">Terdapat beberapa kesalahan pengisian formulir:</strong>
                    </div>
                    <ul id="error-summary-list" class="error-summary-list"></ul>
                </div>

                <fieldset class="form-fieldset">
                    <legend class="form-legend">Informasi Pokok Tugas</legend>
                    <div class="form-row">
                        <div class="form-field">
                            <div class="form-label-row">
                                <label for="input-judul" id="label-judul">
                                    Judul Tugas <span class="required-mark" aria-hidden="true">*</span>
                                    <span class="sr-only">(Wajib diisi)</span>
                                </label>
                            </div>
                            <input type="text" id="input-judul" name="judul" required aria-required="true"
                                aria-invalid="false" aria-describedby="error-judul"
                                placeholder="Contoh: Implementasi Normalisasi Database" maxlength="100"
                                autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
                            <div id="error-judul" class="field-error-msg" role="alert" aria-live="polite"></div>
                        </div>

                        <div class="form-field">
                            <div class="form-label-row">
                                <label for="input-matkul" id="label-matkul">
                                    Mata Kuliah <span class="required-mark" aria-hidden="true">*</span>
                                    <span class="sr-only">(Wajib diisi)</span>
                                </label>
                            </div>
                            <input type="text" id="input-matkul" name="matkul" list="course-suggestions" required
                                aria-required="true" aria-invalid="false" aria-describedby="error-matkul"
                                placeholder="Contoh: Pemrograman Web Dasar" maxlength="60" autocomplete="off"
                                autocorrect="off" autocapitalize="off" spellcheck="false">
                            <datalist id="course-suggestions">
                                <option value="Pemrograman Web Dasar">
                                <option value="Sistem Basis Data">
                                <option value="Jaringan Komputer Lanjut">
                                <option value="Struktur Data & Algoritma">
                                <option value="Pemrograman Berorientasi Objek">
                            </datalist>
                            <div id="error-matkul" class="field-error-msg" role="alert" aria-live="polite"></div>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="form-fieldset">
                    <legend class="form-legend">Jadwal &amp; Prioritas</legend>
                    <div class="form-row">
                        <div class="form-field" style="flex: 1.4;">
                            <div class="form-label-row">
                                <label for="input-deadline" id="label-deadline">
                                    Tenggat Waktu <span class="required-mark" aria-hidden="true">*</span>
                                    <span class="sr-only">(Wajib diisi)</span>
                                </label>
                                <span id="hint-deadline" class="field-hint">Waktu pengumpulan</span>
                            </div>
                            <input type="datetime-local" id="input-deadline" name="deadline" required
                                aria-required="true" aria-invalid="false"
                                aria-describedby="hint-deadline error-deadline" autocomplete="off">
                            <div class="deadline-preset-pills" role="group" aria-label="Pintasan cepat tenggat waktu">
                                <span class="preset-label">Pintasan:</span>
                                <button type="button" class="btn-preset-pill" data-days="1"
                                    title="Set tenggat 1 hari ke depan">+1 Hari</button>
                                <button type="button" class="btn-preset-pill" data-days="3"
                                    title="Set tenggat 3 hari ke depan">+3 Hari</button>
                                <button type="button" class="btn-preset-pill" data-days="7"
                                    title="Set tenggat 1 minggu ke depan">+1 Minggu</button>
                            </div>
                            <div id="error-deadline" class="field-error-msg" role="alert" aria-live="polite"></div>
                        </div>

                        <div class="form-field" style="flex: 1;">
                            <div class="form-label-row">
                                <label for="input-priority" id="label-priority">Prioritas</label>
                                <span id="hint-priority" class="field-hint">Tingkat penting</span>
                            </div>
                            <select id="input-priority" name="priority" aria-describedby="hint-priority error-priority"
                                aria-invalid="false">
                                <option value="high">Tinggi (High)</option>
                                <option value="medium" selected>Sedang (Medium)</option>
                                <option value="low">Rendah (Low)</option>
                            </select>
                            <div id="error-priority" class="field-error-msg" role="alert" aria-live="polite"></div>
                        </div>

                        <div class="form-field" style="flex: 1;">
                            <div class="form-label-row">
                                <label for="input-status" id="label-status">Status Kolom</label>
                                <span id="hint-status" class="field-hint">Posisi alur</span>
                            </div>
                            <select id="input-status" name="status" aria-describedby="hint-status error-status"
                                aria-invalid="false">
                                <option value="todo" selected>Rencana</option>
                                <option value="inprogress">Sedang Jalan</option>
                                <option value="done">Selesai</option>
                                <option value="overdue">Mendekati Tenggat</option>
                            </select>
                            <div id="error-status" class="field-error-msg" role="alert" aria-live="polite"></div>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="form-fieldset">
                    <legend class="form-legend">Integrasi E-Learning &amp; Catatan</legend>
                    <div class="form-row">
                        <div class="form-field" style="flex: 2;">
                            <div class="form-label-row">
                                <label for="input-url" id="label-url">Link LMS / Classroom</label>
                                <span id="hint-url" class="field-hint">Opsional (http/https)</span>
                            </div>
                            <input type="url" id="input-url" name="url_pengumpulan"
                                placeholder="https://elearning.kampus.ac.id/mod/assign/..."
                                aria-describedby="hint-url error-url" aria-invalid="false" autocomplete="off"
                                autocorrect="off" autocapitalize="off" spellcheck="false">
                            <div id="error-url" class="field-error-msg" role="alert" aria-live="polite"></div>
                        </div>

                        <div class="form-field" style="flex: 1;">
                            <div class="form-label-row">
                                <label for="input-url-label" id="label-url-label">Label Pintasan Tombol</label>
                                <span id="hint-url-label" class="field-hint">Maks. 20 karakter</span>
                            </div>
                            <input type="text" id="input-url-label" name="url_label"
                                placeholder="Contoh: LMS atau Classroom" maxlength="20"
                                aria-describedby="hint-url-label error-url-label" aria-invalid="false"
                                autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
                            <div id="error-url-label" class="field-error-msg" role="alert" aria-live="polite"></div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-field" style="grid-column: 1 / -1;">
                            <div class="form-field-header">
                                <div class="form-label-row">
                                    <label for="input-notes" id="label-notes">Catatan &amp; Instruksi Tugas</label>
                                    <span id="hint-notes" class="field-hint">Maks. 500 karakter</span>
                                </div>
                                <div class="notes-tools">
                                    <span id="notes-char-counter" class="char-counter" aria-live="polite">0 / 500</span>
                                    <button type="button" id="btn-paste-clipboard" class="btn-paste-clipboard"
                                        title="Tempel dari Clipboard">
                                        <svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                            stroke-linejoin="round" aria-hidden="true">
                                            <path
                                                d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2">
                                            </path>
                                            <rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect>
                                        </svg>
                                        <span id="paste-clipboard-label">Tempel</span>
                                    </button>
                                </div>
                            </div>
                            <textarea id="input-notes" name="notes" rows="3"
                                placeholder="Salin instruksi atau format pengumpulan di sini..." maxlength="500"
                                aria-describedby="hint-notes error-notes notes-char-counter" aria-invalid="false"
                                autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"></textarea>
                            <div id="error-notes" class="field-error-msg" role="alert" aria-live="polite"></div>
                        </div>
                    </div>
                </fieldset>

                <div class="form-actions-row">
                    <button type="submit" id="btn-submit-task" class="btn-apple-prominent">
                        <svg class="icon-svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <span id="save-btn-label">Simpan Kartu Tugas</span>
                    </button>
                    <button type="button" id="btn-reset-form" class="btn-apple-control">
                        Batal
                    </button>
                </div>
            </form>
        </div>
    </dialog>

    <!-- Modal 2: Rincian tugas -->
    <dialog id="task-detail-modal" class="app-dialog task-dialog" aria-labelledby="detail-task-title" aria-modal="true">
        <div class="dialog-content task-dialog-content">
            <div class="dialog-header">
                <div>
                    <span class="detail-course-tag" id="detail-course-name">Mata Kuliah</span>
                    <h2 id="detail-task-title" class="dialog-title" style="margin-top: 0.35rem;">Judul Tugas Kuliah</h2>
                </div>
                <button type="button" id="btn-close-detail-modal" class="btn-close-dialog"
                    aria-label="Tutup rincian tugas">
                    <svg class="icon-svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>

            <div class="detail-meta-grid">
                <div class="detail-meta-card">
                    <span class="meta-label">Batas Waktu</span>
                    <strong id="detail-deadline-date" class="meta-value">-</strong>
                    <span id="detail-countdown" class="meta-sub">-</span>
                </div>
                <div class="detail-meta-card">
                    <span class="meta-label">Prioritas</span>
                    <div id="detail-priority-badge" class="meta-badge-slot"></div>
                </div>
                <div class="detail-meta-card">
                    <span class="meta-label">Status Alur</span>
                    <div id="detail-status-badge" class="meta-badge-slot"></div>
                </div>
                <div class="detail-meta-card">
                    <span class="meta-label">Portal LMS</span>
                    <div id="detail-lms-slot" class="meta-badge-slot"></div>
                </div>
            </div>

            <div class="detail-section">
                <div class="detail-section-header">
                    <h3 class="detail-section-title">Instruksi &amp; Catatan Penugasan</h3>
                    <button type="button" id="btn-copy-detail-notes" class="btn-copy-clipboard"
                        title="Salin instruksi tugas">
                        <svg class="icon-svg" width="13" height="13" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                            <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                        </svg>
                        <span id="copy-notes-label">Salin</span>
                    </button>
                </div>
                <div id="detail-instructions-box" class="detail-notes-box">
                    Tidak ada catatan instruksi khusus.
                </div>
            </div>

            <div class="detail-section">
                <h3 class="detail-section-title">Pindahkan Status Cepat</h3>
                <div class="detail-status-actions" id="detail-status-actions-container">
                    <button type="button" class="btn-status-pill" data-status="todo">Rencana</button>
                    <button type="button" class="btn-status-pill" data-status="inprogress">Sedang Jalan</button>
                    <button type="button" class="btn-status-pill" data-status="done">Selesai</button>
                    <button type="button" class="btn-status-pill" data-status="overdue">Mendekati Tenggat</button>
                </div>
            </div>

            <div class="dialog-footer-actions">
                <button type="button" id="btn-edit-from-detail" class="btn-apple-prominent">
                    <svg class="icon-svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                    </svg>
                    <span>Edit Tugas</span>
                </button>
                <button type="button" id="btn-send-tg-from-detail" class="btn-apple-control"
                    style="color: #38bdf8; border-color: rgba(56, 189, 248, 0.35); display: inline-flex; align-items: center; gap: 0.35rem;"
                    title="Kirim pengingat tugas ini ke Telegram">
                    <svg class="icon-svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="22" y1="2" x2="11" y2="13"></line>
                        <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                    </svg>
                    <span>Kirim Telegram</span>
                </button>
                <button type="button" id="btn-send-discord-from-detail" class="btn-apple-control"
                    style="color: #818cf8; border-color: rgba(88, 101, 242, 0.4); display: inline-flex; align-items: center; gap: 0.35rem;"
                    title="Kirim pengingat tugas ini ke Discord Webhook">
                    <svg class="icon-svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M19.27 5.33C17.94 4.71 16.5 4.26 15 4a.09.09 0 0 0-.07.03c-.18.33-.39.76-.53 1.09a16.09 16.09 0 0 0-4.8 0c-.14-.34-.35-.76-.54-1.09c-.01-.02-.04-.03-.07-.03c-1.5.26-2.93.71-4.27 1.33c-.01 0-.02.01-.03.02c-2.72 4.07-3.47 8.03-3.1 11.95c0 .02.01.04.03.05c1.8 1.32 3.53 2.12 5.24 2.65c.03.01.06 0 .07-.02c.4-.55.76-1.13 1.07-1.74c.02-.04 0-.08-.04-.09c-.57-.22-1.11-.48-1.64-.78c-.04-.02-.04-.08-.01-.11c.11-.08.22-.17.33-.25c.02-.02.05-.02.07-.01c3.44 1.57 7.15 1.57 10.55 0c.02-.01.05-.01.07.01c.11.09.22.17.33.26c.04.03.04.09-.01.11c-.52.31-1.07.56-1.64.78c-.04.01-.05.06-.04.09c.32.61.68 1.19 1.07 1.74c.03.01.06.02.09.01c1.72-.53 3.45-1.33 5.25-2.65c.02-.01.03-.03.03-.05c.44-4.53-.73-8.46-3.1-11.95c-.01-.01-.02-.02-.04-.02zM8.52 14.91c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.84 2.12-1.89 2.12zm6.97 0c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.83 2.12-1.89 2.12z"/>
                    </svg>
                    <span>Kirim Discord</span>
                </button>
                <?php if ($is_wa_allowed): ?>
                <button type="button" id="btn-send-wa-from-detail" class="btn-apple-control"
                    style="color: #22c55e; border-color: rgba(34, 197, 94, 0.35); display: inline-flex; align-items: center; gap: 0.35rem;"
                    title="Kirim pengingat tugas ini ke WhatsApp HP via OpenWA">
                    <svg class="icon-svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                    </svg>
                    <span>Kirim WA</span>
                </button>
                <?php endif; ?>
                <button type="button" id="btn-delete-from-detail" class="btn-apple-control"
                    style="color: #f87171; border-color: rgba(248, 113, 113, 0.35);">
                    <svg class="icon-svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                    <span>Hapus</span>
                </button>
                <button type="button" id="btn-close-detail-secondary" class="btn-apple-control">
                    Tutup
                </button>
            </div>
        </div>
    </dialog>

    <!-- Modal 3: Ringkasan beban studi -->
    <dialog id="summary-modal" class="app-dialog" aria-labelledby="summary-dialog-title" aria-modal="true">
        <div class="dialog-content">
            <div class="dialog-header">
                <div>
                    <h2 id="summary-dialog-title" class="dialog-title">Ringkasan Tugas Mahasiswa</h2>
                    <p class="form-subtitle">Ikhtisar beban akademik, statistik penyelesaian, dan deadline aktif.</p>
                </div>
                <button type="button" id="btn-close-summary-modal" class="btn-close-dialog"
                    aria-label="Tutup ringkasan">
                    <svg class="icon-svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>

            <div class="summary-stat-grid" id="summary-metrics-container">
                <div class="summary-stat-box">
                    <div class="summary-stat-num" id="sum-total-tasks">0</div>
                    <div class="summary-stat-lbl">Total Tugas</div>
                </div>
                <div class="summary-stat-box">
                    <div class="summary-stat-num" id="sum-completed-tasks" style="--summary-color: #10b981;">0</div>
                    <div class="summary-stat-lbl">Selesai</div>
                </div>
                <div class="summary-stat-box">
                    <div class="summary-stat-num" id="sum-rate-tasks" style="--summary-color: #f59e0b;">0%</div>
                    <div class="summary-stat-lbl">Tingkat Tuntas</div>
                </div>
            </div>

            <div style="margin-top: 1.5rem;">
                <h3 class="detail-section-title">Distribusi per Mata Kuliah</h3>
                <div id="summary-course-breakdown"
                    style="display: flex; flex-direction: column; gap: 0.65rem; margin-top: 0.6rem; max-height: 220px; overflow-y: auto;">
                </div>
            </div>

            <div style="margin-top: 1.75rem; text-align: right;">
                <button type="button" id="btn-close-summary-bottom" class="btn-apple-control">
                    Tutup
                </button>
            </div>
        </div>
    </dialog>

    <!-- Modal 4: Profil & pengaturan -->
    <dialog id="settings-modal" class="app-dialog settings-modal" aria-labelledby="settings-dialog-title" aria-modal="true">
        <div class="dialog-content settings-dialog-content">
            <div class="dialog-header">
                <h2 id="settings-dialog-title" class="dialog-title">Profil &amp; Preferensi Studio</h2>
                <button type="button" id="btn-close-settings" class="btn-close-dialog" aria-label="Tutup dialog">
                    <svg class="icon-svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>

            <div class="profile-header-card">
                <div class="sidebar-avatar" style="width: 44px; height: 44px; font-size: 1.1rem;">
                    <?php if (!empty($user_avatar)): ?><img src="<?= htmlspecialchars($user_avatar) ?>"
                            alt="<?= $user_name ?>" referrerpolicy="no-referrer" loading="eager" onerror="this.remove();"
                            style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; border-radius: 50%; z-index: 1;"><?php endif; ?><span><?= $initials ?></span>
                </div>
                <div>
                    <strong class="profile-user-name" id="profile-user-name" style="display: block; margin-bottom: 2px; font-size: 0.95rem;"><?= $user_name ?></strong>
                    <span style="font-size: 0.8125rem; color: var(--text-muted); display: block;"
                        id="profile-user-email"><?= $user_email ?></span>
                </div>
            </div>

            <div class="auth-divider">
                <span>preferensi tampilan</span>
            </div>

            <div class="settings-options-grid">
                <div>
                    <label for="select-theme">Tema Tampilan:</label>
                    <select id="select-theme" class="select-apple" style="width: 100%;">
                        <option value="dark">Dark Appearance (Default)</option>
                        <option value="light">Light Appearance</option>
                        <option value="ronova">Ronova (Crimson Shade)</option>
                    </select>
                </div>

                <div>
                    <label for="select-density">Kerapatan Kartu (Density):</label>
                    <select id="select-density" class="select-apple" style="width: 100%;">
                        <option value="comfortable">Lega (Comfortable)</option>
                        <option value="compact">Padat (Compact)</option>
                    </select>
                </div>
            </div>

            <div class="auth-divider">
                <span>preferensi notifikasi</span>
            </div>

            <div class="settings-notif-group">
                <label>
                    <input type="checkbox" id="check-enable-sound" checked style="accent-color: var(--accent-primary);">
                    Bunyikan suara saat ada tugas &lt; 24 jam
                </label>
                <label>
                    <input type="checkbox" id="check-auto-archive" style="accent-color: var(--accent-primary);">
                    Arsipkan otomatis tugas yang sudah selesai
                </label>
            </div>

            <div class="auth-divider">
                <span>Pusat Notifikasi &amp; Pengingat Tugas</span>
            </div>

            <!-- Segmented Switcher Channel Notifikasi (Telegram vs WhatsApp) -->
            <div class="notif-channel-tabs" role="tablist">
                <button type="button" id="tab-channel-telegram" class="notif-channel-btn active" role="tab" aria-selected="true">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="22" y1="2" x2="11" y2="13"></line>
                        <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                    </svg>
                    <span>Telegram</span>
                    <span class="channel-badge-recommended">Publik</span>
                </button>
                <button type="button" id="tab-channel-discord" class="notif-channel-btn" role="tab" aria-selected="false">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M19.27 5.33C17.94 4.71 16.5 4.26 15 4a.09.09 0 0 0-.07.03c-.18.33-.39.76-.53 1.09a16.09 16.09 0 0 0-4.8 0c-.14-.34-.35-.76-.54-1.09c-.01-.02-.04-.03-.07-.03c-1.5.26-2.93.71-4.27 1.33c-.01 0-.02.01-.03.02c-2.72 4.07-3.47 8.03-3.1 11.95c0 .02.01.04.03.05c1.8 1.32 3.53 2.12 5.24 2.65c.03.01.06 0 .07-.02c.4-.55.76-1.13 1.07-1.74c.02-.04 0-.08-.04-.09c-.57-.22-1.11-.48-1.64-.78c-.04-.02-.04-.08-.01-.11c.11-.08.22-.17.33-.25c.02-.02.05-.02.07-.01c3.44 1.57 7.15 1.57 10.55 0c.02-.01.05-.01.07.01c.11.09.22.17.33.26c.04.03.04.09-.01.11c-.52.31-1.07.56-1.64.78c-.04.01-.05.06-.04.09c.32.61.68 1.19 1.07 1.74c.03.01.06.02.09.01c1.72-.53 3.45-1.33 5.25-2.65c.02-.01.03-.03.03-.05c.44-4.53-.73-8.46-3.1-11.95c-.01-.01-.02-.02-.04-.02zM8.52 14.91c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.84 2.12-1.89 2.12zm6.97 0c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.83 2.12-1.89 2.12z"/>
                    </svg>
                    <span>Discord</span>
                    <span class="channel-badge-discord">Publik</span>
                </button>
                <button type="button" id="tab-channel-whatsapp" class="notif-channel-btn" role="tab" aria-selected="false">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                    </svg>
                    <span>WhatsApp</span>
                    <?php if ($is_wa_allowed): ?>
                        <span class="channel-badge-owner">Khusus Pemilik</span>
                    <?php else: ?>
                        <span class="channel-badge-locked">Tidak Tersedia</span>
                    <?php endif; ?>
                </button>
            </div>

            <!-- ============================================================ -->
            <!-- PANEL 1: NOTIFIKASI TELEGRAM (TERSEDIA UNTUK SEMUA PENGGUNA) -->
            <!-- ============================================================ -->
            <div id="panel-channel-telegram" class="settings-notif-group" style="display: flex; flex-direction: column; gap: 0.85rem;">
                <!-- Status & Tautan Bot Telegram -->
                <div class="tg-bot-card">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                        <div style="display: flex; align-items: center; gap: 0.55rem; font-size: 0.8125rem;">
                            <span class="tg-status-dot"></span>
                            <span>Bot Resmi: <strong id="tg-bot-name-label">@<?= htmlspecialchars($telegram_config['bot_username'] ?: 'TaskTrackReminderBot') ?></strong></span>
                        </div>
                        <a href="https://t.me/<?= htmlspecialchars($telegram_config['bot_username'] ?: 'TaskTrackReminderBot') ?>" target="_blank" rel="noopener noreferrer" class="btn-link-action" style="font-size: 0.75rem; color: #38bdf8; text-decoration: underline;">
                            Buka Bot Telegram &nearr;
                        </a>
                    </div>
                </div>

                <!-- Panduan Singkat Chat ID Telegram -->
                <div class="tg-helper-callout">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0; margin-top: 2px;" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <div style="flex: 1;">
                        <strong style="margin-bottom: 0.35rem; display: block; font-size: 0.8125rem;">Cara Cepat Mendapatkan Chat ID Telegram:</strong>
                        <div style="display: flex; flex-direction: column; gap: 0.35rem; font-size: 0.75rem; line-height: 1.45;">
                            <div>1. Buka Telegram lalu cari bot <code>@userinfobot</code>.</div>
                            <div>2. Klik tombol <strong>Start</strong> (atau kirim pesan apa saja).</div>
                            <div>3. Salin angka <strong>Id</strong> yang dibalas bot (contoh: <code>123456789</code>) lalu tempel ke bawah.</div>
                        </div>
                    </div>
                </div>

                <!-- Input Chat ID Telegram -->
                <div>
                    <label for="tg-chat-id" style="display: block; font-size: 0.8125rem; color: var(--text-muted); margin-bottom: 0.35rem;">Chat ID Telegram Anda:</label>
                    <div style="position: relative; display: flex; align-items: center;">
                        <span style="position: absolute; left: 0.75rem; color: var(--text-muted); display: flex; align-items: center; pointer-events: none;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="22" y1="2" x2="11" y2="13"></line>
                                <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                            </svg>
                        </span>
                        <input type="text" id="tg-chat-id" class="input-apple" placeholder="Contoh: 123456789 (Bukan nomor HP)" style="width: 100%; padding-left: 2.25rem;">
                    </div>
                    <div id="tg-phone-warning" style="display: none; margin-top: 0.4rem; padding: 0.45rem 0.65rem; background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.35); border-radius: 6px; font-size: 0.75rem; color: #fbbf24; line-height: 1.4;">
                        <strong>⚠️ Anda memasukkan nomor HP:</strong> Chat ID Telegram <em>bukan</em> nomor telepon, melainkan angka ID akun unik Telegram. Cari bot <code>@userinfobot</code> di Telegram untuk melihat ID Anda.
                    </div>
                    <span style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.35rem; display: block;">Pengingat batas waktu tugas kuliah akan dikirimkan langsung ke chat Telegram ini.</span>
                </div>

                <!-- Checkbox Aktifkan Telegram -->
                <label style="display: flex; align-items: center; gap: 0.55rem; font-size: 0.84375rem; cursor: pointer; color: var(--text-main);">
                    <input type="checkbox" id="check-enable-tg" checked style="accent-color: #38bdf8; width: 16px; height: 16px; cursor: pointer;">
                    <span>Aktifkan notifikasi pengingat via Telegram</span>
                </label>

                <!-- Tombol Aksi Telegram -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.65rem;">
                    <button type="button" id="btn-save-tg" class="btn-apple-primary" style="height: 38px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                            <polyline points="17 21 17 13 7 13 7 21"></polyline>
                            <polyline points="7 3 7 8 15 8"></polyline>
                        </svg>
                        <span>Simpan Pengaturan</span>
                    </button>
                    <button type="button" id="btn-test-tg" class="btn-apple-control" style="height: 38px; justify-content: center; color: #38bdf8; border-color: rgba(56, 189, 248, 0.35);">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                        </svg>
                        <span>Uji Coba Notifikasi</span>
                    </button>
                </div>

                <!-- Status Feedback Telegram -->
                <div id="tg-status-alert" style="display: none; padding: 0.65rem 0.85rem; border-radius: 8px; font-size: 0.8125rem; line-height: 1.45;"></div>
            </div>

            <!-- ============================================================ -->
            <!-- PANEL 2: NOTIFIKASI WHATSAPP (KHUSUS PEMILIK ATAU DIBATASI) -->
            <!-- ============================================================ -->
            <div id="panel-channel-whatsapp" class="settings-notif-group" style="display: none; flex-direction: column; gap: 0.85rem;">
                <?php if ($is_wa_allowed): ?>
                <!-- 1. Live WhatsApp Gateway Status Banner (Terintegrasi Langsung) -->
                <div id="wa-gateway-status-card" class="wa-status-card">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                        <div style="display: flex; align-items: center; gap: 0.55rem; font-size: 0.8125rem;">
                            <span id="wa-status-indicator" class="wa-status-dot wa-dot-connected"></span>
                            <span id="wa-status-label" style="font-weight: 500;">Memeriksa koneksi WhatsApp...</span>
                        </div>
                        <button type="button" id="btn-wa-reconnect" class="btn-link-action" style="font-size: 0.75rem; color: #f43f5e; background: transparent; border: none; cursor: pointer; text-decoration: underline; display: none;">
                            Putus Tautan
                        </button>
                    </div>

                    <!-- Inline QR Code Panel -->
                    <div id="wa-qr-container" style="display: none; margin-top: 0.75rem; padding: 0.85rem; background: rgba(0,0,0,0.25); border-radius: 10px; text-align: center; border: 1px dashed var(--border-subtle);">
                        <p style="margin: 0 0 0.5rem; font-size: 0.8125rem; font-weight: 600; color: #fff;">Pindai QR Code di WhatsApp HP Anda</p>
                        <div style="background: #fff; padding: 8px; border-radius: 8px; display: inline-block; margin-bottom: 0.5rem;">
                            <img id="wa-qr-img" src="" alt="WhatsApp QR Code" width="180" height="180" style="display: block; width: 180px; height: 180px;">
                        </div>
                        <ol style="margin: 0; padding-left: 1.25rem; text-align: left; font-size: 0.75rem; color: var(--text-muted); line-height: 1.5;">
                            <li>Buka WhatsApp di ponsel Anda</li>
                            <li>Pilih menu <strong>Perangkat Tertaut</strong> &gt; <strong>Tautkan Perangkat</strong></li>
                            <li>Arahkan kamera ke QR Code di atas (akan otomatis tersambung)</li>
                        </ol>
                    </div>
                </div>

                <!-- Warning Rekomendasi Nomor Alternatif -->
                <div class="wa-warning-callout">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0; margin-top: 2px;" aria-hidden="true">
                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                        <line x1="12" y1="9" x2="12" y2="13"></line>
                        <line x1="12" y1="17" x2="12.01" y2="17"></line>
                    </svg>
                    <div>
                        <strong>Perhatian:</strong>
                        Disarankan menggunakan nomor WhatsApp cadangan atau nomor sekunder untuk bot notifikasi, bukan nomor pribadi utama Anda.
                    </div>
                </div>

                <!-- 2. Switcher Target: Chat Pribadi vs Grup WhatsApp -->
                <div>
                    <label style="display: block; font-size: 0.8125rem; color: var(--text-muted); margin-bottom: 0.4rem;">Tujuan Pengiriman Notifikasi:</label>
                    <div class="wa-segmented-tabs" role="tablist">
                        <button type="button" id="btn-target-personal" class="wa-tab-btn active" role="tab" aria-selected="true">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>Chat Pribadi</span>
                        </button>
                        <button type="button" id="btn-target-group" class="wa-tab-btn" role="tab" aria-selected="false">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                <circle cx="9" cy="7" r="4"></circle>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                            </svg>
                            <span>Grup WhatsApp</span>
                        </button>
                    </div>
                </div>

                <!-- 3. Target 1: Nomor HP Pribadi -->
                <div id="wa-personal-panel">
                    <label for="wa-phone-number" style="display: block; font-size: 0.8125rem; color: var(--text-muted); margin-bottom: 0.35rem;">Nomor WhatsApp Pribadi:</label>
                    <div style="position: relative; display: flex; align-items: center;">
                        <span style="position: absolute; left: 0.75rem; color: var(--text-muted); display: flex; align-items: center; pointer-events: none;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                            </svg>
                        </span>
                        <input type="tel" id="wa-phone-number" class="input-apple" placeholder="Contoh: 08123456789 atau 628123456789" style="width: 100%; padding-left: 2.25rem;">
                    </div>
                    <span style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.35rem; display: block;">Pengingat batas waktu tugas kuliah akan dikirim ke nomor ini.</span>
                </div>

                <!-- 4. Target 2: Grup WhatsApp -->
                <div id="wa-group-panel" style="display: none; min-width: 0; max-width: 100%;">
                    <label for="select-wa-group" style="display: block; font-size: 0.8125rem; color: var(--text-muted); margin-bottom: 0.35rem;">Pilih Grup WhatsApp:</label>
                    <div style="display: flex; gap: 0.5rem; width: 100%; min-width: 0;">
                        <select id="select-wa-group" class="select-apple" style="flex: 1 1 0%; min-width: 0; width: 0; max-width: 100%; height: 38px; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;">
                            <option value="">-- Memuat daftar grup WhatsApp... --</option>
                        </select>
                        <button type="button" id="btn-refresh-groups" class="btn-apple-control" title="Muat ulang daftar grup" aria-label="Muat ulang daftar grup" style="flex-shrink: 0; padding: 0 0.65rem; min-width: 40px; height: 38px; justify-content: center;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="23 4 23 10 17 10"></polyline>
                                <polyline points="1 20 1 14 7 14"></polyline>
                                <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                            </svg>
                        </button>
                    </div>
                    <span style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.35rem; display: block;">Akun bot WhatsApp harus sudah bergabung di grup yang dipilih.</span>
                </div>

                <!-- 5. Checkbox Aktifkan -->
                <label style="display: flex; align-items: center; gap: 0.55rem; font-size: 0.84375rem; cursor: pointer; color: var(--text-main);">
                    <input type="checkbox" id="check-enable-wa" checked style="accent-color: #22c55e; width: 16px; height: 16px; cursor: pointer;">
                    <span>Aktifkan notifikasi pengingat via WhatsApp</span>
                </label>

                <!-- 6. Aksi: Simpan & Uji Coba -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.65rem;">
                    <button type="button" id="btn-save-wa" class="btn-apple-primary" style="height: 38px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                            <polyline points="17 21 17 13 7 13 7 21"></polyline>
                            <polyline points="7 3 7 8 15 8"></polyline>
                        </svg>
                        <span>Simpan Pengaturan</span>
                    </button>
                    <button type="button" id="btn-test-wa" class="btn-apple-control" style="height: 38px; justify-content: center; color: #34d399; border-color: rgba(52, 211, 153, 0.35);">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                        </svg>
                        <span>Uji Coba Notifikasi</span>
                    </button>
                </div>

                <!-- 7. Status Feedback Alert -->
                <div id="wa-status-alert" style="display: none; padding: 0.65rem 0.85rem; border-radius: 8px; font-size: 0.8125rem; line-height: 1.45;"></div>
                <?php else: ?>
                <!-- State Tidak Tersedia (Khusus Pengguna Selain Akun Pemilik) -->
                <div class="wa-restricted-card">
                    <div class="wa-restricted-badge">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                        <span>Layanan Tidak Tersedia</span>
                    </div>
                    <h4 style="margin: 0.65rem 0 0.25rem; font-size: 0.9375rem; font-weight: 600; color: var(--text-main);">
                        Notifikasi WhatsApp Dibatasi
                    </h4>
                    <p style="margin: 0 0 0.85rem; font-size: 0.8125rem; color: var(--text-muted); line-height: 1.5;">
                        Integrasi notifikasi WhatsApp saat ini <strong>tidak tersedia</strong> untuk akun umum karena keterbatasan resource gateway. Fitur ini khusus diperuntukkan bagi akun pemilik sistem.
                    </p>
                    <div class="wa-restricted-recommendation">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0; margin-top: 1px;" aria-hidden="true">
                            <line x1="22" y1="2" x2="11" y2="13"></line>
                            <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                        </svg>
                        <div>
                            <strong>Gunakan Notifikasi Telegram:</strong>
                            Layanan notifikasi Telegram aktif dan dapat digunakan secara gratis oleh seluruh pengguna. Silakan klik tab <strong>Telegram</strong> di atas untuk menghubungkan bot pengingat tugas.
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- ============================================================ -->
            <!-- PANEL 3: NOTIFIKASI DISCORD WEBHOOK (TERSEDIA UNTUK SEMUA)   -->
            <!-- ============================================================ -->
            <div id="panel-channel-discord" class="settings-notif-group" style="display: none; flex-direction: column; gap: 0.85rem;">
                <div class="tg-helper-callout" style="border-color: rgba(88, 101, 242, 0.35); background: rgba(88, 101, 242, 0.08);">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#818cf8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0; margin-top: 2px;" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <div style="flex: 1;">
                        <strong style="margin-bottom: 0.35rem; display: block; font-size: 0.8125rem; color: #a5b4fc;">Cara Mendapatkan Webhook URL Discord:</strong>
                        <div style="display: flex; flex-direction: column; gap: 0.3rem; font-size: 0.75rem; line-height: 1.45;">
                            <div>1. Buka Server Discord Anda &rarr; pilih channel tujuan &rarr; klik ikon gerigi <strong>Edit Channel</strong>.</div>
                            <div>2. Masuk ke menu <strong>Integrations</strong> &rarr; <strong>Webhooks</strong> &rarr; klik <strong>New Webhook</strong>.</div>
                            <div>3. Klik <strong>Copy Webhook URL</strong> lalu tempel di bawah ini.</div>
                        </div>
                    </div>
                </div>

                <div>
                    <label for="discord-webhook-url" style="display: block; font-size: 0.8125rem; color: var(--text-muted); margin-bottom: 0.35rem;">Discord Webhook URL:</label>
                    <input type="url" id="discord-webhook-url" class="input-apple" placeholder="https://discord.com/api/webhooks/..." style="width: 100%; box-sizing: border-box;">
                    <span style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.35rem; display: block;">Pengingat tugas otomatis &lt; 24 jam akan dikirim dalam format Rich Embed ke channel Discord ini.</span>
                </div>

                <label style="display: flex; align-items: center; gap: 0.55rem; font-size: 0.84375rem; cursor: pointer; color: var(--text-main);">
                    <input type="checkbox" id="check-enable-discord" checked style="accent-color: #5865f2; width: 16px; height: 16px; cursor: pointer;">
                    <span>Aktifkan notifikasi pengingat via Discord</span>
                </label>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.65rem;">
                    <button type="button" id="btn-save-discord" class="btn-apple-primary" style="height: 38px;">
                        <span>Simpan Pengaturan</span>
                    </button>
                    <button type="button" id="btn-test-discord" class="btn-apple-control" style="height: 38px; justify-content: center; color: #818cf8; border-color: rgba(88, 101, 242, 0.4);">
                        <span>Uji Coba Notifikasi</span>
                    </button>
                </div>

                <div id="discord-status-alert" style="display: none; padding: 0.65rem 0.85rem; border-radius: 8px; font-size: 0.8125rem; line-height: 1.45;"></div>
            </div>

            <div class="settings-dialog-footer">
                <a href="index" class="settings-footer-link">Landing Page</a>
                <form method="POST" action="logout" style="display: inline; margin: 0; padding: 0;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                    <button type="submit" class="btn-apple-control"
                        style="color: #f43f5e; background: transparent; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.8125rem;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                            <polyline points="16 17 21 12 16 7"></polyline>
                            <line x1="21" y1="12" x2="9" y2="12"></line>
                        </svg>
                        <span>Keluar Akun</span>
                    </button>
                </form>
            </div>
        </div>
    </dialog>

    <!-- Modal 5: Tambah portal -->
    <dialog id="portal-modal" class="app-dialog" aria-labelledby="portal-dialog-title" aria-modal="true">
        <div class="dialog-content" style="max-width: 440px;">
            <div class="dialog-header">
                <div>
                    <h2 id="portal-dialog-title" class="dialog-title">Tambah Portal Perkuliahan</h2>
                    <p class="form-subtitle">Tambahkan tautan cepat ke LMS, SIAKAD, atau portal kampus Anda.</p>
                </div>
                <button type="button" id="btn-close-portal-modal" class="btn-close-dialog"
                    aria-label="Tutup dialog portal">
                    <svg class="icon-svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>

            <form id="portal-form" action="javascript:void(0);" novalidate autocomplete="off">
                <div class="form-field" style="margin-bottom: 1rem;">
                    <label for="input-portal-name"
                        style="display: block; font-size: 0.8125rem; margin-bottom: 0.35rem; color: var(--text-secondary);">
                        Nama Portal <span class="required-mark" style="color: #ef4444;">*</span>
                    </label>
                    <input type="text" id="input-portal-name" required placeholder="Contoh: Moodle, SIAKAD, Classroom"
                        class="input-apple" style="width: 100%;" maxlength="40" autocomplete="off" autocorrect="off"
                        autocapitalize="off" spellcheck="false">
                </div>

                <div class="form-field" style="margin-bottom: 1rem;">
                    <label for="input-portal-url"
                        style="display: block; font-size: 0.8125rem; margin-bottom: 0.35rem; color: var(--text-secondary);">
                        URL Tautan <span class="required-mark" style="color: #ef4444;">*</span>
                    </label>
                    <input type="url" id="input-portal-url" required placeholder="https://elearning.kampus.ac.id"
                        class="input-apple" style="width: 100%;" autocomplete="off" autocorrect="off"
                        autocapitalize="off" spellcheck="false">
                </div>

                <div class="form-field" style="margin-bottom: 1.5rem;">
                    <label for="select-portal-color"
                        style="display: block; font-size: 0.8125rem; margin-bottom: 0.35rem; color: var(--text-secondary);">
                        Warna Indikator
                    </label>
                    <select id="select-portal-color" class="select-apple" style="width: 100%;">
                        <option value="#3b82f6">Biru (Umum)</option>
                        <option value="#f97316">Jingga (Moodle / LMS)</option>
                        <option value="#10b981">Hijau (Google Classroom)</option>
                        <option value="#8b5cf6">Ungu (SIAKAD / Akademik)</option>
                        <option value="#ec4899">Merah Muda (Perpustakaan)</option>
                    </select>
                </div>

                <div class="dialog-footer-actions" style="margin-top: 0.5rem;">
                    <button type="submit" class="btn-apple-prominent" id="btn-save-portal">
                        Simpan Portal
                    </button>
                    <button type="button" id="btn-cancel-portal" class="btn-apple-control">
                        Batal
                    </button>
                </div>
            </form>
        </div>
    </dialog>

    <!-- Modal 6: Konfirmasi hapus -->
    <dialog id="confirm-modal" class="app-dialog confirm-dialog" aria-labelledby="confirm-dialog-title"
        aria-describedby="confirm-dialog-message" aria-modal="true">
        <div class="confirm-dialog-body">
            <div class="confirm-icon-orb" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                    <line x1="10" y1="11" x2="10" y2="17"></line>
                    <line x1="14" y1="11" x2="14" y2="17"></line>
                </svg>
            </div>
            <h3 id="confirm-dialog-title" class="confirm-title">Hapus Tugas</h3>
            <p id="confirm-dialog-message" class="confirm-desc">Apakah Anda yakin ingin menghapus tugas ini? Tindakan
                ini tidak dapat dibatalkan.</p>
            <div class="confirm-actions">
                <button type="button" id="btn-confirm-cancel" class="btn-apple-control">Batal</button>
                <button type="button" id="btn-confirm-action" class="btn-apple-danger">Hapus Tugas</button>
            </div>
        </div>
    </dialog>

    <div id="toast-container" aria-live="polite" aria-atomic="true"></div>

    <script>
        window.SERVER_INITIAL_TASKS = <?= secureJsonEncode($user_tasks) ?>;
    </script>
    <script type="module" src="js/app.js?v=<?= @filemtime(__DIR__ . '/js/app.js') ?: '1' ?>"></script>

    <script>
        // Mobile sidebar toggle
        const toggleSidebarBtn = document.getElementById('btn-toggle-sidebar');
        const studioSidebar = document.getElementById('studio-sidebar');
        if (toggleSidebarBtn && studioSidebar) {
            toggleSidebarBtn.addEventListener('click', () => {
                studioSidebar.classList.toggle('sidebar-open');
            });

            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', (e) => {
                if (window.innerWidth <= 960) {
                    if (!studioSidebar.contains(e.target) && !toggleSidebarBtn.contains(e.target)) {
                        studioSidebar.classList.remove('sidebar-open');
                    }
                }
            });
        }

        // Sync topbar context label with active view
        function updateTopbarLabel() {
            const activeBtn = document.querySelector('.sidebar-nav-btn.active');
            const topbarLabel = document.getElementById('topbar-active-view-label');
            if (activeBtn && topbarLabel) {
                const labelText = activeBtn.querySelector('span')?.textContent || 'Dashboard';
                topbarLabel.textContent = labelText;
            }
        }
        document.querySelectorAll('.sidebar-nav-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                setTimeout(updateTopbarLabel, 50);
            });
        });
        updateTopbarLabel();

        // Keyboard shortcuts
        window.addEventListener('keydown', (e) => {
            const isMac = navigator.platform.toUpperCase().indexOf('MAC') >= 0;
            const cmdKey = isMac ? e.metaKey : e.ctrlKey;

            if (cmdKey && e.key === '1') {
                e.preventDefault();
                document.querySelector('[data-target="view-dashboard"]')?.click();
            } else if (cmdKey && e.key === '2') {
                e.preventDefault();
                document.querySelector('[data-target="view-tasks"]')?.click();
            } else if (cmdKey && e.key === '3') {
                e.preventDefault();
                document.querySelector('[data-target="view-calendar"]')?.click();
            } else if (cmdKey && (e.key === 'n' || e.key === 'N')) {
                e.preventDefault();
                document.getElementById('nav-btn-open-form')?.click();
            } else if (cmdKey && (e.key === 'k' || e.key === 'K')) {
                e.preventDefault();
                document.getElementById('search-task-input')?.focus();
            }
        });
    </script>
</body>

</html>