<?php
/**
 * TaskTrack - Telegram Bot Notification Service
 * Menggunakan Telegram Bot API resmi (https://api.telegram.org)
 * 
 * Fitur:
 * - Inisialisasi skema database otomatis (telegram_chat_id, telegram_notification_enabled)
 * - Pengiriman notifikasi berbasis Chat ID (Personal & Group Telegram)
 * - Pengingat tugas otomatis < 24 jam dengan format pesan HTML elegan
 * - Rate limiting & fail-closed security boundary
 */

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/security.php';

/**
 * Pastikan kolom telegram_chat_id dan telegram_notification_enabled tersedia di tabel users
 * serta last_telegram_reminder_at di tabel tasks.
 */
function initTelegramSchema(): void
{
    static $schemaChecked = false;
    if ($schemaChecked) {
        return;
    }

    try {
        $pdo = Database::getInstance();

        // 1. Cek kolom telegram_chat_id di tabel users
        $checkChatId = $pdo->query("
            SELECT COUNT(*) 
            FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() 
              AND TABLE_NAME = 'users' 
              AND COLUMN_NAME = 'telegram_chat_id'
        ")->fetchColumn();

        if ((int)$checkChatId === 0) {
            $pdo->exec("ALTER TABLE users ADD COLUMN telegram_chat_id VARCHAR(60) NULL AFTER phone_number");
            $pdo->exec("ALTER TABLE users ADD COLUMN telegram_username VARCHAR(100) NULL AFTER telegram_chat_id");
            $pdo->exec("ALTER TABLE users ADD COLUMN telegram_notification_enabled TINYINT(1) DEFAULT 1 AFTER telegram_username");
        }

        // 2. Cek kolom last_telegram_reminder_at di tabel tasks
        $checkTaskReminderCol = $pdo->query("
            SELECT COUNT(*) 
            FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() 
              AND TABLE_NAME = 'tasks' 
              AND COLUMN_NAME = 'last_telegram_reminder_at'
        ")->fetchColumn();

        if ((int)$checkTaskReminderCol === 0) {
            $pdo->exec("ALTER TABLE tasks ADD COLUMN last_telegram_reminder_at TIMESTAMP NULL AFTER last_wa_reminder_at");
        }

        $schemaChecked = true;
    } catch (Throwable $e) {
        error_log('[TaskTrack Telegram Schema Init Error] ' . $e->getMessage());
    }
}

/**
 * Dapatkan konfigurasi Telegram Bot dari Environment (.env)
 */
function getTelegramConfig(): array
{
    static $envLoaded = false;
    if (!$envLoaded && file_exists(__DIR__ . '/../.env')) {
        $lines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, '#') === 0) continue;
            if (strpos($line, '=') !== false) {
                list($name, $value) = explode('=', $line, 2);
                $name = trim($name);
                $value = trim($value, " \t\n\r\0\x0B\"'");
                if (function_exists('putenv')) {
                    @putenv("{$name}={$value}");
                }
                $_ENV[$name] = $value;
            }
        }
        $envLoaded = true;
    }

    $token = $_ENV['TELEGRAM_BOT_TOKEN'] ?? (getenv('TELEGRAM_BOT_TOKEN') ?: '');
    $botUsername = $_ENV['TELEGRAM_BOT_USERNAME'] ?? (getenv('TELEGRAM_BOT_USERNAME') ?: 'TaskTrackPengingat_bot');
    $apiBaseUrl = $_ENV['TELEGRAM_API_BASE_URL'] ?? (getenv('TELEGRAM_API_BASE_URL') ?: 'https://api.telegram.org');

    return [
        'bot_token' => trim($token),
        'bot_username' => ltrim(trim($botUsername), '@'),
        'api_base_url' => rtrim(trim($apiBaseUrl), '/')
    ];
}

/**
 * Cek status dan informasi bot Telegram (getMe)
 *
 * @return array ['configured' => bool, 'active' => bool, 'bot_info' => ?array, 'message' => string]
 */
function fetchTelegramBotInfo(): array
{
    $config = getTelegramConfig();
    if (empty($config['bot_token'])) {
        return [
            'configured' => false,
            'active' => false,
            'bot_username' => $config['bot_username'],
            'bot_url' => "https://t.me/{$config['bot_username']}",
            'message' => 'Token Telegram Bot belum diatur di .env (TELEGRAM_BOT_TOKEN).'
        ];
    }

    $url = "{$config['api_base_url']}/bot{$config['bot_token']}/getMe";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($curlError) {
        return [
            'configured' => true,
            'active' => false,
            'bot_username' => $config['bot_username'],
            'bot_url' => "https://t.me/{$config['bot_username']}",
            'message' => 'Gagal menghubungi Telegram Bot API: ' . $curlError
        ];
    }

    $json = json_decode((string)$response, true);
    if ($httpCode === 200 && !empty($json['ok'])) {
        $botData = $json['result'] ?? [];
        $username = $botData['username'] ?? $config['bot_username'];
        return [
            'configured' => true,
            'active' => true,
            'bot_id' => $botData['id'] ?? null,
            'first_name' => $botData['first_name'] ?? 'TaskTrack Bot',
            'bot_username' => $username,
            'bot_url' => "https://t.me/{$username}",
            'message' => 'Bot Telegram aktif dan siap digunakan.'
        ];
    }

    $errMsg = $json['description'] ?? "HTTP Code {$httpCode}";
    return [
        'configured' => true,
        'active' => false,
        'bot_username' => $config['bot_username'],
        'bot_url' => "https://t.me/{$config['bot_username']}",
        'message' => "Token Telegram tidak valid atau ditolak: {$errMsg}"
    ];
}

/**
 * Kirim pesan teks melalui Telegram Bot API
 *
 * @param string|int $chatId ID Chat atau Username Telegram penerima
 * @param string $message Pesan teks (format HTML)
 * @param string $parseMode 'HTML' atau 'Markdown'
 * @return array ['success' => bool, 'message' => string, 'details' => ?array]
 */
function sendTelegramMessage($chatId, string $message, string $parseMode = 'HTML'): array
{
    $chatId = trim((string)$chatId);
    if (empty($chatId)) {
        return [
            'success' => false,
            'message' => 'Chat ID Telegram tidak boleh kosong.'
        ];
    }

    $config = getTelegramConfig();
    if (empty($config['bot_token'])) {
        // Log pesan jika belum ada token agar pengembang dapat melihat isi pesan
        error_log("[TaskTrack Telegram Mock Send] To: {$chatId} | Message: " . strip_tags($message));
        return [
            'success' => false,
            'configured' => false,
            'message' => 'TELEGRAM_BOT_TOKEN belum dikonfigurasi di file .env. Silakan masukkan token bot Telegram Anda untuk mengaktifkan pengiriman langsung.'
        ];
    }

    $url = "{$config['api_base_url']}/bot{$config['bot_token']}/sendMessage";
    $payload = [
        'chat_id' => $chatId,
        'text' => $message,
        'parse_mode' => $parseMode,
        'disable_web_page_preview' => false
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json; charset=utf-8'
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($curlError) {
        error_log('[TaskTrack Telegram Send cURL Error] ' . $curlError);
        return [
            'success' => false,
            'message' => 'Gagal menghubungi Telegram Bot API (koneksi terputus/timeout).'
        ];
    }

    $json = json_decode((string)$response, true);
    if ($httpCode === 200 && !empty($json['ok'])) {
        return [
            'success' => true,
            'message' => 'Pesan Telegram berhasil dikirim!',
            'details' => $json['result'] ?? null
        ];
    }

    $desc = $json['description'] ?? "HTTP {$httpCode}";
    // Terjemahkan beberapa pesan error umum Telegram agar mudah dimengerti pengguna
    if (stripos($desc, 'chat not found') !== false) {
        $friendlyMessage = "Chat ID '{$chatId}' tidak ditemukan di Telegram. Pastikan Anda telah membuka bot dan mengklik tombol 'Start' (/start) terlebih dahulu.";
    } elseif (stripos($desc, 'bot was blocked by the user') !== false) {
        $friendlyMessage = "Bot Telegram diblokir oleh pengguna. Silakan buka kembali bot dan unblock/start ulang.";
    } else {
        $friendlyMessage = "Telegram API Error: {$desc}";
    }

    return [
        'success' => false,
        'message' => $friendlyMessage,
        'details' => $json
    ];
}

/**
 * Format pesan pengingat tugas kuliah khusus untuk Telegram (HTML Formatting)
 */
function buildTaskTelegramReminderMessage(array $task, string $displayName): string
{
    $title = htmlspecialchars($task['title'] ?? 'Tugas Kuliah');
    $course = htmlspecialchars($task['category_name'] ?: 'Umum / Perkuliahan');
    $priority = htmlspecialchars(ucfirst($task['priority'] ?? 'Sedang'));
    $desc = !empty($task['description']) ? htmlspecialchars(trim($task['description'])) : '';
    if (mb_strlen($desc) > 200) {
        $desc = mb_substr($desc, 0, 197) . '...';
    }

    $dueDate = $task['due_date'] ?? null;
    $dueFormatted = 'Tidak Ditentukan';
    $countdownText = 'Harap periksa batas waktu di dashboard.';

    if (!empty($dueDate)) {
        $dueNorm = trim((string)$dueDate);
        if (strlen($dueNorm) === 10 || substr($dueNorm, 11, 8) === '00:00:00') {
            $dueNorm = substr($dueNorm, 0, 10) . ' 23:59:00';
        } else {
            $dueNorm = str_replace('T', ' ', $dueNorm);
        }
        $timestamp = strtotime($dueNorm);
        $now = time();
        $diff = $timestamp - $now;

        $indoMonths = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $m = (int)date('n', $timestamp);
        $dueFormatted = date('d', $timestamp) . ' ' . $indoMonths[$m] . ' ' . date('Y', $timestamp) . ' (' . date('H:i', $timestamp) . ' WITA)';

        if ($diff <= 0) {
            $countdownText = '⚠️ <b>STATUS: SUDAH MELEWATI TENGGAT WAKTU (TERLAMBAT)!</b>';
        } else {
            $hours = floor($diff / 3600);
            $minutes = floor(($diff % 3600) / 60);
            if ($hours >= 24) {
                $days = floor($hours / 24);
                $remainingHours = $hours % 24;
                $countdownText = "⏳ <b>Sisa waktu:</b> {$days} hari {$remainingHours} jam lagi";
            } else {
                $countdownText = "🚨 <b>MENDESAK! Sisa waktu: {$hours} jam {$minutes} menit lagi!</b>";
            }
        }
    }

    $lmsUrl = trim((string)($task['lms_url'] ?? ''));
    $lmsLabel = htmlspecialchars($task['lms_label'] ?: 'Tautan LMS / E-Learning');

    $html = "🔔 <b>PENGINGAT TUGAS KULIAH — TASKTRACK</b>\n\n";
    $html .= "Halo, <b>" . htmlspecialchars($displayName) . "</b>! Ada tugas kuliah yang memerlukan perhatian Anda:\n\n";
    $html .= "📌 <b>Judul Tugas:</b> {$title}\n";
    $html .= "📚 <b>Mata Kuliah:</b> {$course}\n";
    $html .= "🎯 <b>Prioritas:</b> {$priority}\n";
    $html .= "⏰ <b>Batas Waktu:</b> {$dueFormatted}\n";
    $html .= "{$countdownText}\n";

    if (!empty($desc)) {
        $html .= "\n📝 <b>Catatan:</b>\n<i>{$desc}</i>\n";
    }

    if (!empty($lmsUrl)) {
        $html .= "\n🔗 <a href=\"" . htmlspecialchars($lmsUrl) . "\">Buka {$lmsLabel}</a>\n";
    }

    $html .= "\n———————————————\n";
    $html .= "🚀 <i>TaskTrack Productivity Studio &bull; Notifikasi Telegram</i>";

    return $html;
}

/**
 * Cek dan kirim pengingat tugas otomatis via Telegram untuk tugas dengan tenggat < 24 jam
 *
 * @param int $userId ID Pengguna yang login
 * @return array ['sent_count' => int, 'tasks_notified' => array]
 */
function checkAndSendDueTelegramReminders(int $userId): array
{
    initTelegramSchema();

    $pdo = Database::getInstance();

    // 1. Ambil data preferensi Telegram pengguna
    $stmt = $pdo->prepare("
        SELECT id, username, telegram_chat_id, telegram_notification_enabled 
        FROM users 
        WHERE id = :id 
        LIMIT 1
    ");
    $stmt->execute(['id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || empty($user['telegram_chat_id']) || empty($user['telegram_notification_enabled'])) {
        return [
            'sent_count' => 0,
            'tasks_notified' => [],
            'reason' => 'Telegram belum diaktifkan atau Chat ID belum disimpan.'
        ];
    }

    $chatId = trim((string)$user['telegram_chat_id']);
    $displayName = $user['username'] ?: 'Mahasiswa';

    // 2. Ambil tugas milik user yang belum selesai, tenggat < 24 jam (atau hari ini),
    // dan belum pernah dikirimkan pengingat dalam 24 jam terakhir
    $taskStmt = $pdo->prepare("
        SELECT t.*, c.name as category_name
        FROM tasks t
        LEFT JOIN categories c ON t.category_id = c.id
        WHERE t.user_id = :user_id
          AND t.status != 'done'
          AND t.due_date IS NOT NULL
          AND t.due_date <= DATE_ADD(CURDATE(), INTERVAL 1 DAY)
          AND (
              t.last_telegram_reminder_at IS NULL 
              OR t.last_telegram_reminder_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)
          )
        ORDER BY t.due_date ASC
        LIMIT 5
    ");
    $taskStmt->execute(['user_id' => $userId]);
    $dueTasks = $taskStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($dueTasks)) {
        return [
            'sent_count' => 0,
            'tasks_notified' => [],
            'reason' => 'Tidak ada tugas mendesak yang memerlukan pengingat baru.'
        ];
    }

    $sentCount = 0;
    $notifiedTasks = [];

    foreach ($dueTasks as $task) {
        $message = buildTaskTelegramReminderMessage($task, $displayName);
        $result = sendTelegramMessage($chatId, $message, 'HTML');

        if ($result['success']) {
            $sentCount++;
            $notifiedTasks[] = [
                'id' => $task['id'],
                'title' => $task['title']
            ];

            // Catat waktu pengiriman agar tidak spam
            $updStmt = $pdo->prepare("
                UPDATE tasks 
                SET last_telegram_reminder_at = NOW() 
                WHERE id = :id
            ");
            $updStmt->execute(['id' => $task['id']]);
        }
    }

    return [
        'sent_count' => $sentCount,
        'tasks_notified' => $notifiedTasks
    ];
}
