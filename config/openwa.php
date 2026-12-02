<?php
/**
 * TaskTrack - OpenWA WhatsApp Notification Gateway Service
 * Integrasi dengan OpenWA (https://github.com/rmyndharis/OpenWA)
 * 
 * Mendukung:
 * - Format nomor telepon internasional (08xx / 628xx -> 628xx@c.us)
 * - Pengiriman pesan teks via REST endpoint OpenWA: POST /api/sessions/{sessionId}/messages/send-text
 * - Header autentikasi X-API-Key
 * - Format pesan pengingat tugas berstruktur rapi
 */

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/security.php';

/**
 * Pastikan kolom phone_number dan wa_notification_enabled tersedia di tabel users
 */
function initWhatsAppSchema(): void
{
    static $schemaChecked = false;
    if ($schemaChecked) {
        return;
    }

    try {
        $pdo = Database::getInstance();
        $check = $pdo->query("
            SELECT COUNT(*) 
            FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() 
              AND TABLE_NAME = 'users' 
              AND COLUMN_NAME = 'phone_number'
        ")->fetchColumn();

        if ((int)$check === 0) {
            $pdo->exec("ALTER TABLE users ADD COLUMN phone_number VARCHAR(20) NULL AFTER email");
            $pdo->exec("ALTER TABLE users ADD COLUMN wa_notification_enabled TINYINT(1) DEFAULT 1 AFTER phone_number");
        }

        $checkGroupCol = $pdo->query("
            SELECT COUNT(*) 
            FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() 
              AND TABLE_NAME = 'users' 
              AND COLUMN_NAME = 'wa_target_type'
        ")->fetchColumn();

        if ((int)$checkGroupCol === 0) {
            $pdo->exec("ALTER TABLE users ADD COLUMN wa_target_type VARCHAR(10) DEFAULT 'personal' AFTER wa_notification_enabled");
            $pdo->exec("ALTER TABLE users ADD COLUMN wa_group_id VARCHAR(60) NULL AFTER wa_target_type");
            $pdo->exec("ALTER TABLE users ADD COLUMN wa_group_name VARCHAR(150) NULL AFTER wa_group_id");
        }

        $checkTaskReminderCol = $pdo->query("
            SELECT COUNT(*) 
            FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() 
              AND TABLE_NAME = 'tasks' 
              AND COLUMN_NAME = 'last_wa_reminder_at'
        ")->fetchColumn();

        if ((int)$checkTaskReminderCol === 0) {
            $pdo->exec("ALTER TABLE tasks ADD COLUMN last_wa_reminder_at TIMESTAMP NULL AFTER due_date");
        }

        $schemaChecked = true;
    } catch (Throwable $e) {
        error_log('[TaskTrack OpenWA Schema Init Error] ' . $e->getMessage());
    }
}

/**
 * Dapatkan konfigurasi OpenWA dari Environment (.env)
 */
function getOpenWAConfig(): array
{
    $baseUrl = getenv('OPENWA_BASE_URL') ?: ($_ENV['OPENWA_BASE_URL'] ?? 'https://wa.tasktrack.my.id');
    $apiKey = getenv('OPENWA_API_KEY') ?: ($_ENV['OPENWA_API_KEY'] ?? '');
    $sessionId = getenv('OPENWA_SESSION_ID') ?: ($_ENV['OPENWA_SESSION_ID'] ?? 'default');

    return [
        'base_url' => rtrim($baseUrl, '/'),
        'api_key' => trim($apiKey),
        'session_id' => trim($sessionId) ?: 'default'
    ];
}

/**
 * Bangun header HTTP standar OpenWA termasuk X-API-Key bila dikonfigurasi
 */
function buildOpenWaHeaders(array $config, array $extra = []): array
{
    $headers = array_merge(['Accept: application/json'], $extra);
    if (!empty($config['api_key'])) {
        $headers[] = "X-API-Key: {$config['api_key']}";
    }
    return $headers;
}

/**
 * Periksa apakah pengguna memiliki hak akses ke layanan WhatsApp Gateway.
 * Sesuai kebijakan sistem, notifikasi WhatsApp hanya dibuka khusus untuk akun pemilik / administrator.
 * Pengguna umum diarahkan untuk menggunakan Notifikasi Telegram.
 *
 * @param int|string $userId ID Pengguna
 * @return bool
 */
function isWhatsAppAllowedForUser($userId): bool
{
    $uid = (int)$userId;
    if ($uid <= 0) {
        return false;
    }

    try {
        $pdo = Database::getInstance();
        $stmt = $pdo->prepare("SELECT id, email, role FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $uid]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return false;
        }

        // 1. Role admin selalu memiliki izin akses gateway WhatsApp
        if (isset($user['role']) && $user['role'] === 'admin') {
            return true;
        }

        // 2. Email pemilik yang dikonfigurasi di .env (default: dzakirdzakwan9@gmail.com)
        $ownerEmail = getenv('WHATSAPP_OWNER_EMAIL') ?: ($_ENV['WHATSAPP_OWNER_EMAIL'] ?? 'dzakirdzakwan9@gmail.com');
        if (!empty($ownerEmail) && strcasecmp(trim((string)($user['email'] ?? '')), trim($ownerEmail)) === 0) {
            return true;
        }

        return false;
    } catch (Throwable $e) {
        error_log('[TaskTrack isWhatsAppAllowedForUser Error] ' . $e->getMessage());
        return false;
    }
}

/**
 * Normalisasi nomor telepon atau JID Grup ke format WhatsApp OpenWA/Baileys
 *
 * @param string $phone Nomor telepon (08xx / 628xx) atau Group JID (...@g.us)
 * @return string|null JID WhatsApp atau null jika format tidak valid
 */
function formatWhatsAppJid(string $phone): ?string
{
    $phone = trim($phone);
    if (empty($phone)) {
        return null;
    }

    // Jika target adalah JID grup WhatsApp (@g.us), pertahankan langsung
    if (str_ends_with($phone, '@g.us') || str_contains($phone, '@g.us')) {
        return $phone;
    }

    // Bersihkan karakter non-digit
    $digits = preg_replace('/\D/', '', $phone);

    if (empty($digits)) {
        return null;
    }

    // Ubah awalan 08xx -> 628xx
    if (strpos($digits, '08') === 0) {
        $digits = '62' . substr($digits, 1);
    }
    // Ubah awalan 8xx -> 628xx
    elseif (strpos($digits, '8') === 0) {
        $digits = '62' . $digits;
    }

    // Minimal 10 digit, maksimal 16 digit untuk nomor telepon internasional
    if (strlen($digits) < 10 || strlen($digits) > 16) {
        return null;
    }

    return "{$digits}@c.us";
}

/**
 * Ambil status koneksi gateway WhatsApp dan QR Code (jika menunggu scan)
 *
 * @return array ['success' => bool, 'connection' => string, 'user' => ?string, 'qr_data_url' => ?string, 'message' => string]
 */
function fetchWhatsAppGatewayStatus(): array
{
    $config = getOpenWAConfig();
    $endpoint = "{$config['base_url']}/api/status";

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, buildOpenWaHeaders($config));
    curl_setopt($ch, CURLOPT_TIMEOUT, 4);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    if ($curlError) {
        return [
            'success' => false,
            'connection' => 'OFFLINE',
            'user' => null,
            'qr_data_url' => null,
            'message' => 'Gateway WhatsApp offline (Port 2785 tidak merespons).'
        ];
    }

    $decoded = json_decode((string)$response, true);
    if ($httpCode >= 200 && $httpCode < 300 && isset($decoded['connection'])) {
        return [
            'success' => true,
            'connection' => $decoded['connection'], // CONNECTED, SCAN_QR, INITIALIZING, DISCONNECTED
            'user' => $decoded['user'] ?? null,
            'qr_data_url' => $decoded['qr_data_url'] ?? null,
            'message' => 'Status gateway berhasil diambil.'
        ];
    }

    return [
        'success' => false,
        'connection' => 'ERROR',
        'user' => null,
        'qr_data_url' => null,
        'message' => 'Format respons status gateway tidak valid.'
    ];
}

/**
 * Putus sesi / Logout dari gateway WhatsApp
 *
 * @return array ['success' => bool, 'message' => string]
 */
function disconnectWhatsAppGateway(): array
{
    $config = getOpenWAConfig();
    $endpoint = "{$config['base_url']}/api/logout";

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, buildOpenWaHeaders($config, ['Content-Type: application/json']));
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    if ($curlError) {
        return ['success' => false, 'message' => 'Gagal menghubungi gateway: ' . $curlError];
    }

    $decoded = json_decode((string)$response, true);
    return [
        'success' => ($httpCode >= 200 && $httpCode < 300),
        'message' => $decoded['message'] ?? 'Perintah putus sesi telah dikirim.'
    ];
}

/**
 * Ambil daftar grup WhatsApp yang diikuti akun dari Gateway
 *
 * @return array ['success' => bool, 'message' => string, 'groups' => array]
 */
function fetchWhatsAppGroups(): array
{
    $config = getOpenWAConfig();
    $endpoint = "{$config['base_url']}/api/groups";

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, buildOpenWaHeaders($config));
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    if ($curlError) {
        return [
            'success' => false,
            'message' => 'Tidak dapat terhubung ke WhatsApp Gateway: ' . $curlError,
            'groups' => []
        ];
    }

    $decoded = json_decode((string)$response, true);
    if ($httpCode >= 200 && $httpCode < 300 && isset($decoded['data'])) {
        return [
            'success' => true,
            'message' => 'Berhasil memuat daftar grup WhatsApp.',
            'groups' => $decoded['data']
        ];
    }

    return [
        'success' => false,
        'message' => $decoded['message'] ?? 'Gagal memuat grup WhatsApp dari gateway.',
        'groups' => []
    ];
}

/**
 * Kirim pesan teks ke nomor WhatsApp melalui OpenWA REST API
 * Endpoint: POST {base_url}/api/sessions/{sessionId}/messages/send-text
 *
 * @param string $phone Nomor WhatsApp tujuan (08... / 628...)
 * @param string $message Isi pesan teks
 * @return array ['success' => bool, 'message' => string, 'details' => mixed]
 */
function sendOpenWAMessage(string $phone, string $message): array
{
    $jid = formatWhatsAppJid($phone);
    if (!$jid) {
        return [
            'success' => false,
            'message' => 'Format nomor WhatsApp tidak valid. Gunakan format nomor ponsel Indonesia (contoh: 081234567890).'
        ];
    }

    $config = getOpenWAConfig();
    $endpoint = "{$config['base_url']}/api/sessions/{$config['session_id']}/messages/send-text";

    $payload = [
        'chatId' => $jid,
        'text' => $message
    ];
    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);

    $headers = [
        'Content-Type: application/json',
        'Accept: application/json'
    ];
    if (!empty($config['api_key'])) {
        $headers[] = "X-API-Key: {$config['api_key']}";
    }

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 12);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    if ($curlError) {
        error_log("[OpenWA Connection Error] {$curlError} (Target: {$endpoint})");
        return [
            'success' => false,
            'message' => "Tidak dapat terhubung ke server OpenWA di {$config['base_url']}. Pastikan gateway OpenWA sedang aktif.",
            'details' => [
                'curl_error' => $curlError,
                'target_url' => $endpoint,
                'payload' => $payload
            ]
        ];
    }

    $decoded = json_decode((string)$response, true);

    if ($httpCode >= 200 && $httpCode < 300) {
        return [
            'success' => true,
            'message' => 'Notifikasi WhatsApp berhasil dikirimkan ke nomor ponsel Anda!',
            'details' => $decoded ?? $response
        ];
    }

    $errMsg = $decoded['message'] ?? ($decoded['error'] ?? "OpenWA mengembalikan status HTTP {$httpCode}");
    return [
        'success' => false,
        'message' => "Gagal mengirim pesan WhatsApp: {$errMsg}",
        'details' => [
            'http_code' => $httpCode,
            'response' => $decoded ?? $response
        ]
    ];
}

/**
 * Format pesan teks pengingat tugas kuliah untuk WhatsApp (Mendukung Pribadi & Grup)
 *
 * @param array $task Data tugas (title, course, due_date, priority, description, lms_url)
 * @param string $userName Nama mahasiswa atau nama grup
 * @param bool $isGroup Apakah target pengiriman adalah grup WhatsApp
 * @return string Pesan teks berformat WhatsApp markdown (*bold*, _italic_)
 */
function buildTaskReminderMessage(array $task, string $userName, bool $isGroup = false): string
{
    $title = trim($task['title'] ?? 'Tugas Kuliah');
    $course = trim($task['category_name'] ?? ($task['course'] ?? 'Umum'));
    $priority = strtoupper(trim($task['priority'] ?? 'MEDIUM'));
    $instructions = trim($task['description'] ?? ($task['instructions'] ?? ''));
    $lmsUrl = trim($task['lms_url'] ?? '');

    $dueDate = $task['due_date'] ?? ($task['deadline'] ?? '');
    $deadlineFormatted = 'Belum ditentukan';
    $countdownText = 'Segera';

    if (!empty($dueDate)) {
        $dueNorm = trim((string)$dueDate);
        if (strlen($dueNorm) === 10 || substr($dueNorm, 11, 8) === '00:00:00') {
            $dueNorm = substr($dueNorm, 0, 10) . ' 23:59:00';
        } else {
            $dueNorm = str_replace('T', ' ', $dueNorm);
        }
        $ts = strtotime($dueNorm);
        if ($ts !== false) {
            $deadlineFormatted = date('d M Y, H:i', $ts);
            $diff = $ts - time();
            if ($diff <= 0) {
                $countdownText = '⚠️ SUDAH LEWAT TENGGAT';
            } elseif ($diff < 86400) {
                $hours = max(1, (int)floor($diff / 3600));
                $countdownText = "🔥 SISA {$hours} JAM LAGI";
            } else {
                $days = (int)round($diff / 86400);
                $countdownText = "⏳ Sisa {$days} hari";
            }
        }
    }

    $prioIcon = '🟡';
    if ($priority === 'HIGH') $prioIcon = '🔴';
    if ($priority === 'LOW') $prioIcon = '🟢';

    $msg = "🔔 *PENGINGAT TUGAS - TaskTrack*\n";
    $msg .= "━━━━━━━━━━━━━━━━━━━━\n";
    if ($isGroup) {
        $msg .= "Halo *Rekan-rekan Mahasiswa*, berikut pengingat tugas kuliah untuk kelompok/kelas:\n\n";
    } else {
        $msg .= "Halo *{$userName}*, ada tugas kuliah yang perlu kamu selesaikan:\n\n";
    }
    $msg .= "📝 *Tugas:* {$title}\n";
    $msg .= "📚 *Mata Kuliah:* {$course}\n";
    $msg .= "⏰ *Batas Waktu:* {$deadlineFormatted} ({$countdownText})\n";
    $msg .= "⚡ *Prioritas:* {$prioIcon} {$priority}\n";

    if (!empty($lmsUrl) && filter_var($lmsUrl, FILTER_VALIDATE_URL)) {
        $msg .= "🔗 *Link Tugas:* {$lmsUrl}\n";
    }

    if (!empty($instructions)) {
        $snippet = mb_substr($instructions, 0, 150);
        if (mb_strlen($instructions) > 150) $snippet .= '...';
        $msg .= "\n📋 *Catatan:* _{$snippet}_\n";
    }

    $msg .= "\n━━━━━━━━━━━━━━━━━━━━\n";
    $msg .= "💡 Buka dashboard untuk kelola tugasmu:\n";
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'tasktrack.my.id';
    $scriptDir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
    $msg .= "👉 {$scheme}://{$host}{$scriptDir}/dashboard";

    return $msg;
}

/**
 * Pindai tugas aktif yang memiliki tenggat <= 24 jam dan kirimkan pengingat otomatis ke WhatsApp
 * Mencegah spam dengan hanya mengirim jika belum pernah dikirim dalam 12 jam terakhir.
 *
 * @param int|null $specificUserId Jika null, periksa semua user aktif
 * @return array ['sent_count' => int, 'tasks_notified' => array]
 */
function checkAndSendDueTaskReminders(?int $specificUserId = null): array
{
    initWhatsAppSchema();
    $pdo = Database::getInstance();

    $userSql = "
        SELECT id, username, phone_number, wa_notification_enabled, wa_target_type, wa_group_id, wa_group_name 
        FROM users 
        WHERE wa_notification_enabled = 1
    ";
    $params = [];
    if ($specificUserId !== null) {
        $userSql .= " AND id = :uid";
        $params['uid'] = $specificUserId;
    }

    $stmtUsers = $pdo->prepare($userSql);
    $stmtUsers->execute($params);
    $users = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);

    $sentCount = 0;
    $notifiedTasks = [];

    foreach ($users as $user) {
        $userId = (int)$user['id'];
        $targetType = $user['wa_target_type'] ?? 'personal';
        $isGroup = ($targetType === 'group' && !empty($user['wa_group_id']));
        $destination = $isGroup ? $user['wa_group_id'] : ($user['phone_number'] ?? '');

        if (empty($destination)) {
            continue;
        }

        // Cari tugas aktif (status != 'done') yang jatuh tempo dalam rentang <= 24 jam ke depan
        // atau baru lewat hari ini (<= 12 jam yang lalu)
        // dan belum pernah dikirim pengingat dalam 12 jam terakhir
        $taskSql = "
            SELECT t.id, t.title, t.description, t.status, t.priority, t.due_date, t.lms_url, 
                   c.name as category_name
            FROM tasks t
            LEFT JOIN categories c ON t.category_id = c.id
            WHERE t.user_id = :uid
              AND t.status != 'done'
              AND t.due_date IS NOT NULL
              AND t.due_date <= DATE_ADD(NOW(), INTERVAL 24 HOUR)
              AND t.due_date >= DATE_SUB(NOW(), INTERVAL 12 HOUR)
              AND (t.last_wa_reminder_at IS NULL OR t.last_wa_reminder_at < DATE_SUB(NOW(), INTERVAL 12 HOUR))
            ORDER BY t.due_date ASC
            LIMIT 5
        ";
        $stmtTasks = $pdo->prepare($taskSql);
        $stmtTasks->execute(['uid' => $userId]);
        $dueTasks = $stmtTasks->fetchAll(PDO::FETCH_ASSOC);

        foreach ($dueTasks as $task) {
            $displayName = $isGroup ? ($user['wa_group_name'] ?? 'Grup') : ($user['username'] ?? 'Mahasiswa');
            $message = buildTaskReminderMessage($task, $displayName, $isGroup);

            $sendResult = sendOpenWAMessage($destination, $message);
            if ($sendResult['success']) {
                $updateStmt = $pdo->prepare("UPDATE tasks SET last_wa_reminder_at = NOW() WHERE id = :tid");
                $updateStmt->execute(['tid' => $task['id']]);

                $sentCount++;
                $notifiedTasks[] = [
                    'task_id' => $task['id'],
                    'task_title' => $task['title'],
                    'destination' => $destination,
                    'is_group' => $isGroup
                ];
            }
        }
    }

    return [
        'sent_count' => $sentCount,
        'tasks_notified' => $notifiedTasks
    ];
}
