<?php
/**
 * TaskTrack - Discord Webhook Notification Service
 * Mendukung pengiriman pengingat tugas kuliah melalui Discord Webhook (Rich Embed).
 */

require_once __DIR__ . '/database.php';

/**
 * Pastikan kolom discord_webhook_url dan discord_notification_enabled tersedia
 */
function initDiscordSchema(): void
{
    static $schemaChecked = false;
    if ($schemaChecked) {
        return;
    }

    try {
        $pdo = Database::getInstance();
        $checkUserCol = $pdo->query("
            SELECT COUNT(*)
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'discord_webhook_url'
        ")->fetchColumn();

        if ((int)$checkUserCol === 0) {
            $pdo->exec("ALTER TABLE users ADD COLUMN discord_webhook_url VARCHAR(255) NULL AFTER email");
            $pdo->exec("ALTER TABLE users ADD COLUMN discord_notification_enabled TINYINT(1) DEFAULT 1 AFTER discord_webhook_url");
        }

        $checkTaskCol = $pdo->query("
            SELECT COUNT(*)
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'tasks'
              AND COLUMN_NAME = 'last_discord_reminder_at'
        ")->fetchColumn();

        if ((int)$checkTaskCol === 0) {
            $pdo->exec("ALTER TABLE tasks ADD COLUMN last_discord_reminder_at TIMESTAMP NULL AFTER due_date");
        }

        $schemaChecked = true;
    } catch (Throwable $e) {
        error_log('[TaskTrack Discord Schema Init Error] ' . $e->getMessage());
    }
}

/**
 * Validasi ketat URL Discord Webhook (Anti-SSRF)
 */
function validateDiscordWebhookUrl(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return null;
    }

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }

    $pattern = '#^https://(discord\.com|discordapp\.com|canary\.discord\.com|ptb\.discord\.com)/api/webhooks/\d+/[A-Za-z0-9_-]+$#';
    if (!preg_match($pattern, $url)) {
        return null;
    }

    return $url;
}

/**
 * Kirim payload JSON ke Discord Webhook URL
 */
function sendDiscordWebhook(string $webhookUrl, array $payload): array
{
    $validUrl = validateDiscordWebhookUrl($webhookUrl);
    if (!$validUrl) {
        return [
            'success' => false,
            'message' => 'URL Webhook Discord tidak valid. Pastikan diawali https://discord.com/api/webhooks/...'
        ];
    }

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);

    $ch = curl_init($validUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    if ($curlError) {
        error_log("[Discord Webhook Error] {$curlError}");
        return [
            'success' => false,
            'message' => 'Gagal menghubungi server Discord: ' . $curlError
        ];
    }

    if ($httpCode >= 200 && $httpCode < 300) {
        return [
            'success' => true,
            'message' => 'Notifikasi Discord berhasil dikirim!'
        ];
    }

    $decoded = json_decode((string)$response, true);
    $errMsg = $decoded['message'] ?? "Discord mengembalikan status HTTP {$httpCode}";
    return [
        'success' => false,
        'message' => "Gagal mengirim ke Discord: {$errMsg}"
    ];
}

/**
 * Buat Rich Embed Discord untuk pengingat tugas kuliah
 */
function buildDiscordTaskEmbed(array $task, string $userName): array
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

    $color = 0x5865F2; // Discord Blurple
    if ($priority === 'HIGH') $color = 0xF43F5E;
    if ($priority === 'MEDIUM') $color = 0xF59E0B;
    if ($priority === 'LOW') $color = 0x38BDF8;

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'tasktrack.my.id';
    $scriptDir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
    $dashboardUrl = "{$scheme}://{$host}{$scriptDir}/dashboard";

    $fields = [
        ['name' => '📚 Mata Kuliah', 'value' => $course, 'inline' => true],
        ['name' => '⚡ Prioritas', 'value' => $priority, 'inline' => true],
        ['name' => '⏰ Batas Waktu', 'value' => "{$deadlineFormatted}\n({$countdownText})", 'inline' => false],
    ];

    if (!empty($instructions)) {
        $snippet = mb_substr($instructions, 0, 200);
        if (mb_strlen($instructions) > 200) $snippet .= '...';
        $fields[] = ['name' => '📋 Catatan', 'value' => $snippet, 'inline' => false];
    }

    if (!empty($lmsUrl) && filter_var($lmsUrl, FILTER_VALIDATE_URL)) {
        $fields[] = ['name' => '🔗 Link Tugas / LMS', 'value' => $lmsUrl, 'inline' => false];
    }

    return [
        'username' => 'TaskTrack Pengingat',
        'content' => "🔔 Halo **{$userName}**, ada pengingat tugas kuliah untukmu!",
        'embeds' => [
            [
                'title' => "📝 {$title}",
                'url' => $dashboardUrl,
                'color' => $color,
                'fields' => $fields,
                'footer' => ['text' => 'TaskTrack Productivity Studio'],
                'timestamp' => gmdate('c')
            ]
        ]
    ];
}

/**
 * Pindai tugas aktif (< 24 jam) dan kirim pengingat otomatis ke Discord Webhook
 */
function checkAndSendDueDiscordReminders(?int $specificUserId = null): array
{
    initDiscordSchema();
    $pdo = Database::getInstance();

    $userSql = "
        SELECT id, username, discord_webhook_url, discord_notification_enabled
        FROM users
        WHERE discord_notification_enabled = 1
          AND discord_webhook_url IS NOT NULL
          AND discord_webhook_url != ''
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
        $uid = (int)$user['id'];
        $webhookUrl = trim((string)($user['discord_webhook_url'] ?? ''));
        if (!validateDiscordWebhookUrl($webhookUrl)) {
            continue;
        }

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
              AND (t.last_discord_reminder_at IS NULL OR t.last_discord_reminder_at < DATE_SUB(NOW(), INTERVAL 12 HOUR))
            ORDER BY t.due_date ASC
            LIMIT 5
        ";
        $stmtTasks = $pdo->prepare($taskSql);
        $stmtTasks->execute(['uid' => $uid]);
        $dueTasks = $stmtTasks->fetchAll(PDO::FETCH_ASSOC);

        foreach ($dueTasks as $task) {
            $payload = buildDiscordTaskEmbed($task, $user['username'] ?? 'Mahasiswa');
            $res = sendDiscordWebhook($webhookUrl, $payload);
            if ($res['success']) {
                $upd = $pdo->prepare("UPDATE tasks SET last_discord_reminder_at = NOW() WHERE id = :tid");
                $upd->execute(['tid' => $task['id']]);
                $sentCount++;
                $notifiedTasks[] = [
                    'task_id' => $task['id'],
                    'task_title' => $task['title']
                ];
            }
        }
    }

    return [
        'sent_count' => $sentCount,
        'tasks_notified' => $notifiedTasks
    ];
}
