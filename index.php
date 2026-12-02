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
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");

require_once __DIR__ . '/components/feature-card.php';

$app_name = "TaskTrack";
$is_logged_in = isset($_SESSION['user']);
$logged_user = $_SESSION['user'] ?? null;
?>
<!DOCTYPE html>
<html lang="id" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TaskTrack Akademik — Manajemen Tugas &amp; Pengingat Kuliah Mahasiswa</title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <link rel="apple-touch-icon" href="favicon.svg">
    <link rel="canonical" href="https://tasktrack.my.id/">
    <meta name="description" content="TaskTrack Akademik adalah pusat kendali visual tugas kuliah mahasiswa. Dilengkapi papan Kanban interaktif, kalender akademik, hitung mundur tenggat presisi, serta pengingat Telegram &amp; Discord.">
    <meta name="keywords" content="TaskTrack, TaskTrack Akademik, manajemen tugas kuliah, pengingat deadline mahasiswa, papan kanban tugas, kalender akademik">
    <meta name="robots" content="index, follow">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="TaskTrack Akademik">
    <meta property="og:title" content="TaskTrack Akademik — Manajemen Tugas &amp; Pengingat Kuliah">
    <meta property="og:description" content="Pusat kendali visual tugas kuliah mahasiswa dengan papan Kanban, kalender akademik, dan pengingat otomatis Telegram &amp; Discord.">
    <meta property="og:url" content="https://tasktrack.my.id/">
    <meta property="og:image" content="https://tasktrack.my.id/assets/images/logo-app.png">
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "WebApplication",
        "name": "TaskTrack Akademik",
        "url": "https://tasktrack.my.id/",
        "applicationCategory": "EducationalApplication",
        "operatingSystem": "Web",
        "description": "Aplikasi manajemen tugas dan pengingat tenggat perkuliahan mahasiswa dengan papan Kanban, kalender akademik, serta notifikasi Telegram dan Discord."
    }
    </script>
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="theme-color" content="#0a0c10">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css?v=<?= @filemtime(__DIR__ . '/css/style.css') ?: '1' ?>">
    <script>
        (function() {
            try {
                const saved = localStorage.getItem('tasktrack_theme');
                if (saved === 'light' || saved === 'ronova') {
                    document.documentElement.setAttribute('data-theme', saved);
                }
            } catch (e) {}
        })();
    </script>
</head>

<body class="site-body">
    <a href="#main-content" class="skip-link">Loncat ke konten utama</a>

    <!-- Floating navigation bar -->
    <div class="dock-nav-wrapper">
        <header class="apple-dock-nav" role="banner">
            <div class="nav-brand-group">
                <a href="index" class="dock-brand-logo" aria-label="TaskTrack Beranda">
                    <div class="dock-brand-icon" aria-hidden="true">
                        <img src="assets/images/logo-app.png" alt="TaskTrack" class="dock-brand-img" width="34" height="34">
                    </div>
                    <span class="dock-brand-title"><?= $app_name ?></span>
                </a>
                <span class="dock-badge-sub">Akademik</span>
            </div>

            <nav class="dock-nav-links" aria-label="Navigasi Utama">
                <ul class="dock-menu-list">
                    <li><a href="#hero" class="dock-link active">Ikhtisar</a></li>
                    <li><a href="#workflow" class="dock-link">Alur Kerja</a></li>
                </ul>
            </nav>

            <div class="dock-action-cluster">
                <div class="dock-theme-switcher" role="group" aria-label="Pilih Tema Tampilan">
                    <button type="button" class="dock-theme-pill" data-set-theme="dark" title="Tema Obsidian Dark">Dark</button>
                    <button type="button" class="dock-theme-pill" data-set-theme="light" title="Tema Clean Slate">Light</button>
                    <button type="button" class="dock-theme-pill" data-set-theme="ronova" title="Tema Ronova Crimson">Ronova</button>
                </div>

                <button type="button" id="btn-theme-toggle" class="dock-icon-btn" title="Ganti Tampilan (Dark / Light / Ronova)" aria-label="Ganti Tampilan">
                    <svg class="icon-svg" id="theme-toggle-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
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

                <button type="button" id="btn-dock-mobile-toggle" class="dock-icon-btn dock-mobile-menu-btn" title="Menu Navigasi" aria-label="Buka Menu Navigasi" aria-expanded="false">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>

                <?php if ($is_logged_in): ?>
                    <a href="dashboard" class="btn-apple-prominent">Buka Dashboard</a>
                <?php else: ?>
                    <a href="login" class="btn-apple-ghost">Masuk</a>
                    <a href="login?tab=register" class="btn-apple-prominent">Daftar Akun</a>
                <?php endif; ?>
            </div>
        </header>

        <!-- Mobile navigation dropdown for small viewports -->
        <nav id="dock-mobile-menu" class="dock-mobile-drawer" hidden aria-label="Navigasi Mobile">
            <ul class="mobile-drawer-list">
                <li><a href="#hero" class="mobile-drawer-link">Ikhtisar</a></li>
                <li><a href="#workflow" class="mobile-drawer-link">Alur Kerja</a></li>
                <?php if ($is_logged_in): ?>
                    <li><a href="dashboard" class="mobile-drawer-link">Buka Dashboard</a></li>
                <?php else: ?>
                    <li><a href="login" class="mobile-drawer-link">Masuk</a></li>
                    <li><a href="login?tab=register" class="mobile-drawer-link">Daftar Akun</a></li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>

    <main id="main-content" tabindex="-1">

        <!-- Hero section -->
        <section class="hero-studio-section" id="hero" aria-labelledby="hero-title">
            <div class="site-container hero-container">
                
                <!-- Left Column: Editorial Typography & Control Cluster -->
                <div class="hero-editorial-col">
                    <div class="hero-kicker-pill">
                        <span class="kicker-label">Semester Genap 2026/2027</span>
                        <span class="kicker-sep">&bull;</span>
                        <span class="kicker-sub">Sistem Manajemen Studi</span>
                    </div>

                    <h1 id="hero-title" class="hero-headline">
                        Kuasai tenggat kuliah.<br>
                        <span class="hero-headline-sub">Bekerja dengan ritme yang tenang.</span>
                    </h1>

                    <p class="hero-lead">
                        Satu pusat kendali untuk memetakan penugasan seluruh mata kuliah, menghitung mundur tenggat secara presisi, dan menghubungkan portal LMS kampus tanpa distraksi.
                    </p>

                    <div class="hero-action-row">
                        <a href="login?tab=register" class="btn-apple-hero-primary">
                            <span>Mulai sekarang, gratis</span>
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="5" y1="12" x2="19" y2="12"></line>
                                <polyline points="12 5 19 12 12 19"></polyline>
                            </svg>
                        </a>
                        <a href="dashboard" class="btn-apple-hero-translucent">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                                <line x1="9" y1="3" x2="9" y2="21"></line>
                                <line x1="15" y1="3" x2="15" y2="21"></line>
                            </svg>
                            <span>Jelajahi Demo Langsung</span>
                        </a>
                    </div>

                    <!-- Micro Quick-Stats Strip -->
                    <div class="hero-quick-metrics" role="region" aria-label="Sorotan Keunggulan">
                        <div class="metric-item">
                            <span class="metric-num">100%</span>
                            <span class="metric-lbl">Privat &amp; LocalStorage</span>
                        </div>
                        <div class="metric-divider"></div>
                        <div class="metric-item">
                            <span class="metric-num">0</span>
                            <span class="metric-lbl">Iklan atau distraksi</span>
                        </div>
                        <div class="metric-divider"></div>
                        <div class="metric-item">
                            <span class="metric-num">WCAG AA</span>
                            <span class="metric-lbl">Navigasi ramah keyboard</span>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Interactive Studio Command Center -->
                <div class="hero-stage-col" aria-label="Pratinjau Studio Papan Alur">
                    <div class="command-center-frame">
                        <!-- Frame Header / Toolbar -->
                        <div class="command-toolbar">
                            <div class="command-tab-pills" role="tablist" aria-label="Tampilan Studio">
                                <button type="button" class="cmd-pill active" id="tab-kanban" role="tab" aria-selected="true">Papan Alur</button>
                                <button type="button" class="cmd-pill" id="tab-timeline" role="tab" aria-selected="false">Jadwal Kritis</button>
                                <button type="button" class="cmd-pill" id="tab-lms" role="tab" aria-selected="false">Portal Kampus</button>
                            </div>
                            <div class="command-toolbar-right">
                                <span class="sync-status-indicator">
                                    <span class="status-orb" aria-hidden="true"></span>
                                    <span>Tersinkronisasi</span>
                                </span>
                            </div>
                        </div>

                        <!-- Stage Body: Rich Bento Live Canvas -->
                        <div class="command-stage-body" id="stage-body">
                            <!-- Urgent Countdown Hero Tile -->
                            <div class="urgent-task-tile">
                                <div class="tile-header">
                                    <span class="urgency-badge">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                            <circle cx="12" cy="12" r="10"></circle>
                                            <polyline points="12 6 12 12 16 14"></polyline>
                                        </svg>
                                        Tenggat Paling Kritis
                                    </span>
                                    <span class="tile-timestamp" id="hero-countdown-clock">03:42:18</span>
                                </div>
                                <div class="tile-content">
                                    <div class="tile-course-tag">Pemrograman Berorientasi Objek &bull; Proyek Mandiri</div>
                                    <h3 class="tile-task-title">Upload Revisi Laporan Praktikum &amp; Unit Test</h3>
                                    <div class="tile-footer-row">
                                        <a href="https://elearning.kampus.ac.id" target="_blank" rel="noopener" class="tile-btn-lms" aria-label="Buka E-Learning Kampus">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                                                <polyline points="15 3 21 3 21 9"></polyline>
                                                <line x1="10" y1="14" x2="21" y2="3"></line>
                                            </svg>
                                            <span>Buka E-Learning</span>
                                        </a>
                                        <span class="tile-meta-note">Bobot: 15% Nilai Akhir Semester</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Mini Kanban Columns Strip -->
                            <div class="kanban-preview-strip" id="kanban-view-content">
                                <!-- Column 1: Planned -->
                                <div class="strip-col">
                                    <div class="strip-col-head">
                                        <span class="col-dot dot-blue" aria-hidden="true"></span>
                                        <span class="col-name">Rencana</span>
                                        <span class="col-count">2</span>
                                    </div>
                                    <div class="strip-card">
                                        <div class="card-course">Sistem Basis Data</div>
                                        <div class="card-title">Desain ERD Relasional &amp; Normalisasi 3NF</div>
                                        <div class="card-footer">
                                            <span class="card-due">3 hari lagi</span>
                                            <span class="card-tag">Classroom</span>
                                        </div>
                                    </div>
                                    <div class="strip-card">
                                        <div class="card-course">Pemrograman Web</div>
                                        <div class="card-title">Struktur Semantik HTML &amp; Aksesibilitas Web</div>
                                        <div class="card-footer">
                                            <span class="card-due">6 hari lagi</span>
                                            <span class="card-tag">Moodle</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Column 2: In Progress -->
                                <div class="strip-col">
                                    <div class="strip-col-head">
                                        <span class="col-dot dot-amber" aria-hidden="true"></span>
                                        <span class="col-name">Sedang Dikerjakan</span>
                                        <span class="col-count">1</span>
                                    </div>
                                    <div class="strip-card active-card">
                                        <div class="card-course">Jaringan Komputer</div>
                                        <div class="card-title">Simulasi Routing OSPF Multi-Area</div>
                                        <div class="card-progress-bar" aria-label="Progres pengerjaan 65%">
                                            <div class="progress-fill" style="width: 65%;"></div>
                                        </div>
                                        <div class="card-footer">
                                            <span class="card-due due-soon">2 hari lagi</span>
                                            <span class="card-tag">Lab Cisco</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Column 3: Done -->
                                <div class="strip-col">
                                    <div class="strip-col-head">
                                        <span class="col-dot dot-green" aria-hidden="true"></span>
                                        <span class="col-name">Selesai</span>
                                        <span class="col-count">1</span>
                                    </div>
                                    <div class="strip-card done-card">
                                        <div class="card-course">Struktur Data</div>
                                        <div class="card-title">Resume Algoritma Dijkstra &amp; Jalur Terpendek</div>
                                        <div class="card-footer">
                                            <span class="card-status-done">&check; Ditandai selesai</span>
                                            <span class="card-tag">SIAKAD</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

            </div>
        </section>

        <!-- Alur kerja section -->
        <section class="section-workflow" id="workflow" aria-labelledby="workflow-title">
            <div class="site-container">
                <div class="section-header-block">
                    <h2 id="workflow-title" class="apple-section-title">Dari silabus padat hingga semester tuntas</h2>
                    <p class="apple-section-desc">Alur pengerjaan terstruktur yang memangkas kebingungan saat pekan tugas dan praktikum tiba.</p>
                </div>

                <div class="workflow-steps-layout">
                    <!-- Step: Petakan -->
                    <div class="step-apple-card">
                        <div class="step-card-content">
                            <h3 class="step-title">Petakan Tugas &amp; Tautkan LMS</h3>
                            <p class="step-desc">Input tugas per mata kuliah beserta link pengumpulan di Google Classroom atau Moodle. Tak ada lagi mencari link tugas di riwayat chat yang tenggelam.</p>
                        </div>
                        <div class="step-card-visual">
                            <span class="v-pill">Moodle Kampus</span>
                            <span class="v-pill">Google Classroom</span>
                            <span class="v-pill">SIAKAD</span>
                        </div>
                    </div>

                    <!-- Step: Pantau -->
                    <div class="step-apple-card">
                        <div class="step-card-content">
                            <h3 class="step-title">Pantau Countdown Real-Time</h3>
                            <p class="step-desc">Tenggat waktu dihitung mundur secara dinamis. Tugas kritis berpenanda khusus muncul di baris teratas agar Anda tahu persis apa yang harus dieksekusi hari ini.</p>
                        </div>
                        <div class="step-card-visual">
                            <div class="v-countdown-box">
                                <span class="v-countdown-label">Sisa Waktu Kritis</span>
                                <span class="v-countdown-digits">03:42:18</span>
                            </div>
                        </div>
                    </div>

                    <!-- Step: Selesai -->
                    <div class="step-apple-card">
                        <div class="step-card-content">
                            <h3 class="step-title">Perbarui Status Tanpa Hambatan</h3>
                            <p class="step-desc">Perbarui status tugas dari Rencana ke Sedang Dikerjakan hingga Tuntas. Statistik ketuntasan beban belajar Anda terakumulasi secara instan.</p>
                        </div>
                        <div class="step-card-visual">
                            <div class="v-progress-box">
                                <span class="v-stat-num">80%</span>
                                <span class="v-stat-sub">Ketuntasan Semester Ini</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

    </main>

    <!-- Footer -->
    <footer class="apple-master-footer" role="contentinfo">
        <div class="site-container">
            <div class="footer-top-row">
                <div class="footer-brand-pane">
                    <div class="footer-logo">
                        <div class="dock-brand-icon" style="width: 26px; height: 26px;">
                            <img src="assets/images/logo-app.png" alt="TaskTrack" class="dock-brand-img" width="26" height="26">
                        </div>
                        <span class="footer-brand-name"><?= $app_name ?></span>
                    </div>
                    <p class="footer-tagline">Pusat kendali alur tugas &amp; tenggat perkuliahan mahasiswa dengan standar aksesibilitas web WCAG 2.1 AA.</p>
                    <div class="footer-system-pill">
                        <span>Semua modul berjalan normal &bull; Versi 1.0</span>
                    </div>
                </div>

                <div class="footer-links-grid">
                    <div class="footer-col">
                        <span class="footer-col-title">Navigasi Halaman</span>
                        <ul class="footer-link-list">
                            <li><a href="#hero">Ikhtisar Utama</a></li>
                            <li><a href="#workflow">Alur Kerja</a></li>
                        </ul>
                    </div>
                    <div class="footer-col">
                        <span class="footer-col-title">Aplikasi</span>
                        <ul class="footer-link-list">
                            <li><a href="dashboard">Dashboard Demo</a></li>
                            <li><a href="login">Masuk Akun</a></li>
                            <li><a href="login?tab=register">Daftar Akun Baru</a></li>
                        </ul>
                    </div>
                    <div class="footer-col">
                        <span class="footer-col-title">Fokus Akademik</span>
                        <ul class="footer-link-list">
                            <li><span class="footer-static-item">Semester Genap 2026</span></li>
                            <li><span class="footer-static-item">Integrasi Moodle / LMS</span></li>
                            <li><span class="footer-static-item">Penyimpanan Offline</span></li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="footer-bottom-bar">
                <div class="footer-copy">
                    &copy; <?= date('Y') ?> <?= $app_name ?>. Dirancang khusus untuk mahasiswa Indonesia.
                </div>
            </div>
        </div>
    </footer>

    <script>
        // Theme toggle & multi-pill persistence (Dark / Light / Ronova)
        const THEMES = ['dark', 'light', 'ronova'];
        const themeBtn = document.getElementById('btn-theme-toggle');
        const themePills = document.querySelectorAll('.dock-theme-pill');
        const html = document.documentElement;

        function applyTheme(theme) {
            const valid = THEMES.includes(theme) ? theme : 'dark';
            html.setAttribute('data-theme', valid);
            localStorage.setItem('tasktrack_theme', valid);
            themePills.forEach(pill => {
                const isActive = pill.getAttribute('data-set-theme') === valid;
                pill.classList.toggle('active', isActive);
                pill.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            });
        }

        let savedTheme = localStorage.getItem('tasktrack_theme') || 'dark';
        applyTheme(savedTheme);

        if (themeBtn) {
            themeBtn.addEventListener('click', () => {
                const current = html.getAttribute('data-theme') || 'dark';
                const currentIndex = THEMES.indexOf(current);
                const next = THEMES[(currentIndex + 1) % THEMES.length];
                applyTheme(next);
            });
        }

        themePills.forEach(pill => {
            pill.addEventListener('click', () => {
                const target = pill.getAttribute('data-set-theme');
                if (target) applyTheme(target);
            });
        });

        // Mobile dock navigation drawer toggle
        const dockMobileBtn = document.getElementById('btn-dock-mobile-toggle');
        const dockMobileMenu = document.getElementById('dock-mobile-menu');
        if (dockMobileBtn && dockMobileMenu) {
            dockMobileBtn.addEventListener('click', () => {
                const isHidden = dockMobileMenu.hidden;
                dockMobileMenu.hidden = !isHidden;
                dockMobileBtn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
            });

            // Close mobile menu when link is clicked
            dockMobileMenu.querySelectorAll('a').forEach(link => {
                link.addEventListener('click', () => {
                    dockMobileMenu.hidden = true;
                    dockMobileBtn.setAttribute('aria-expanded', 'false');
                });
            });
        }

        // Real-time ticking countdown in hero tile
        (function initCountdown() {
            let totalSeconds = 3 * 3600 + 42 * 60 + 18; // 03:42:18
            const clockEl = document.getElementById('hero-countdown-clock');
            if (!clockEl) return;

            setInterval(() => {
                if (totalSeconds > 0) {
                    totalSeconds--;
                    const h = String(Math.floor(totalSeconds / 3600)).padStart(2, '0');
                    const m = String(Math.floor((totalSeconds % 3600) / 60)).padStart(2, '0');
                    const s = String(totalSeconds % 60).padStart(2, '0');
                    clockEl.textContent = `${h}:${m}:${s}`;
                }
            }, 1000);
        })();

        // Command tab switcher demo interaction
        const tabs = document.querySelectorAll('.cmd-pill');
        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                tabs.forEach(t => {
                    t.classList.remove('active');
                    t.setAttribute('aria-selected', 'false');
                });
                tab.classList.add('active');
                tab.setAttribute('aria-selected', 'true');
            });
        });

        // Global keyboard shortcut: Alt + D -> Dashboard
        window.addEventListener('keydown', (e) => {
            if (e.altKey && (e.key === 'd' || e.key === 'D')) {
                window.location.href = 'dashboard';
            }
        });
    </script>
</body>

</html>
