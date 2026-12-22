<?php
/**
 * ============================================================
 * VendoLink — Notification Data Model
 * ============================================================
 *
 * Manages database persistence, retrieval, unread tracking,
 * and delivery of operational alerts, hardware warnings,
 * and maintenance notices.
 *
 * @package VendoLink
 * @version 2.5
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/Setting.php';

class Notification
{
    private static bool $schemaChecked = false;
    private Database $db;
    private Setting $setting;

    public static function cleanDisplayText(string $text): string
    {
        $cleaned = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2300}-\x{23FF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}\x{1F3FB}-\x{1F3FF}]/u', '', $text);
        return trim(preg_replace('/[ \t]{2,}/', ' ', (string)$cleaned));
    }

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->setting = new Setting();
        $this->ensureSchema();
    }

    private function ensureSchema(): void
    {
        if (self::$schemaChecked) return;
        $pdo = $this->db->getConnection();
        $columns = [];
        foreach ($pdo->query('SHOW COLUMNS FROM notifications')->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[$column['Field']] = true;
        }
        $indexes = [];
        foreach ($pdo->query('SHOW INDEX FROM notifications')->fetchAll(PDO::FETCH_ASSOC) as $index) $indexes[$index['Key_name']] = true;
        $alter = [];
        if (!isset($columns['event_key'])) $alter[] = "ADD COLUMN event_key VARCHAR(50) NULL AFTER machine_id";
        if (!isset($columns['severity'])) $alter[] = "ADD COLUMN severity VARCHAR(20) NULL AFTER category";
        if (!isset($columns['gpio_pin'])) $alter[] = "ADD COLUMN gpio_pin VARCHAR(16) NULL AFTER severity";
        if (!isset($columns['archived_at'])) $alter[] = "ADD COLUMN archived_at DATETIME NULL AFTER read_at";
        if (!isset($indexes['idx_notif_user_archive'])) $alter[] = 'ADD INDEX idx_notif_user_archive (user_id, archived_at, created_at)';
        if ($alter) {
            $pdo->exec('ALTER TABLE notifications ' . implode(', ', $alter));
            $pdo->exec("UPDATE notifications SET event_key = CASE
                WHEN LOWER(title) LIKE '%offline%' THEN 'machine_offline'
                WHEN LOWER(title) LIKE '%online%' THEN 'machine_online'
                WHEN LOWER(title) LIKE '%float%' THEN 'float_sensor_activated'
                WHEN LOWER(title) LIKE '%water%' AND LOWER(title) LIKE '%low%' THEN 'water_low'
                WHEN LOWER(title) LIKE '%water%' THEN 'water_refilled'
                WHEN LOWER(title) LIKE '%soap%' AND LOWER(title) LIKE '%low%' THEN 'soap_low'
                WHEN LOWER(title) LIKE '%soap%' THEN 'soap_refilled'
                WHEN LOWER(title) LIKE '%coin%' THEN 'coin_received'
                WHEN LOWER(title) LIKE '%wash%' OR LOWER(title) LIKE '%transaction%' THEN 'wash_completed'
                ELSE 'activity' END WHERE event_key IS NULL");
            $pdo->exec("UPDATE notifications SET severity = CASE WHEN is_critical = 1 OR category = 'critical' OR type = 'danger' THEN 'alert' ELSE 'activity' END WHERE severity IS NULL");
            $pdo->exec("UPDATE notifications SET title = CASE
                WHEN LOWER(title) LIKE '%offline%' THEN 'Machine Offline'
                WHEN LOWER(title) LIKE '%online%' THEN 'Machine Online'
                WHEN LOWER(title) LIKE '%float%' OR (LOWER(title) LIKE '%water%' AND LOWER(title) LIKE '%low%') THEN 'Water Level Low'
                WHEN LOWER(title) LIKE '%water%' AND (LOWER(title) LIKE '%restor%' OR LOWER(title) LIKE '%reservoir%') THEN 'Water Tank Refilled'
                WHEN LOWER(title) LIKE '%soap%' AND LOWER(title) LIKE '%low%' THEN 'Soap Level Low'
                WHEN LOWER(title) LIKE '%soap%' AND (LOWER(title) LIKE '%restor%' OR LOWER(title) LIKE '%reservoir%') THEN 'Soap Tank Refilled'
                WHEN LOWER(title) LIKE '%coin%' THEN 'Coin Received'
                WHEN LOWER(title) LIKE '%wash%' OR LOWER(title) LIKE '%transaction%' THEN 'Wash Completed'
                ELSE title END");
        }
        self::$schemaChecked = true;
    }

    /**
     * Create a new system notification / alert with de-duplication
     * and preference-aware notification/email routing.
     *
     * @param array $data
     * @return array Created notification data
     */
    public function create(array $data): array
    {
        $userId     = (int)($data['user_id'] ?? 0);
        $machineId  = !empty($data['machine_id']) ? (int)$data['machine_id'] : null;
        $category   = $data['category'] ?? 'system';
        $type       = $data['type'] ?? 'info';
        $title      = trim($data['title'] ?? '');
        $message    = trim($data['message'] ?? '');
        // Keep notification copy consistent with the text-only dashboard style.
        $title = self::cleanDisplayText($title);
        $message = self::cleanDisplayText($message);
        $icon       = $data['icon'] ?? 'bi-bell';
        $badge      = $data['badge'] ?? 'Alert';
        $isCritical = !empty($data['is_critical']) ? 1 : 0;
        $actionLink = $data['action_link'] ?? null;
        $skipDedup  = !empty($data['skip_dedup']);
        $skipEmail  = !empty($data['skip_email']);
        $eventKey = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($data['event_key'] ?? self::eventKeyFromTitle($title))));
        $severity = strtolower((string)($data['severity'] ?? (in_array($eventKey, ['machine_offline', 'water_low', 'soap_low', 'float_sensor_activated'], true) ? 'alert' : 'activity')));
        if (!in_array($severity, ['alert', 'activity'], true)) $severity = 'activity';
        $gpioPin = isset($data['gpio_pin']) ? (string)$data['gpio_pin'] : null;
        $eventTimestamp = date(DATE_ATOM);

        if ($userId <= 0 || empty($title) || empty($message)) {
            return ['success' => false, 'error' => 'user_id, title, and message are required.'];
        }

        // 1. De-duplication: Check if identical unread alert exists within the last 10 minutes
        if (!$skipDedup) {
            $existing = $this->db->query(
                "SELECT id, created_at FROM notifications
                 WHERE user_id = :uid 
                   AND (machine_id = :mid OR (machine_id IS NULL AND :mid2 IS NULL))
                   AND category = :cat 
                   AND title = :title 
                   AND message = :message
                   AND is_read = 0
                   AND created_at >= (NOW() - INTERVAL 10 MINUTE)
                 ORDER BY id DESC LIMIT 1",
                [
                    ':uid'   => $userId,
                    ':mid'   => $machineId,
                    ':mid2'  => $machineId,
                    ':cat'   => $category,
                    ':title' => $title,
                    ':message' => $message,
                ]
            )->fetch();

            if ($existing) {
                return [
                    'success'       => true,
                    'id'            => (int)$existing['id'],
                    'is_duplicate'  => true,
                    'message'       => 'Duplicate alert suppressed cleanly.',
                ];
            }
        }

        // 2. Insert into database
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare(
            "INSERT INTO notifications 
                (user_id, machine_id, event_key, severity, gpio_pin, category, type, title, message, icon, badge, is_critical, action_link, is_read, archived_at, created_at, updated_at)
             VALUES 
                (:user_id, :machine_id, :event_key, :severity, :gpio_pin, :category, :type, :title, :message, :icon, :badge, :is_critical, :action_link, 0, NULL, NOW(), NOW())"
        );

        $stmt->execute([
            ':user_id'     => $userId,
            ':machine_id'  => $machineId,
            ':event_key'   => $eventKey,
            ':severity'    => $severity,
            ':gpio_pin'    => $gpioPin,
            ':category'    => $category,
            ':type'        => $type,
            ':title'       => $title,
            ':message'     => $message,
            ':icon'        => $icon,
            ':badge'       => $badge,
            ':is_critical' => $isCritical,
            ':action_link' => $actionLink,
        ]);

        $notificationId = (int)$pdo->lastInsertId();

        // 3. Apply master and event-level delivery preferences.
        $eventEmailEnabled = $this->setting->getOwnerNotification($userId, 'notif_' . $eventKey . '_email', '1') === '1';
        if ($eventKey === 'water_low') {
            $eventEmailEnabled = $eventEmailEnabled || $this->setting->getOwnerNotification($userId, 'notif_float_sensor_activated_email', '1') === '1';
        }
        $emailEnabled = $this->setting->getOwnerNotification($userId, 'email_notif_enabled', '1') === '1' && $eventEmailEnabled;

        if ($emailEnabled && !$skipEmail) {
            $userRow = $this->db->query(
                "SELECT email, full_name FROM users WHERE id = :id LIMIT 1",
                [':id' => $userId]
            )->fetch();

            if ($userRow && !empty($userRow['email'])) {
                $recipientEmail = $userRow['email'];
                $recipientName  = $userRow['full_name'] ?? 'VendoLink Owner';

                $eventId = hash('sha256', implode('|', [$notificationId, $eventTimestamp, $userId, $category, $title]));
                $subject = "[VendoLink Alert • {$eventTimestamp}] {$title}";
                $htmlBody = $this->buildAlertEmailBody($recipientName, $title, $message, $isCritical, $badge, $eventTimestamp, $eventId);
                send_alert_email_async($recipientEmail, $subject, $htmlBody, $eventId);
            }
        }

        return [
            'success'       => true,
            'id'            => $notificationId,
            'user_id'       => $userId,
            'title'         => $title,
            'category'      => $category,
            'is_duplicate'  => false,
        ];
    }

    public static function eventKeyFromTitle(string $title): string
    {
        $title = strtolower($title);
        if (str_contains($title, 'offline')) return 'machine_offline';
        if (str_contains($title, 'float')) return 'float_sensor_activated';
        if (str_contains($title, 'online')) return 'machine_online';
        if (str_contains($title, 'water')) return str_contains($title, 'low') ? 'water_low' : 'water_refilled';
        if (str_contains($title, 'soap')) return str_contains($title, 'low') ? 'soap_low' : 'soap_refilled';
        if (str_contains($title, 'coin')) return 'coin_received';
        if (str_contains($title, 'wash') || str_contains($title, 'transaction') || str_contains($title, 'sale completed')) return 'wash_completed';
        return 'activity';
    }

    /**
     * Get paginated notifications for an owner with category filtering.
     *
     * @param int    $ownerId
     * @param string $filter 'all', 'critical', 'hardware', 'maintenance'
     * @param int    $limit
     * @param int    $offset
     * @return array
     */
    public function getForOwner(int $ownerId, string $filter = 'all', int $limit = 15, int $offset = 0, array $extraFilters = []): array
    {
        $where = ["n.user_id = :uid", "n.category != 'financial'", "n.archived_at IS NULL"];
        $params = [':uid' => $ownerId];

        if (in_array($filter, ['unread', 'new'], true)) {
            $where[] = "n.is_read = 0";
        } elseif (in_array($filter, ['critical', 'important', 'alerts'], true)) {
            $where[] = "(n.severity = 'alert' OR n.category = 'critical' OR n.is_critical = 1)";
        } elseif (in_array($filter, ['hardware', 'logs', 'system_logs', 'system'], true)) {
            $where[] = "(n.category = 'hardware' OR n.category = 'system')";
        } elseif ($filter === 'maintenance') {
            $where[] = "n.category = 'maintenance'";
        } elseif ($filter === 'activity') {
            $where[] = "(n.severity = 'activity' OR (n.severity IS NULL AND n.category IN ('hardware','system') AND n.is_critical = 0 AND n.type != 'danger'))";
        }

        $search = trim((string)($extraFilters['search'] ?? ''));
        if ($search !== '') { $where[] = '(n.title LIKE :search_title OR n.message LIKE :search_message OR m.name LIKE :search_machine)'; $params[':search_title'] = '%' . $search . '%'; $params[':search_message'] = '%' . $search . '%'; $params[':search_machine'] = '%' . $search . '%'; }
        $date = (string)($extraFilters['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $where[] = 'DATE(n.created_at) = :filter_date'; $params[':filter_date'] = $date; }
        $machineId = (int)($extraFilters['machine'] ?? 0);
        if ($machineId > 0) { $where[] = 'n.machine_id = :filter_machine'; $params[':filter_machine'] = $machineId; }
        $beforeId = (int)($extraFilters['before_id'] ?? 0);
        if ($beforeId > 0) { $where[] = 'n.id < :before_id'; $params[':before_id'] = $beforeId; }

        $whereClause = implode(' AND ', $where);
        $limit  = max(1, (int)$limit);
        $offset = max(0, (int)$offset);

        $sql = "SELECT n.id, n.user_id, n.machine_id, n.event_key, n.severity, n.gpio_pin, m.name AS machine_name, n.category, n.type, n.title, n.message, n.icon, n.badge, n.is_critical, n.action_link, n.is_read, n.read_at, n.created_at
                FROM notifications n LEFT JOIN machines m ON m.id = n.machine_id
                WHERE {$whereClause}
                ORDER BY n.created_at DESC, n.id DESC
                LIMIT {$limit} OFFSET {$offset}";

        $rows = $this->db->query($sql, $params)->fetchAll();

        foreach ($rows as &$r) {
            $r['title'] = self::cleanDisplayText((string)$r['title']);
            $r['message'] = self::cleanDisplayText((string)$r['message']);
            $r['formatted_time'] = $this->formatTime($r['created_at']);
            $date = date('Y-m-d', strtotime($r['created_at']));
            $r['day_label'] = $date === date('Y-m-d') ? 'Today' : ($date === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('F j, Y', strtotime($r['created_at'])));
        }

        return $rows;
    }

    /**
     * Get total notification count for an owner and filter.
     *
     * @param int    $ownerId
     * @param string $filter
     * @return int
     */
    public function getTotalCount(int $ownerId, string $filter = 'all', array $extraFilters = []): int
    {
        $where = ["n.user_id = :uid", "n.category != 'financial'", "n.archived_at IS NULL"];
        $params = [':uid' => $ownerId];

        if (in_array($filter, ['unread', 'new'], true)) {
            $where[] = "n.is_read = 0";
        } elseif (in_array($filter, ['critical', 'important', 'alerts'], true)) {
            $where[] = "(n.severity = 'alert' OR n.category = 'critical' OR n.is_critical = 1)";
        } elseif (in_array($filter, ['hardware', 'logs', 'system_logs', 'system'], true)) {
            $where[] = "(n.category = 'hardware' OR n.category = 'system')";
        } elseif ($filter === 'maintenance') {
            $where[] = "n.category = 'maintenance'";
        } elseif ($filter === 'activity') {
            $where[] = "(n.severity = 'activity' OR (n.severity IS NULL AND n.category IN ('hardware','system') AND n.is_critical = 0 AND n.type != 'danger'))";
        }

        $search = trim((string)($extraFilters['search'] ?? ''));
        if ($search !== '') { $where[] = '(n.title LIKE :search_title OR n.message LIKE :search_message OR m.name LIKE :search_machine)'; $params[':search_title'] = '%' . $search . '%'; $params[':search_message'] = '%' . $search . '%'; $params[':search_machine'] = '%' . $search . '%'; }
        $date = (string)($extraFilters['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $where[] = 'DATE(n.created_at) = :filter_date'; $params[':filter_date'] = $date; }
        $machineId = (int)($extraFilters['machine'] ?? 0);
        if ($machineId > 0) { $where[] = 'n.machine_id = :filter_machine'; $params[':filter_machine'] = $machineId; }
        $beforeId = (int)($extraFilters['before_id'] ?? 0);
        if ($beforeId > 0) { $where[] = 'n.id < :before_id'; $params[':before_id'] = $beforeId; }

        $whereClause = implode(' AND ', $where);
        $row = $this->db->query(
            "SELECT COUNT(*) as cnt FROM notifications n LEFT JOIN machines m ON m.id = n.machine_id WHERE {$whereClause}",
            $params
        )->fetch();

        return (int)($row['cnt'] ?? 0);
    }

    /**
     * Get unread notifications count for an owner.
     *
     * @param int $ownerId
     * @return int
     */
    public function getUnreadCount(int $ownerId): int
    {
        $row = $this->db->query(
            "SELECT COUNT(*) as cnt FROM notifications WHERE user_id = :uid AND archived_at IS NULL AND is_read = 0 AND category != 'financial'",
            [':uid' => $ownerId]
        )->fetch();

        return (int)($row['cnt'] ?? 0);
    }

    /**
     * Get 3 KPI summary counts for the owner dashboard.
     *
     * @param int $ownerId
     * @return array
     */
    public function getSummaryCounts(int $ownerId): array
    {
        $sql = "SELECT
                    SUM(CASE WHEN archived_at IS NULL AND category != 'financial' THEN 1 ELSE 0 END) as total,
                    SUM(CASE WHEN archived_at IS NULL AND category != 'financial' AND is_read = 0 THEN 1 ELSE 0 END) as unread,
                    SUM(CASE WHEN archived_at IS NULL AND category != 'financial' AND (severity = 'alert' OR category = 'critical' OR is_critical = 1) THEN 1 ELSE 0 END) as alerts,
                    SUM(CASE WHEN archived_at IS NULL AND category != 'financial' AND (severity = 'activity' OR (severity IS NULL AND category IN ('hardware','system') AND is_critical = 0 AND type != 'danger')) THEN 1 ELSE 0 END) as events,
                    SUM(CASE WHEN archived_at IS NULL AND category != 'financial' AND (category = 'critical' OR is_critical = 1) THEN 1 ELSE 0 END) as critical,
                    SUM(CASE WHEN archived_at IS NULL AND category != 'financial' AND (category = 'hardware' OR category = 'system') THEN 1 ELSE 0 END) as hardware
                FROM notifications
                WHERE user_id = :uid AND category != 'financial'";

        $row = $this->db->query($sql, [':uid' => $ownerId])->fetch();

        return [
            'total'    => (int)($row['total'] ?? 0),
            'unread'   => (int)($row['unread'] ?? 0),
            'alerts'   => (int)($row['alerts'] ?? 0),
            'events'   => (int)($row['events'] ?? 0),
            'critical' => (int)($row['critical'] ?? 0),
            'hardware' => (int)($row['hardware'] ?? 0),
        ];
    }

    public function getHistoryForOwner(int $ownerId, array $filters = [], int $limit = 25, int $offset = 0): array
    {
        $where = ['n.user_id = :uid', 'n.archived_at IS NOT NULL'];
        $params = [':uid' => $ownerId];
        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $where[] = '(n.title LIKE :title OR n.message LIKE :message OR m.name LIKE :machine_name)';
            $params[':title'] = '%' . $search . '%'; $params[':message'] = '%' . $search . '%'; $params[':machine_name'] = '%' . $search . '%';
        }
        $from = (string)($filters['date_from'] ?? '');
        $to = (string)($filters['date_to'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'n.created_at >= :date_from'; $params[':date_from'] = $from . ' 00:00:00'; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'n.created_at < DATE_ADD(:date_to, INTERVAL 1 DAY)'; $params[':date_to'] = $to; }
        $machineId = (int)($filters['machine'] ?? 0);
        if ($machineId > 0) { $where[] = 'n.machine_id = :machine_id'; $params[':machine_id'] = $machineId; }
        $limit = max(1, min(100, $limit)); $offset = max(0, $offset);
        return $this->db->query(
            'SELECT n.id,n.machine_id,n.event_key,n.severity,n.gpio_pin,n.title,n.message,n.icon,n.type,n.is_critical,n.is_read,n.read_at,n.created_at,n.archived_at,m.name AS machine_name
             FROM notifications n LEFT JOIN machines m ON m.id=n.machine_id WHERE ' . implode(' AND ', $where) .
            " ORDER BY n.created_at DESC,n.id DESC LIMIT {$limit} OFFSET {$offset}", $params
        )->fetchAll();
    }

    public function getHistoryCountForOwner(int $ownerId, array $filters = []): int
    {
        $where = ['n.user_id = :uid', 'n.archived_at IS NOT NULL']; $params = [':uid' => $ownerId];
        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') { $where[] = '(n.title LIKE :title OR n.message LIKE :message OR m.name LIKE :machine_name)'; $params[':title'] = '%' . $search . '%'; $params[':message'] = '%' . $search . '%'; $params[':machine_name'] = '%' . $search . '%'; }
        foreach (['date_from' => 'from', 'date_to' => 'to'] as $key => $label) {
            $value = (string)($filters[$key] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $where[] = $label === 'from' ? 'n.created_at >= :date_from' : 'n.created_at < DATE_ADD(:date_to, INTERVAL 1 DAY)';
                $params[':' . $key] = $label === 'from' ? $value . ' 00:00:00' : $value;
            }
        }
        $machineId = (int)($filters['machine'] ?? 0);
        if ($machineId > 0) { $where[] = 'n.machine_id = :machine_id'; $params[':machine_id'] = $machineId; }
        $row = $this->db->query('SELECT COUNT(*) FROM notifications n LEFT JOIN machines m ON m.id=n.machine_id WHERE ' . implode(' AND ', $where), $params)->fetchColumn();
        return (int)$row;
    }

    public function archiveExpiredForOwner(int $ownerId, int $retentionDays): int
    {
        $retentionDays = max(30, min(365, $retentionDays));
        $stmt = $this->db->query(
            "UPDATE notifications SET archived_at = NOW(), updated_at = NOW()
             WHERE user_id = :uid AND archived_at IS NULL AND created_at < DATE_SUB(NOW(), INTERVAL {$retentionDays} DAY)
               AND category != 'financial'
               AND NOT (is_read = 0 AND (is_critical = 1 OR category = 'critical' OR event_key IN ('machine_offline','water_low','soap_low','float_sensor_activated'))) ",
            [':uid' => $ownerId]
        );
        return $stmt->rowCount();
    }

    /**
     * Get recent notifications formatted for the topnav dropdown.
     *
     * @param int $ownerId
     * @param int $limit
     * @return array
     */
    public function getRecentDropdown(int $ownerId, int $limit = 5): array
    {
        $items = $this->getForOwner($ownerId, 'all', $limit, 0);

        if (empty($items)) {
            return [
                [
                    'id'     => 0,
                    'icon'   => 'bi-shield-check',
                    'type'   => 'success',
                    'text'   => 'Welcome to VendoLink — System Ready',
                    'time'   => 'Just now',
                    'unread' => false,
                ]
            ];
        }

        $dropdown = [];
        foreach ($items as $item) {
            $dropdown[] = [
                'id'     => (int)$item['id'],
                'icon'   => $item['icon'],
                'type'   => $item['type'],
                'text'   => $item['title'],
                'time'   => $item['formatted_time'],
                'unread' => empty($item['is_read']),
            ];
        }

        return $dropdown;
    }

    /**
     * Mark all notifications as read for a specific owner.
     *
     * @param int $ownerId
     * @return int Number of updated records
     */
    public function markAllAsRead(int $ownerId): int
    {
        $stmt = $this->db->query(
            "UPDATE notifications SET is_read = 1, read_at = NOW(), updated_at = NOW() 
             WHERE user_id = :uid AND archived_at IS NULL AND is_read = 0 AND category != 'financial'",
            [':uid' => $ownerId]
        );

        return $stmt->rowCount();
    }

    /**
     * Mark a single notification as read for a specific owner.
     *
     * @param int $id
     * @param int $ownerId
     * @return bool
     */
    public function markAsRead(int $id, int $ownerId): bool
    {
        $stmt = $this->db->query(
            "UPDATE notifications SET is_read = 1, read_at = NOW(), updated_at = NOW() 
             WHERE id = :id AND user_id = :uid",
            [':id' => $id, ':uid' => $ownerId]
        );

        return $stmt->rowCount() > 0;
    }

    public function delete(int $id, int $ownerId): bool
    {
        $stmt = $this->db->query('DELETE FROM notifications WHERE id = :id AND user_id = :uid', [':id' => $id, ':uid' => $ownerId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Format timestamp cleanly for UI cards.
     */
    private function formatTime(string $timestamp): string
    {
        $time = strtotime($timestamp);
        if (!$time) return $timestamp;

        $diff = time() - $time;
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . 'm ago';

        $today = strtotime('today');
        if ($time >= $today) {
            return date('g:i A', $time);
        }

        $yesterday = strtotime('yesterday');
        if ($time >= $yesterday) {
            return 'Yesterday, ' . date('g:i A', $time);
        }

        return date('M j, Y g:i A', $time);
    }

    /**
     * Build standard HTML email alert body.
     */
    private function buildAlertEmailBody(string $name, string $title, string $message, int $isCritical, string $badge, string $eventTimestamp, string $eventId): string
    {
        $accentColor = $isCritical ? '#ef4444' : '#f59e0b';
        $badgeBg     = $isCritical ? 'rgba(239, 68, 68, 0.2)' : 'rgba(245, 158, 11, 0.2)';

        return '
        <div style="background-color: #0b1329; color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; padding: 24px; border-radius: 12px; max-width: 600px; margin: 0 auto; border: 1px solid #1e293b;">
            <div style="border-bottom: 1px solid #1e293b; padding-bottom: 16px; margin-bottom: 20px;">
                <h2 style="color: #38bdf8; margin: 0; font-size: 20px; font-weight: 700; letter-spacing: -0.02em;">VendoLink Telemetry Alert</h2>
                <p style="color: #94a3b8; font-size: 13px; margin: 4px 0 0 0;">Real-time operational monitoring system</p>
            </div>
            <div style="background-color: #0f172a; border-left: 4px solid ' . $accentColor . '; border-radius: 6px; padding: 18px; margin-bottom: 20px;">
                <span style="display: inline-block; background: ' . $badgeBg . '; color: ' . $accentColor . '; font-size: 11px; font-weight: 700; text-transform: uppercase; padding: 2px 8px; border-radius: 4px; margin-bottom: 8px;">' . htmlspecialchars($badge) . '</span>
                <h3 style="color: #ffffff; margin: 4px 0 8px 0; font-size: 16px; font-weight: 600;">' . htmlspecialchars($title) . '</h3>
                <p style="color: #cbd5e1; font-size: 14px; line-height: 1.5; margin: 0;">' . nl2br(htmlspecialchars($message)) . '</p>
                <p style="color: #94a3b8; font-size: 12px; margin: 14px 0 0;">Generated: ' . htmlspecialchars($eventTimestamp) . '<br>Event ID: ' . htmlspecialchars($eventId) . '</p>
            </div>
            <div style="text-align: center; margin-bottom: 20px;">
                <a href="' . BASE_URL . '/dashboard/alerts.php" style="display: inline-block; background-color: #0284c7; color: #ffffff; text-decoration: none; font-weight: 600; font-size: 13px; padding: 10px 20px; border-radius: 6px;">Open VendoLink Notifications Center</a>
            </div>
            <div style="border-top: 1px solid #1e293b; padding-top: 14px; text-align: center;">
                <p style="color: #64748b; font-size: 11px; margin: 0;">This is an automated operational notification sent to ' . htmlspecialchars($name) . '. You can manage alert settings in Owner Notifications preferences.</p>
            </div>
        </div>';
    }
}
