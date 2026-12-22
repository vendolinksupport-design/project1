<?php
/**
 * ============================================================
 * VendoLink  Setting Model
 * ============================================================
 *
 * Key-value configuration store using the `settings` table.
 *
 * @package VendoLink
 * @version 1.0
 */

require_once __DIR__ . '/../config/database.php';

class Setting
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Get a setting value by key.
     *
     * @param string $key
     * @param string|null $default Fallback value if setting key does not exist
     * @return string|null
     */
    public function get(string $key, ?string $default = null): ?string
    {
        $row = $this->db->query(
            'SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1',
            [$key]
        )->fetch();

        return $row ? $row['setting_value'] : $default;
    }

    public function getOwnerNotification(int $ownerId, string $key, ?string $default = null): ?string
    {
        if ($ownerId <= 0) return $this->get($key, $default);
        return $this->get('owner_' . $ownerId . '_' . $key, $this->get($key, $default));
    }

    public function saveOwnerNotifications(int $ownerId, array $map): void
    {
        if ($ownerId <= 0) throw new InvalidArgumentException('A valid owner is required to save notification preferences.');
        foreach ($map as $key => $value) {
            $this->set('owner_' . $ownerId . '_' . (string)$key, (string)$value, 'Owner notification preference');
        }
    }

    /**
     * Get multiple settings by keys as an associative array.
     *
     * @param array $keys List of setting keys
     * @param array $defaults Default key => value map
     * @return array [setting_key => setting_value]
     */
    public function getMany(array $keys, array $defaults = []): array
    {
        $result = $defaults;
        if (empty($keys)) return $result;

        $in   = implode(',', array_fill(0, count($keys), '?'));
        $rows = $this->db->query(
            "SELECT setting_key, setting_value FROM settings WHERE setting_key IN ({$in})",
            $keys
        )->fetchAll();

        foreach ($rows as $row) {
            $result[$row['setting_key']] = $row['setting_value'];
        }

        return $result;
    }

    /**
     * Set or insert a setting value by key.
     *
     * @param string $key
     * @param string $value
     * @param string|null $description
     * @return bool
     */
    public function set(string $key, string $value, ?string $description = null): bool
    {
        $row = $this->db->query(
            'SELECT id FROM settings WHERE setting_key = ? LIMIT 1',
            [$key]
        )->fetch();

        if ($row) {
            $this->db->query(
                'UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?',
                [$value, $key]
            );
        } else {
            $this->db->query(
                'INSERT INTO settings (setting_key, setting_value, description, created_at, updated_at)
                 VALUES (?, ?, ?, NOW(), NOW())',
                [$key, $value, $description ?? 'System preference']
            );
        }
        return true;
    }

    /**
     * Batch save an associative array of key => value settings.
     *
     * @param array $map
     * @return void
     */
    public function saveMany(array $map): void
    {
        foreach ($map as $key => $value) {
            $this->set((string)$key, (string)$value);
        }
    }

    /**
     * Check whether owner quiet hours are active using the system's local timezone.
     * Supports overnight spans such as 22:00 to 06:00.
     */
    public function isQuietHoursActive(int $ownerId, ?int $nowTs = null): bool
    {
        if ($this->getOwnerNotification($ownerId, 'quiet_hours_enabled', '0') !== '1') {
            return false;
        }
        $from = trim((string)$this->getOwnerNotification($ownerId, 'quiet_hours_from', '22:00'));
        $to   = trim((string)$this->getOwnerNotification($ownerId, 'quiet_hours_to', '06:00'));
        if (!preg_match('/^(\d{2}):(\d{2})$/', $from, $mFrom) || !preg_match('/^(\d{2}):(\d{2})$/', $to, $mTo)) {
            return false;
        }
        $fromMin = ((int)$mFrom[1]) * 60 + (int)$mFrom[2];
        $toMin   = ((int)$mTo[1]) * 60 + (int)$mTo[2];
        if ($fromMin === $toMin) {
            return false;
        }
        $ts = $nowTs ?? time();
        $curMin = ((int)date('H', $ts)) * 60 + (int)date('i', $ts);

        if ($fromMin < $toMin) {
            return $curMin >= $fromMin && $curMin < $toMin;
        }
        return $curMin >= $fromMin || $curMin < $toMin;
    }
}
