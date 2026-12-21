<?php
/** Daily notification archival and 12-month cleanup. Run from CLI only. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/Setting.php';
$db = Database::getInstance();
$setting = new Setting();
$notification = new Notification();
$owners = $db->query('SELECT DISTINCT user_id FROM notifications')->fetchAll(PDO::FETCH_COLUMN);
$exportDir = ROOT_PATH . '/storage/notification_exports';
$archived = 0; $deleted = 0; $exported = 0;
foreach ($owners as $ownerRaw) {
    $ownerId = (int)$ownerRaw;
    if ($ownerId <= 0) continue;
    $days = (int)$setting->getOwnerNotification($ownerId, 'retention_days', '90');
    $archived += $notification->archiveExpiredForOwner($ownerId, $days);
    $expired = $db->query(
        "SELECT n.id,n.event_key,n.title,n.message,n.machine_id,m.name AS device_name,n.created_at,n.read_at,n.archived_at FROM notifications n LEFT JOIN machines m ON m.id=n.machine_id
         WHERE n.user_id=:uid AND n.archived_at IS NOT NULL AND n.archived_at < DATE_SUB(NOW(), INTERVAL 12 MONTH)
         ORDER BY n.id ASC", [':uid'=>$ownerId]
    )->fetchAll();
    if (!$expired) continue;
    $exportEnabled = $setting->getOwnerNotification($ownerId, 'export_before_delete', '0') === '1';
    if ($exportEnabled) {
        if (!is_dir($exportDir) && !mkdir($exportDir, 0750, true) && !is_dir($exportDir)) throw new RuntimeException('Unable to create private notification export directory.');
        $deny = $exportDir . '/.htaccess';
        if (!file_exists($deny)) file_put_contents($deny, "Require all denied\n");
        $index = $exportDir . '/index.html';
        if (!file_exists($index)) file_put_contents($index, '');
        $path = $exportDir . '/owner_' . $ownerId . '_' . date('Y-m') . '.csv';
        $handle = fopen($path, 'ab');
        if (!$handle) throw new RuntimeException('Unable to write notification export file.');
        if (filesize($path) === 0) fputcsv($handle, ['id','event_key','title','message','machine_id','device_name','created_at','read_at','archived_at']);
        foreach ($expired as $row) fputcsv($handle, $row);
        fclose($handle);
        $exported += count($expired);
    }
    $deleted += (int)$db->query(
        "DELETE FROM notifications WHERE user_id=:uid AND archived_at IS NOT NULL AND archived_at < DATE_SUB(NOW(), INTERVAL 12 MONTH)",
        [':uid'=>$ownerId]
    )->rowCount();
}
echo sprintf("Notification retention complete: %d archived, %d deleted, %d exported.\n", $archived, $deleted, $exported);
