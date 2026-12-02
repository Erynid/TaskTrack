<?php
/**
 * TaskTrack - Automated Background Reminder Cron Job
 * Dijalankan otomatis oleh Cron Job server (Hostinger) tanpa perlu membuka browser.
 * Keamanan: Hanya dapat dieksekusi melalui PHP CLI (bukan akses HTTP publik).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Forbidden: Cron script can only run via CLI.');
}

// Pastikan timezone konsisten dengan pengguna (WITA / UTC+8)
date_default_timezone_set('Asia/Makassar');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/telegram.php';
require_once __DIR__ . '/../config/discord.php';
require_once __DIR__ . '/../config/openwa.php';

$summary = [
    'timestamp' => date('Y-m-d H:i:s'),
    'telegram_sent' => 0,
    'discord_sent' => 0,
    'whatsapp_sent' => 0,
    'errors' => []
];

try {
    $tg = checkAndSendDueTelegramReminders(null);
    $summary['telegram_sent'] = (int)($tg['sent_count'] ?? 0);
} catch (Throwable $e) {
    $summary['errors'][] = 'Telegram: ' . $e->getMessage();
    error_log('[TaskTrack Cron Telegram Error] ' . $e->getMessage());
}

try {
    $dc = checkAndSendDueDiscordReminders(null);
    $summary['discord_sent'] = (int)($dc['sent_count'] ?? 0);
} catch (Throwable $e) {
    $summary['errors'][] = 'Discord: ' . $e->getMessage();
    error_log('[TaskTrack Cron Discord Error] ' . $e->getMessage());
}

try {
    $wa = checkAndSendDueTaskReminders(null);
    $summary['whatsapp_sent'] = (int)($wa['sent_count'] ?? 0);
} catch (Throwable $e) {
    $summary['errors'][] = 'WhatsApp: ' . $e->getMessage();
    error_log('[TaskTrack Cron WhatsApp Error] ' . $e->getMessage());
}

echo json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
