<?php
/**
 * TaskTrack - API Endpoint: Discord Webhook Notification Service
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
require_once __DIR__ . '/../config/discord.php';
require_once __DIR__ . '/../models/TaskModel.php';

$userId = getCurrentUserId();
if (!$userId) {
    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'message' => 'Autentikasi diperlukan untuk mengakses layanan notifikasi Discord.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

initDiscordSchema();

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => 'Validasi CSRF Token gagal. Silakan muat ulang halaman.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

try {
    $pdo = Database::getInstance();

    if ($action === 'get_settings' || ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($action))) {
        $stmt = $pdo->prepare("
            SELECT discord_webhook_url, discord_notification_enabled
            FROM users
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        echo json_encode([
            'status' => 'success',
            'data' => [
                'discord_webhook_url' => $row['discord_webhook_url'] ?? '',
                'discord_notification_enabled' => isset($row['discord_notification_enabled']) ? (bool)$row['discord_notification_enabled'] : true
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save_settings') {
        $rawUrl = trim((string)($inputData['discord_webhook_url'] ?? ''));
        $enabled = isset($inputData['discord_notification_enabled']) ? (bool)$inputData['discord_notification_enabled'] : true;

        $validUrl = null;
        if ($rawUrl !== '') {
            $validUrl = validateDiscordWebhookUrl($rawUrl);
            if (!$validUrl) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'URL Webhook Discord tidak valid. Gunakan link resmi https://discord.com/api/webhooks/...'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        $stmt = $pdo->prepare("
            UPDATE users
            SET discord_webhook_url = :url,
                discord_notification_enabled = :enabled
            WHERE id = :id
        ");
        $stmt->execute([
            'url' => $validUrl,
            'enabled' => $enabled ? 1 : 0,
            'id' => $userId
        ]);

        echo json_encode([
            'status' => 'success',
            'message' => 'Pengaturan notifikasi Discord berhasil disimpan.',
            'data' => [
                'discord_webhook_url' => $validUrl ?? '',
                'discord_notification_enabled' => $enabled
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'send_test') {
        if (!checkActionRateLimit('discord_send_test', 5, 60)) {
            http_response_code(429);
            echo json_encode([
                'status' => 'error',
                'message' => 'Terlalu banyak permintaan uji coba Discord. Harap tunggu sebentar.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("SELECT discord_webhook_url, username FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $userId]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        $webhookUrl = trim((string)($inputData['discord_webhook_url'] ?? ($u['discord_webhook_url'] ?? '')));
        $userName = $u['username'] ?? 'Mahasiswa';

        if (!validateDiscordWebhookUrl($webhookUrl)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Silakan masukkan URL Webhook Discord yang valid terlebih dahulu.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $payload = [
            'username' => 'TaskTrack Pengingat',
            'content' => "👋 Halo **{$userName}**! Channel Discord ini berhasil terhubung dengan **TaskTrack**.",
            'embeds' => [
                [
                    'title' => '✅ Uji Coba Notifikasi Discord Berhasil',
                    'description' => 'Pengingat tugas kuliah dengan batas waktu `< 24 jam` akan otomatis dikirim ke channel ini.',
                    'color' => 0x5865F2,
                    'footer' => ['text' => 'TaskTrack Productivity Studio'],
                    'timestamp' => gmdate('c')
                ]
            ]
        ];

        $result = sendDiscordWebhook($webhookUrl, $payload);
        http_response_code($result['success'] ? 200 : 502);
        echo json_encode([
            'status' => $result['success'] ? 'success' : 'error',
            'message' => $result['message']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'send_reminder') {
        if (!checkActionRateLimit('discord_send_reminder', 10, 60)) {
            http_response_code(429);
            echo json_encode([
                'status' => 'error',
                'message' => 'Terlalu banyak permintaan pengiriman pengingat Discord. Tunggu 1 menit.'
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

        $stmt = $pdo->prepare("SELECT discord_webhook_url, username FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        $webhookUrl = trim((string)($user['discord_webhook_url'] ?? ''));
        if (!validateDiscordWebhookUrl($webhookUrl)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'URL Webhook Discord belum diatur. Silakan buka Pengaturan -> Discord terlebih dahulu.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $taskModel = new TaskModel();
        $task = $taskModel->getTaskById($taskId, $userId);
        if (!$task) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'Tugas tidak ditemukan atau Anda tidak memiliki akses.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $payload = buildDiscordTaskEmbed($task, $user['username'] ?? 'Mahasiswa');
        $result = sendDiscordWebhook($webhookUrl, $payload);

        http_response_code($result['success'] ? 200 : 502);
        echo json_encode([
            'status' => $result['success'] ? 'success' : 'error',
            'message' => $result['message']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'check_due_reminders') {
        $scanResult = checkAndSendDueDiscordReminders((int)$userId);
        echo json_encode([
            'status' => 'success',
            'data' => $scanResult
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => "Action '{$action}' tidak dikenali."
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[TaskTrack Discord API Error] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Terjadi kesalahan internal pada layanan notifikasi Discord.'
    ], JSON_UNESCAPED_UNICODE);
}
