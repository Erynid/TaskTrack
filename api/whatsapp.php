<?php
/**
 * TaskTrack - API Endpoint: WhatsApp Notification (OpenWA Gateway)
 * Mendukung simpan preferensi (Nomor Pribadi / Grup WhatsApp), uji coba pengiriman, dan kirim pengingat tugas.
 * Security: Protected with CSRF Validation, Session Rate Limiting, and Fail-Closed Boundaries.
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
require_once __DIR__ . '/../config/openwa.php';
require_once __DIR__ . '/../models/TaskModel.php';

// Route Guard: Fail-Closed (Wajib Login)
$userId = getCurrentUserId();
if (!$userId) {
    http_response_code(401);
    echo json_encode([
        'status' => 'error',
        'message' => 'Autentikasi diperlukan untuk mengakses layanan notifikasi WhatsApp.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

initWhatsAppSchema();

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

// Access Control Guard: Batasi WhatsApp hanya untuk akun pemilik sistem
$isWaAllowed = isWhatsAppAllowedForUser($userId);
if (!$isWaAllowed) {
    if ($action === 'get_settings' || ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($action))) {
        echo json_encode([
            'status' => 'success',
            'data' => [
                'is_available' => false,
                'restricted' => true,
                'message' => 'Fitur notifikasi WhatsApp saat ini tidak tersedia untuk akun Anda (khusus akun pemilik sistem). Silakan gunakan notifikasi Telegram.',
                'phone_number' => '',
                'wa_notification_enabled' => false,
                'wa_target_type' => 'personal',
                'wa_group_id' => '',
                'wa_group_name' => ''
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Seluruh aksi mutasi dan interaksi gateway ditolak dengan penjelasan ramah
    http_response_code(403);
    echo json_encode([
        'status' => 'error',
        'code' => 403,
        'message' => 'Layanan notifikasi WhatsApp tidak tersedia untuk akun ini. Fitur ini dibatasi khusus untuk akun pemilik sistem. Silakan gunakan integrasi Notifikasi Telegram.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = Database::getInstance();

    // 0. Cek Status Gateway WhatsApp & QR Code (Terintegrasi langsung di modal settings)
    if ($action === 'get_gateway_status') {
        $statusInfo = fetchWhatsAppGatewayStatus();
        echo json_encode([
            'status' => 'success',
            'data' => $statusInfo
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Putus Sesi Gateway WhatsApp untuk menghubungkan nomor baru
    if ($action === 'disconnect_gateway') {
        $dcResult = disconnectWhatsAppGateway();
        http_response_code($dcResult['success'] ? 200 : 500);
        echo json_encode([
            'status' => $dcResult['success'] ? 'success' : 'error',
            'message' => $dcResult['message']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 1. Dapatkan daftar Grup WhatsApp yang diikuti akun
    if ($action === 'get_groups') {
        $groupsResult = fetchWhatsAppGroups();
        http_response_code($groupsResult['success'] ? 200 : 502);
        echo json_encode([
            'status' => $groupsResult['success'] ? 'success' : 'error',
            'message' => $groupsResult['message'],
            'data' => $groupsResult['groups'] ?? []
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. Dapatkan preferensi WhatsApp pengguna
    if ($action === 'get_settings' || ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($action))) {
        $stmt = $pdo->prepare("
            SELECT phone_number, wa_notification_enabled, wa_target_type, wa_group_id, wa_group_name 
            FROM users 
            WHERE id = :id 
            LIMIT 1
        ");
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        echo json_encode([
            'status' => 'success',
            'data' => [
                'phone_number' => $row['phone_number'] ?? '',
                'wa_notification_enabled' => (bool)($row['wa_notification_enabled'] ?? 1),
                'wa_target_type' => $row['wa_target_type'] ?? 'personal',
                'wa_group_id' => $row['wa_group_id'] ?? '',
                'wa_group_name' => $row['wa_group_name'] ?? ''
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 3. Simpan preferensi WhatsApp (Pribadi / Grup)
    if ($action === 'save_settings') {
        $targetType = trim((string)($inputData['target_type'] ?? ($inputData['wa_target_type'] ?? 'personal')));
        if (!in_array($targetType, ['personal', 'group'], true)) {
            $targetType = 'personal';
        }

        $phone = trim((string)($inputData['phone'] ?? ($inputData['phone_number'] ?? '')));
        $groupId = trim((string)($inputData['group_id'] ?? ($inputData['wa_group_id'] ?? '')));
        $groupName = trim((string)($inputData['group_name'] ?? ($inputData['wa_group_name'] ?? '')));
        $waEnabled = isset($inputData['wa_enabled']) ? ($inputData['wa_enabled'] ? 1 : 0) : (isset($inputData['wa_notification_enabled']) ? ($inputData['wa_notification_enabled'] ? 1 : 0) : 1);

        if ($targetType === 'personal' && !empty($phone)) {
            $jid = formatWhatsAppJid($phone);
            if (!$jid) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Format nomor WhatsApp tidak valid. Masukkan nomor ponsel aktif (contoh: 081234567890 atau 6281234567890).'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
        } elseif ($targetType === 'group' && empty($groupId)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Pilih salah satu Grup WhatsApp terlebih dahulu.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("
            UPDATE users 
            SET phone_number = :phone, 
                wa_notification_enabled = :wa_enabled,
                wa_target_type = :target_type,
                wa_group_id = :group_id,
                wa_group_name = :group_name
            WHERE id = :id
        ");
        $stmt->execute([
            'phone' => $phone ?: null,
            'wa_enabled' => $waEnabled,
            'target_type' => $targetType,
            'group_id' => $groupId ?: null,
            'group_name' => $groupName ?: null,
            'id' => $userId
        ]);

        if (isset($_SESSION['user'])) {
            $_SESSION['user']['phone_number'] = $phone;
            $_SESSION['user']['wa_notification_enabled'] = (bool)$waEnabled;
            $_SESSION['user']['wa_target_type'] = $targetType;
            $_SESSION['user']['wa_group_id'] = $groupId;
            $_SESSION['user']['wa_group_name'] = $groupName;
        }

        $targetLabel = ($targetType === 'group') ? "Grup WhatsApp '{$groupName}'" : "Nomor WhatsApp";
        echo json_encode([
            'status' => 'success',
            'message' => "Pengaturan notifikasi {$targetLabel} berhasil disimpan!",
            'data' => [
                'target_type' => $targetType,
                'phone_number' => $phone,
                'group_id' => $groupId,
                'group_name' => $groupName,
                'wa_notification_enabled' => (bool)$waEnabled
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 4. Kirim pesan uji coba (Test Notification)
    if ($action === 'send_test') {
        // OWASP A07 / A10 Rate Limiting: Batasi maksimal 5 uji coba per menit per sesi
        if (!checkActionRateLimit('wa_send_test', 5, 60)) {
            http_response_code(429);
            echo json_encode([
                'status' => 'error',
                'message' => 'Terlalu banyak permintaan uji coba WhatsApp. Harap tunggu beberapa saat sebelum mencoba lagi.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT phone_number, username, wa_target_type, wa_group_id, wa_group_name 
            FROM users 
            WHERE id = :id 
            LIMIT 1
        ");
        $stmt->execute(['id' => $userId]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        $targetType = trim((string)($inputData['target_type'] ?? ($u['wa_target_type'] ?? 'personal')));
        $userName = $u['username'] ?? 'Mahasiswa';

        if ($targetType === 'group') {
            $groupId = trim((string)($inputData['group_id'] ?? ($u['wa_group_id'] ?? '')));
            $groupName = trim((string)($inputData['group_name'] ?? ($u['wa_group_name'] ?? 'Grup WhatsApp')));
            if (empty($groupId)) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Belum ada Grup WhatsApp yang dipilih. Silakan pilih grup terlebih dahulu.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $testMessage = "👋 *Halo Semua!*\nIni adalah pesan uji coba notifikasi dari *TaskTrack* via *OpenWA* ke grup *{$groupName}*.\n\n" .
                           "✅ Grup ini telah terhubung dengan sistem pengingat tugas kuliah.\n" .
                           "⏰ Seluruh anggota grup akan menerima pengingat otomatis jika terdapat tugas dengan tenggat < 24 jam.";
            $result = sendOpenWAMessage($groupId, $testMessage);
        } else {
            $phone = trim((string)($inputData['phone'] ?? ($inputData['phone_number'] ?? ($u['phone_number'] ?? ''))));
            if (empty($phone)) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Silakan masukkan nomor WhatsApp Anda terlebih dahulu lalu klik Simpan Nomor.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $testMessage = "👋 *Halo {$userName}!* Ini adalah pesan uji coba notifikasi dari *TaskTrack* via *OpenWA*.\n\n" .
                           "✅ Nomor WhatsApp Anda telah berhasil terhubung dengan sistem pengingat tugas kuliah.\n" .
                           "⏰ Anda akan menerima pengingat otomatis jika terdapat tugas dengan tenggat < 24 jam.";
            $result = sendOpenWAMessage($phone, $testMessage);
        }

        $testSuccessMsg = ($targetType === 'group')
            ? "Pesan uji coba berhasil dikirimkan ke grup '{$groupName}'!"
            : "Pesan uji coba berhasil dikirimkan ke nomor WhatsApp Anda!";

        http_response_code($result['success'] ? 200 : 502);
        echo json_encode([
            'status' => $result['success'] ? 'success' : 'error',
            'message' => $result['success'] ? $testSuccessMsg : $result['message'],
            'details' => $result['details'] ?? null
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 5. Kirim pengingat tugas tertentu ke WhatsApp (Pribadi atau Grup)
    if ($action === 'send_reminder') {
        if (!checkActionRateLimit('wa_send_reminder', 10, 60)) {
            http_response_code(429);
            echo json_encode([
                'status' => 'error',
                'message' => 'Terlalu banyak permintaan pengiriman pengingat WhatsApp. Tunggu 1 menit.'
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

        // Ambil data user
        $stmt = $pdo->prepare("
            SELECT phone_number, username, wa_notification_enabled, wa_target_type, wa_group_id, wa_group_name 
            FROM users 
            WHERE id = :id 
            LIMIT 1
        ");
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        $targetType = $user['wa_target_type'] ?? 'personal';
        $isGroup = ($targetType === 'group' && !empty($user['wa_group_id']));
        $destination = $isGroup ? $user['wa_group_id'] : ($user['phone_number'] ?? '');

        if (empty($destination)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => $isGroup ? 'Grup WhatsApp tujuan belum dipilih.' : 'Nomor WhatsApp belum didaftarkan di pengaturan profil.'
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

        $displayName = $isGroup ? ($user['wa_group_name'] ?? 'Grup') : ($user['username'] ?? 'Mahasiswa');
        $reminderMessage = buildTaskReminderMessage($task, $displayName, $isGroup);
        $result = sendOpenWAMessage($destination, $reminderMessage);

        $reminderSuccessMsg = $isGroup
            ? "Pengingat tugas berhasil dikirimkan ke grup '{$displayName}'!"
            : "Pengingat tugas berhasil dikirimkan ke nomor WhatsApp Anda!";

        http_response_code($result['success'] ? 200 : 502);
        echo json_encode([
            'status' => $result['success'] ? 'success' : 'error',
            'message' => $result['success'] ? $reminderSuccessMsg : $result['message'],
            'details' => $result['details'] ?? null
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 6. Cek & Kirim Pengingat Otomatis untuk tugas < 24 jam (Auto Trigger)
    if ($action === 'check_due_reminders') {
        $result = checkAndSendDueTaskReminders($userId);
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
    error_log('[TaskTrack WhatsApp API Error] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Terjadi kesalahan sistem saat memproses layanan WhatsApp: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
