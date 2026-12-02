<?php
/**
 * TaskTrack - API Endpoint: Telegram Notification Service
 * Menggunakan Telegram Bot API resmi
 * 
 * Mendukung:
 * - Dapatkan preferensi Chat ID Telegram (get_settings)
 * - Simpan preferensi Chat ID (save_settings)
 * - Kirim pesan uji coba (send_test)
 * - Kirim pengingat tugas tertentu (send_reminder)
 * - Cek dan kirim pengingat otomatis tenggat < 24 jam (check_due_reminders)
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

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/telegram.php';
require_once __DIR__ . '/../models/TaskModel.php';

// Route Guard: Fail-Closed (Wajib Login)
$userId = getCurrentUserId();
if (!$userId) {
    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'message' => 'Autentikasi diperlukan untuk mengakses layanan notifikasi Telegram.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

initTelegramSchema();

$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$rawInput = file_get_contents('php://input');
$inputData = [];
if (!empty($rawInput)) {
    $parsed = json_decode($rawInput, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) {
        $inputData = $parsed;
    }
}
if (empty($inputData) && !empty($_POST)) {
    $inputData = $_POST;
}

// OWASP A01:2025 CSRF Protection: Verifikasi token pada seluruh request mutasi (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => 'Validasi CSRF Token gagal. Silakan muat ulang halaman untuk memperbarui token keamanan sesi Anda.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

try {
    $pdo = Database::getInstance();

    // 0. Cek Informasi Bot Telegram
    if ($action === 'get_bot_info') {
        $botInfo = fetchTelegramBotInfo();
        echo json_encode([
            'status' => 'success',
            'data' => $botInfo
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 1. Dapatkan preferensi Telegram pengguna (get_settings)
    if ($action === 'get_settings' || ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($action))) {
        $stmt = $pdo->prepare("
            SELECT telegram_chat_id, telegram_username, telegram_notification_enabled 
            FROM users 
            WHERE id = :id 
            LIMIT 1
        ");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $botInfo = fetchTelegramBotInfo();

        echo json_encode([
            'status' => 'success',
            'data' => [
                'is_available' => true,
                'telegram_chat_id' => $row['telegram_chat_id'] ?? '',
                'telegram_username' => $row['telegram_username'] ?? '',
                'telegram_notification_enabled' => (bool)($row['telegram_notification_enabled'] ?? 1),
                'bot_info' => $botInfo
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. Simpan preferensi Telegram (save_settings)
    if ($action === 'save_settings') {
        $chatId = trim((string)($inputData['telegram_chat_id'] ?? ($inputData['chat_id'] ?? '')));
        $username = trim((string)($inputData['telegram_username'] ?? ($inputData['username'] ?? '')));
        $tgEnabled = isset($inputData['telegram_enabled']) ? ($inputData['telegram_enabled'] ? 1 : 0) : (isset($inputData['telegram_notification_enabled']) ? ($inputData['telegram_notification_enabled'] ? 1 : 0) : 1);

        // Bersihkan tanda @ pada username
        $username = ltrim($username, '@');

        // Validasi format Chat ID: biasanya berupa angka negatif (grup/channel) atau angka positif (chat pribadi)
        if (!empty($chatId) && !preg_match('/^-?\d+$/', $chatId)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Format Chat ID Telegram tidak valid. Chat ID biasanya berupa deretan angka positif atau negatif (contoh: 123456789 atau -1001234567890).'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("
            UPDATE users 
            SET telegram_chat_id = :chat_id,
                telegram_username = :username,
                telegram_notification_enabled = :enabled
            WHERE id = :id
        ");
        $stmt->execute([
            'chat_id' => $chatId ?: null,
            'username' => $username ?: null,
            'enabled' => $tgEnabled,
            'id' => $userId
        ]);

        if (isset($_SESSION['user'])) {
            $_SESSION['user']['telegram_chat_id'] = $chatId;
            $_SESSION['user']['telegram_username'] = $username;
            $_SESSION['user']['telegram_notification_enabled'] = (bool)$tgEnabled;
        }

        echo json_encode([
            'status' => 'success',
            'message' => 'Pengaturan notifikasi Telegram berhasil disimpan!',
            'data' => [
                'telegram_chat_id' => $chatId,
                'telegram_username' => $username,
                'telegram_notification_enabled' => (bool)$tgEnabled
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 3. Kirim pesan uji coba ke Telegram (send_test)
    if ($action === 'send_test') {
        // OWASP Rate Limiting: Batasi maksimal 5 uji coba per menit per sesi
        if (!checkActionRateLimit('tg_send_test', 5, 60)) {
            http_response_code(429);
            echo json_encode([
                'status' => 'error',
                'message' => 'Terlalu banyak permintaan uji coba Telegram. Harap tunggu beberapa saat sebelum mencoba lagi.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT telegram_chat_id, username 
            FROM users 
            WHERE id = :id 
            LIMIT 1
        ");
        $stmt->execute(['id' => $userId]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        $chatId = trim((string)($inputData['telegram_chat_id'] ?? ($inputData['chat_id'] ?? ($u['telegram_chat_id'] ?? ''))));
        $userName = $u['username'] ?? 'Mahasiswa';

        if (empty($chatId)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Silakan masukkan Chat ID Telegram Anda terlebih dahulu lalu klik Simpan Pengaturan.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $botInfo = fetchTelegramBotInfo();
        $botName = $botInfo['first_name'] ?? 'TaskTrack Bot';

        $testMessage = "👋 <b>Halo, " . htmlspecialchars($userName) . "!</b>\n\n" .
                       "Ini adalah pesan uji coba dari <b>TaskTrack Productivity Studio</b> via <b>{$botName}</b>.\n\n" .
                       "✅ Akun Telegram Anda telah <b>berhasil terhubung</b> dengan sistem notifikasi pengingat tugas kuliah.\n" .
                       "⏰ Anda akan menerima pemberitahuan otomatis setiap ada tugas kuliah dengan sisa waktu &lt; 24 jam.\n\n" .
                       "———————————————\n" .
                       "🚀 <i>Selamat belajar &amp; semoga produktif selalu!</i>";

        $result = sendTelegramMessage($chatId, $testMessage, 'HTML');

        http_response_code($result['success'] ? 200 : 502);
        echo json_encode([
            'status' => $result['success'] ? 'success' : 'error',
            'message' => $result['message'],
            'details' => $result['details'] ?? null
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 4. Kirim pengingat tugas tertentu ke Telegram (send_reminder)
    if ($action === 'send_reminder') {
        if (!checkActionRateLimit('tg_send_reminder', 10, 60)) {
            http_response_code(429);
            echo json_encode([
                'status' => 'error',
                'message' => 'Terlalu banyak permintaan pengiriman pengingat Telegram. Tunggu 1 menit.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $taskId = isset($inputData['task_id']) && is_numeric($inputData['task_id']) ? (int)$inputData['task_id'] : 0;
        if ($taskId <= 0) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Parameter ID tugas tidak valid.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT telegram_chat_id, username, telegram_notification_enabled 
            FROM users 
            WHERE id = :id 
            LIMIT 1
        ");
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        $chatId = trim((string)($user['telegram_chat_id'] ?? ''));
        if (empty($chatId)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Chat ID Telegram belum didaftarkan. Silakan buka Pengaturan Notifikasi untuk mengisi Chat ID Telegram Anda.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Ambil data tugas milik user tersebut (mencegah IDOR)
        $taskModel = new TaskModel();
        $task = $taskModel->getTaskById($taskId, $userId);

        if (!$task) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'Tugas tidak ditemukan atau Anda tidak memiliki akses ke tugas ini.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $displayName = $user['username'] ?? 'Mahasiswa';
        $reminderMessage = buildTaskTelegramReminderMessage($task, $displayName);
        $result = sendTelegramMessage($chatId, $reminderMessage, 'HTML');

        http_response_code($result['success'] ? 200 : 502);
        echo json_encode([
            'status' => $result['success'] ? 'success' : 'error',
            'message' => $result['success'] ? "Pengingat tugas berhasil dikirimkan ke Telegram Anda!" : $result['message'],
            'details' => $result['details'] ?? null
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 5. Cek & Kirim Pengingat Otomatis untuk tugas < 24 jam (Auto Trigger)
    if ($action === 'check_due_reminders') {
        $result = checkAndSendDueTelegramReminders($userId);
        echo json_encode([
            'status' => 'success',
            'sent_count' => $result['sent_count'],
            'notified_tasks' => $result['tasks_notified']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Aksi tidak dikenal
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => "Aksi '{$action}' tidak dikenal."
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log('[TaskTrack Telegram API Error] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Terjadi kesalahan sistem saat memproses layanan Telegram: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
