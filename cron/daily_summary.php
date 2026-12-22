<?php
/**
 * ============================================================
 * VendoLink — Daily Summary Email Cron Job (8:00 PM Local Time)
 * ============================================================
 *
 * Sends one daily summary email per opted-in owner at/after 20:00
 * in the system's configured local time zone, summarizing coins
 * received and completed washes for the current day.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/Setting.php';

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$db      = Database::getInstance();
$setting = new Setting();
$today   = date('Y-m-d');
$hourNow = (int) date('G');

if ($hourNow < 20 && !in_array('--force', $argv ?? [], true)) {
    echo "Before 20:00 local time (" . date('H:i') . "). Skipping daily summary.\n";
    exit(0);
}

$owners = $db->query(
    "SELECT id, email, full_name FROM users WHERE role = 'owner' AND status = 'active' AND email IS NOT NULL AND email != ''"
)->fetchAll();

$sentCount = 0;

foreach ($owners as $owner) {
    $ownerId = (int) $owner['id'];
    if ($setting->getOwnerNotification($ownerId, 'email_notif_enabled', '1') !== '1') {
        continue;
    }
    if ($setting->getOwnerNotification($ownerId, 'daily_summary_enabled', '1') !== '1') {
        continue;
    }
    $lastSent = (string) $setting->getOwnerNotification($ownerId, 'daily_summary_last_sent_date', '');
    if ($lastSent === $today && !in_array('--force', $argv ?? [], true)) {
        continue;
    }

    $stats = $db->query(
        "SELECT COUNT(*) AS completed_washes, COALESCE(SUM(t.amount), 0) AS total_coins
         FROM transactions t
         JOIN machines m ON m.id = t.machine_id
         WHERE t.status = 'completed'
           AND DATE(t.created_at) = :today
           AND (
               m.owner_id = :oid1
               OR m.id IN (
                   SELECT m2.id FROM machines m2
                   JOIN product_keys pk ON (pk.hardware_serial = m2.machine_code OR pk.hardware_serial = m2.machine_key)
                   WHERE pk.owner_id = :oid2
               )
           )",
        [':today' => $today, ':oid1' => $ownerId, ':oid2' => $ownerId]
    )->fetch();

    $washes = (int) ($stats['completed_washes'] ?? 0);
    $coins  = (float) ($stats['total_coins'] ?? 0);
    $name   = htmlspecialchars((string) ($owner['full_name'] ?? 'Owner'), ENT_QUOTES, 'UTF-8');
    $dateLabel = date('F j, Y');
    $coinsLabel = 'PHP ' . number_format($coins, 2);

    $subject = "[VendoLink Daily Summary • {$dateLabel}] {$coinsLabel} across {$washes} completed washes";
    $html = "<div style='font-family:Inter,Arial,sans-serif;background:#0f172a;color:#e2e8f0;padding:24px;border-radius:12px;max-width:560px'>"
          . "<h2 style='margin:0 0 8px;color:#ffffff'>Daily VendoLink Summary</h2>"
          . "<p style='margin:0 0 16px;color:#94a3b8'>Hi {$name}, here is your summary for {$dateLabel} (local time):</p>"
          . "<div style='background:#1e293b;padding:16px;border-radius:8px;margin-bottom:16px'>"
          . "<p style='margin:0 0 8px'><strong>Coins Received:</strong> {$coinsLabel}</p>"
          . "<p style='margin:0'><strong>Completed Washes:</strong> {$washes}</p>"
          . "</div>"
          . "<p style='margin:0;color:#94a3b8;font-size:12px'>Manage your daily summary preference in VendoLink Settings.</p>"
          . "</div>";

    $eventId = hash('sha256', "daily_summary|{$ownerId}|{$today}");
    send_alert_email_async((string) $owner['email'], $subject, $html, $eventId);
    $setting->saveOwnerNotifications($ownerId, ['daily_summary_last_sent_date' => $today]);
    $sentCount++;
}

echo "Daily summary processed for {$sentCount} owner(s).\n";
