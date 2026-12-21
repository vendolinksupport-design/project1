<?php
/**
 * ============================================================
 * VendoLink — Machine Data Model
 * ============================================================
 *
 * Manages machine records, ESP32 telemetry, state-change heartbeats,
 * machine health status, operational activity logs, and machine alerts.
 *
 * @package VendoLink
 * @version 2.1
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/machine_status.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/Notification.php';
require_once __DIR__ . '/Setting.php';


class Machine
{
    private Database $db;
    private static ?bool $hasLiveSyncCols = null;
    private static ?bool $hasTankSensorCols = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ensureLiveSyncSchema();
        $this->ensureTankSensorSchema();
    }

    /** Prevent optional alert delivery failures from blocking machine telemetry. */
    private function createNotificationSafely(array $payload, string $context): array
    {
        try {
            $result = (new Notification())->create($payload);
        } catch (Throwable $e) {
            $result = ['success' => false, 'error' => $e->getMessage()];
        }

        if (empty($result['success'])) {
            error_log(sprintf(
                '[VendoLink][Notification] %s user=%d machine=%d: %s',
                $context,
                (int) ($payload['user_id'] ?? 0),
                (int) ($payload['machine_id'] ?? 0),
                (string) ($result['error'] ?? 'Notification creation failed.')
            ));
        }

        return $result;
    }

    /** Idempotently verify or add live coin telemetry columns on machines. */
    public static function ensureLiveSyncSchema(?Database $db = null): void
    {
        if (self::$hasLiveSyncCols !== null) {
            return;
        }
        try {
            $conn = $db ?? Database::getInstance();
            $needed = [
                'live_credit'      => "ALTER TABLE `machines` ADD COLUMN `live_credit` DECIMAL(8,2) NOT NULL DEFAULT 0.00",
                'last_coin_amount' => "ALTER TABLE `machines` ADD COLUMN `last_coin_amount` DECIMAL(8,2) NULL DEFAULT NULL",
                'last_coin_at'     => "ALTER TABLE `machines` ADD COLUMN `last_coin_at` DATETIME NULL DEFAULT NULL",
                'coin_event_seq'   => "ALTER TABLE `machines` ADD COLUMN `coin_event_seq` BIGINT UNSIGNED NOT NULL DEFAULT 0",
            ];
            $allPresent = true;
            foreach ($needed as $col => $alterSql) {
                $exists = (bool) $conn->query("SHOW COLUMNS FROM `machines` LIKE '{$col}'")->fetch();
                if (!$exists) {
                    try {
                        $conn->query($alterSql);
                    } catch (Throwable $e) {
                        $allPresent = false;
                        error_log('[VendoLink][Schema] Unable to add machines.' . $col . ': ' . $e->getMessage());
                    }
                }
            }
            self::$hasLiveSyncCols = $allPresent && (bool) $conn->query("SHOW COLUMNS FROM `machines` LIKE 'coin_event_seq'")->fetch();
        } catch (Throwable $e) {
            self::$hasLiveSyncCols = false;
            error_log('[VendoLink][Schema] Live sync schema check failed: ' . $e->getMessage());
        }
    }

    public static function hasLiveSyncSchema(): bool
    {
        self::ensureLiveSyncSchema();
        return (bool) self::$hasLiveSyncCols;
    }

    /** Ensure tank status and transition timestamp fields required by ESP32 alerts exist. */
    private function ensureTankSensorSchema(): void
    {
        if (self::$hasTankSensorCols !== null) {
            return;
        }

        $needed = [
            'water_tank_low'      => "ALTER TABLE `machines` ADD COLUMN `water_tank_low` TINYINT(1) NOT NULL DEFAULT 0",
            'soap_tank_low'       => "ALTER TABLE `machines` ADD COLUMN `soap_tank_low` TINYINT(1) NOT NULL DEFAULT 0",
            'water_tank_updated_at' => "ALTER TABLE `machines` ADD COLUMN `water_tank_updated_at` DATETIME NULL DEFAULT NULL",
            'soap_tank_updated_at'  => "ALTER TABLE `machines` ADD COLUMN `soap_tank_updated_at` DATETIME NULL DEFAULT NULL",
        ];
        $allPresent = true;

        foreach ($needed as $column => $alterSql) {
            try {
                $exists = (bool) $this->db->query("SHOW COLUMNS FROM `machines` LIKE '{$column}'")->fetch();
                if (!$exists) {
                    $this->db->query($alterSql);
                }
            } catch (Throwable $e) {
                $allPresent = false;
                error_log('[VendoLink][Schema] Unable to ensure machines.' . $column . ': ' . $e->getMessage());
            }
        }

        if ($allPresent) {
            foreach (array_keys($needed) as $column) {
                try {
                    if (!$this->db->query("SHOW COLUMNS FROM `machines` LIKE '{$column}'")->fetch()) {
                        $allPresent = false;
                    }
                } catch (Throwable $e) {
                    $allPresent = false;
                    error_log('[VendoLink][Schema] Tank column verification failed: ' . $e->getMessage());
                }
            }
        }

        self::$hasTankSensorCols = $allPresent;
    }

    /**
     * Get primary machine with associated services for a specific owner or all.
     */
    public function primaryWithServices(?int $ownerId = null): ?array
    {
        $machine = null;

        if ($ownerId !== null && $ownerId > 0) {
            // 1. Direct owner_id lookup on machines table
            $stmt = $this->db->query(
                'SELECT * FROM machines WHERE owner_id = :owner_id ORDER BY id ASC LIMIT 1',
                [':owner_id' => $ownerId]
            );
            $machine = $stmt->fetch();

            // 2. Lookup via product_keys table linkage
            if (!$machine) {
                $stmt = $this->db->query(
                    'SELECT m.* FROM machines m 
                     INNER JOIN product_keys pk ON (pk.machine_id = m.id OR pk.hardware_serial = m.machine_code OR pk.hardware_serial = m.machine_key)
                     WHERE pk.owner_id = :owner_id 
                     ORDER BY m.id ASC LIMIT 1',
                    [':owner_id' => $ownerId]
                );
                $machine = $stmt->fetch();

                // If found via product_keys, associate direct owner_id
                if ($machine) {
                    $this->db->query(
                        'UPDATE machines SET owner_id = :owner_id, registration_status = CASE WHEN registration_status IN ("registered","key_issued") THEN "claimed" ELSE registration_status END WHERE id = :id',
                        [':owner_id' => $ownerId, ':id' => (int)$machine['id']]
                    );
                }
            }

            // 3. Fallback: Auto-provision machine if owner has activated key
            if (!$machine) {
                $pkRow = $this->db->query(
                    "SELECT * FROM product_keys WHERE owner_id = :owner_id AND status = 'USED' ORDER BY id ASC LIMIT 1",
                    [':owner_id' => $ownerId]
                )->fetch();

                if ($pkRow) {
                    if (!empty($pkRow['machine_id'])) {
                        $machine = $this->db->query('SELECT * FROM machines WHERE id = :id', [':id' => (int)$pkRow['machine_id']])->fetch();
                        if ($machine) {
                            $this->db->query('UPDATE machines SET owner_id = :oid, registration_status = CASE WHEN registration_status IN ("registered","key_issued") THEN "claimed" ELSE registration_status END WHERE id = :id', [':oid' => $ownerId, ':id' => (int)$machine['id']]);
                        }
                    }

                    if (!$machine && !empty($pkRow['hardware_serial'])) {
                        $serial = trim($pkRow['hardware_serial']);
                        $stmt = $this->db->query(
                            'SELECT * FROM machines WHERE machine_code = :c OR machine_key = :k LIMIT 1',
                            [':c' => $serial, ':k' => $serial]
                        );
                        $machine = $stmt->fetch();
                        if ($machine) {
                            $this->db->query('UPDATE machines SET owner_id = :oid, registration_status = CASE WHEN registration_status IN ("registered","key_issued") THEN "claimed" ELSE registration_status END WHERE id = :id', [':oid' => $ownerId, ':id' => $machine['id']]);
                        } else {
                            $machineKey = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '_', $serial));
                            $apiToken   = 'vl_dev_sec_' . bin2hex(random_bytes(13));
                            $pdo = $this->db->getConnection();
                            $ins = $pdo->prepare(
                                "INSERT INTO machines (owner_id, machine_code, machine_key, name, api_token, status, registration_status)
                                 VALUES (:owner_id, :code, :key, :name, :token, 'pending', 'claimed')"
                            );
                            $ins->execute([
                                ':owner_id' => $ownerId,
                                ':code'     => $serial,
                                ':key'      => $machineKey,
                                ':name'     => 'Vendo Machine ' . $serial,
                                ':token'    => $apiToken,
                            ]);
                            $newMachId = (int)$pdo->lastInsertId();

                            $svc = $pdo->prepare(
                                "INSERT INTO services (machine_id, service_key, name, type, coin_value, service_seconds, is_enabled, enabled)
                                 VALUES (?, 'water', 'Water Service', 'water', 5.00, 120, 1, 1),
                                        (?, 'soap',  'Soap Service',  'soap',  5.00, 60, 1, 1)"
                            );
                            $svc->execute([$newMachId, $newMachId]);

                            $machine = $this->db->query('SELECT * FROM machines WHERE id = :id', [':id' => $newMachId])->fetch();
                        }
                    }
                }
            }
        } else {
            // Admin / Internal unrestricted: primary unit
            $machine = $this->db->query(
                'SELECT * FROM machines WHERE machine_code = :code LIMIT 1',
                [':code' => 'MACHINE-01']
            )->fetch();

            if (!$machine) {
                $machine = $this->db->query('SELECT * FROM machines ORDER BY id ASC LIMIT 1')->fetch();
            }
        }

        if (!$machine) {
            return null;
        }

        $machine['calculated_status'] = $this->evaluateOnlineStatus($machine);

        $machine['services'] = $this->db->query(
            'SELECT * FROM services WHERE machine_id = :machine_id ORDER BY FIELD(service_key, "water", "soap"), id LIMIT 2',
            [':machine_id' => $machine['id']]
        )->fetchAll();

        return $machine;
    }

    /**
     * Get machine IDs belonging to an owner, or all machine IDs if unrestricted ($ownerId === null).
     */
    public function getMachineIdsForOwner(?int $ownerId = null): array
    {
        if ($ownerId === null || $ownerId <= 0) {
            $rows = $this->db->query('SELECT id FROM machines')->fetchAll();
            return array_map(fn($r) => (int)$r['id'], $rows);
        }

        $rows = $this->db->query(
            'SELECT DISTINCT m.id FROM machines m
             LEFT JOIN product_keys pk ON (pk.machine_id = m.id OR pk.hardware_serial = m.machine_code OR pk.hardware_serial = m.machine_key)
             WHERE m.owner_id = :owner_id OR pk.owner_id = :owner_id2',
            [':owner_id' => $ownerId, ':owner_id2' => $ownerId]
        )->fetchAll();

        return array_map(fn($r) => (int)$r['id'], $rows);
    }

    /**
     * Find machine by stable machine_key.
     */
    public function findByKey(string $machineKey): ?array
    {
        $machine = $this->db->query(
            'SELECT * FROM machines WHERE machine_key = :mkey LIMIT 1',
            [':mkey' => $machineKey]
        )->fetch();

        return $machine ?: null;
    }

    /**
     * Find machine by database ID.
     */
    public function findById(int $id): ?array
    {
        $machine = $this->db->query(
            'SELECT * FROM machines WHERE id = :id LIMIT 1',
            [':id' => $id]
        )->fetch();

        return $machine ?: null;
    }

    public function getById(int $id): ?array
    {
        return $this->findById($id);
    }

    /**
     * Get services for a specific machine ID.
     */
    public function getServices(int $machineId): array
    {
        return $this->db->query(
            'SELECT * FROM services WHERE machine_id = :mid ORDER BY FIELD(service_key, "water", "soap"), id LIMIT 2',
            [':mid' => $machineId]
        )->fetchAll() ?: [];
    }

    /**
     * Find machine by physical device MAC address.
     */
    public function findByMac(string $mac): ?array
    {
        $cleanedMac = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $mac));
        if (strlen($cleanedMac) !== 12) {
            return null;
        }
        $formattedMac = implode(':', str_split($cleanedMac, 2));

        $machine = $this->db->query(
            'SELECT * FROM machines WHERE device_mac = :mac LIMIT 1',
            [':mac' => $formattedMac]
        )->fetch();

        return $machine ?: null;
    }

    /**
     * Verify device authentication token.
     */
    public function verifyApiToken(string $machineKey, string $token): bool
    {
        $machine = $this->findByKey($machineKey);
        if (!$machine || empty($machine['api_token'])) {
            return false;
        }

        return hash_equals((string)$machine['api_token'], (string)$token);
    }

    /**
     * Compute the cryptographically derived per-device bootstrap token for a physical MAC.
     * Bound exclusively to this physical hardware identity.
     */
    public static function computeBootstrapToken(string $mac): string
    {
        $cleanedMac = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $mac));
        if (strlen($cleanedMac) !== 12) {
            return '';
        }
        $formattedMac = implode(':', str_split($cleanedMac, 2));
        $masterKey = defined('DEVICE_BOOTSTRAP_MASTER_KEY') ? DEVICE_BOOTSTRAP_MASTER_KEY : '';
        if (empty($masterKey)) {
            return '';
        }
        return hash_hmac('sha256', $formattedMac, $masterKey);
    }

    /**
     * Verify whether a given bootstrap token is valid for the specified MAC address.
     */
    public static function verifyBootstrapToken(string $mac, string $token): bool
    {
        if (empty($token)) {
            return false;
        }
        $expected = self::computeBootstrapToken($mac);
        if (!empty($expected) && hash_equals($expected, $token)) {
            return true;
        }

        // Backward-compatible fallback during staging migration if configured
        if (defined('DEVICE_ENROLLMENT_SECRET') && !empty(DEVICE_ENROLLMENT_SECRET)) {
            if (hash_equals(DEVICE_ENROLLMENT_SECRET, $token)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Record ESP32 heartbeat telemetry and update machine record.
     * Only logs operational activity events on meaningful connection state transitions.
     */
    public function recordHeartbeat(
        string $machineKey,
        ?string $ipAddress = null,
        ?string $firmwareVersion = null,
        string $status = 'online',
        ?float $currentCredit = null
    ): bool {
        $now = date('Y-m-d H:i:s');
        $machine = $this->findByKey($machineKey);

        if ($machine) {
            $prevStatus = $this->evaluateOnlineStatus($machine);
            $ownerId    = (int)($machine['owner_id'] ?? 0);
            if ($ownerId <= 0) {
                $ownerId = $this->resolveOwnerId($machine);
            }

            // Log connection events ONLY on state transitions from offline
            $dbStatus = strtolower(trim((string)($machine['status'] ?? '')));
            if ($prevStatus === 'offline' || $dbStatus === 'offline') {
                $eventDesc = empty($machine['last_seen']) ? 'Machine connected' : 'Machine reconnected';
                $action    = empty($machine['last_seen']) ? 'MACHINE_CONNECTED' : 'MACHINE_RECONNECTED';
                log_activity($action, $eventDesc . ' (' . ($machine['name'] ?? 'Machine Unit') . ')', $ownerId > 0 ? $ownerId : null);

                // Notify owner if preference enabled
                try {
                    $settingModel = new Setting();
                    if ($ownerId > 0) {
                        $reconnectedAt = date('M j, Y g:i:s A');
                        $mName = $machine['name'] ?? 'Machine';
                        $mCode = $machine['machine_code'] ?? 'Unit';
                        $this->createNotificationSafely([
                            'user_id'     => $ownerId,
                            'machine_id'  => (int)$machine['id'],
                            'category'    => 'hardware',
                            'type'        => 'success',
                            'event_key'   => 'machine_online',
                            'severity'    => 'activity',
                            'title'       => 'Machine Online',
                            'message'     => "{$mName} is back online as of {$reconnectedAt}.",
                            'icon'        => 'bi-wifi',
                            'badge'       => 'Connection',
                            'is_critical' => 0,
                            'action_link' => BASE_URL . '/dashboard/machines.php',
                            'skip_dedup'  => true,
                        ], 'machine online transition');
                    }
                } catch (Throwable $e) {
                    error_log('[VendoLink][Notification] Online transition preference check failed: ' . $e->getMessage());
                }
            }

            // Check if firmware version upgraded
            $oldFw = trim($machine['firmware_version'] ?? '');
            $newFw = trim($firmwareVersion ?? '');
            if (!empty($oldFw) && !empty($newFw) && strtolower(ltrim($oldFw, 'v')) !== strtolower(ltrim($newFw, 'v'))) {
                log_activity('FIRMWARE_UPGRADED', "Machine {$machine['machine_code']} ({$machine['name']}) successfully upgraded firmware from {$oldFw} to {$newFw}.", $ownerId > 0 ? $ownerId : null);

                require_once ROOT_PATH . '/models/Notification.php';
                $this->createNotificationSafely([
                    'user_id'     => $ownerId > 0 ? $ownerId : 1,
                    'machine_id'  => (int)$machine['id'],
                    'category'    => 'system',
                    'type'        => 'success',
                    'title'       => 'Firmware Updated!',
                    'message'     => ($machine['name'] ?? 'Machine') . ' (' . ($machine['machine_code'] ?? 'Unit') . ") successfully updated firmware to {$newFw}.",
                    'icon'        => 'bi-cloud-check',
                    'badge'       => 'OTA Update',
                    'is_critical' => 0,
                    'action_link' => BASE_URL . '/admin/ota/index.php',
                ], 'firmware update');
            }
        }

        $creditClause = '';
        $params = [
            ':status'           => $status,
            ':last_seen'        => $now,
            ':ip_address'       => $ipAddress,
            ':firmware_version' => $firmwareVersion,
            ':updated_at'       => $now,
            ':machine_key'      => $machineKey,
        ];
        if ($currentCredit !== null && self::hasLiveSyncSchema()) {
            $creditClause = ', live_credit = :live_credit';
            $params[':live_credit'] = max(0.0, round($currentCredit, 2));
        }

        $result = $this->db->query(
            "UPDATE machines
             SET status = :status,
                 last_seen = :last_seen,
                 ip_address = COALESCE(:ip_address, ip_address),
                 firmware_version = COALESCE(:firmware_version, firmware_version),
                 updated_at = :updated_at{$creditClause}
             WHERE machine_key = :machine_key",
            $params
        );

        return $result->rowCount() > 0;
    }

    /**
     * Record an immediate coin insertion pulse from an ESP32 controller without
     * prematurely writing a revenue transaction before a wash service starts.
     *
     * @return array<string, mixed>
     */
    public function recordCoinInsertion(string $machineKey, float $coinAmount, ?float $currentCredit = null): array
    {
        $machine = $this->findByKey($machineKey);
        if (!$machine) {
            throw new InvalidArgumentException("Machine '{$machineKey}' not found.");
        }

        $now = date('Y-m-d H:i:s');
        $cleanCoin = max(0.0, round($coinAmount, 2));
        $ownerId = $this->resolveOwnerId($machine);

        if (self::hasLiveSyncSchema()) {
            $nextCredit = ($currentCredit !== null)
                ? max(0.0, round($currentCredit, 2))
                : round(((float) ($machine['live_credit'] ?? 0.0)) + $cleanCoin, 2);

            $this->db->query(
                "UPDATE machines
                 SET live_credit = :live_credit,
                     last_coin_amount = :coin_amount,
                     last_coin_at = :coin_at,
                     coin_event_seq = coin_event_seq + 1,
                     status = 'online',
                     last_seen = :last_seen,
                     updated_at = :updated_at
                 WHERE machine_key = :machine_key",
                [
                    ':live_credit' => $nextCredit,
                    ':coin_amount' => $cleanCoin,
                    ':coin_at'     => $now,
                    ':last_seen'   => $now,
                    ':updated_at'  => $now,
                    ':machine_key' => $machineKey,
                ]
            );
            $updated = $this->findByKey($machineKey);
        } else {
            $nextCredit = $currentCredit ?? $cleanCoin;
            $updated = $machine;
        }

        $machineName = $machine['name'] ?? ($machine['machine_code'] ?? 'Machine');
        log_activity(
            'COIN_INSERTED',
            sprintf('Coin inserted on %s: PHP %.2f (Live credit: PHP %.2f)', $machineName, $cleanCoin, $nextCredit),
            $ownerId > 0 ? $ownerId : null
        );
        if ($ownerId > 0) {
            $this->createNotificationSafely([
                'user_id' => $ownerId, 'machine_id' => (int)$machine['id'], 'event_key' => 'coin_received', 'severity' => 'activity',
                'category' => 'hardware', 'type' => 'info', 'title' => 'Coin Received',
                'message' => sprintf('₱%.2f was added to %s.', $cleanCoin, $machineName),
                'icon' => 'bi-coin', 'badge' => 'Transaction', 'is_critical' => 0,
                'skip_dedup' => true,
                'action_link' => BASE_URL . '/dashboard/sales.php',
            ], 'coin insertion');
        }

        return [
            'success'          => true,
            'machine_id'       => (int) $machine['id'],
            'machine_key'      => $machineKey,
            'machine_name'     => $machineName,
            'coin_amount'      => $cleanCoin,
            'live_credit'      => (float) ($updated['live_credit'] ?? $nextCredit),
            'last_coin_amount' => (float) ($updated['last_coin_amount'] ?? $cleanCoin),
            'last_coin_at'     => $updated['last_coin_at'] ?? $now,
            'coin_event_seq'   => (int) ($updated['coin_event_seq'] ?? 1),
            'server_time'      => $now,
        ];
    }

    /**
     * Resolve the owner ID for a given machine using direct owner_id or product_keys.
     * Returns 0 for unowned machines (does NOT auto-assign unowned machines).
     */
    public function resolveOwnerId(array $machine): int
    {
        $ownerId = (int)($machine['owner_id'] ?? 0);
        if ($ownerId > 0) {
            return $ownerId;
        }

        // 1. Lookup via product_keys table linkage (direct machine_id or legacy serial)
        $code = $machine['machine_code'] ?? '';
        $key  = $machine['machine_key'] ?? '';
        $mId  = (int)($machine['id'] ?? 0);

        if ($mId > 0 || !empty($code) || !empty($key)) {
            $pk = $this->db->query(
                "SELECT owner_id FROM product_keys 
                 WHERE (machine_id = :mid OR (hardware_serial != '' AND (hardware_serial = :c OR hardware_serial = :k)))
                   AND owner_id IS NOT NULL 
                 ORDER BY id ASC LIMIT 1",
                [':mid' => $mId, ':c' => $code, ':k' => $key]
            )->fetch();

            if ($pk && !empty($pk['owner_id'])) {
                $ownerId = (int)$pk['owner_id'];
                $this->db->query("UPDATE machines SET owner_id = :oid WHERE id = :id", [':oid' => $ownerId, ':id' => $mId]);
                return $ownerId;
            }
        }

        // Unowned machine: return 0 (never silently auto-assign to arbitrary owner or admin)
        return 0;
    }

    /**
     * Evaluate online status based on last_seen timestamp.
     */
    public function evaluateOnlineStatus(array $machine): string

    {
        if (empty($machine['last_seen'])) {
            return 'offline';
        }

        $lastSeenTime = strtotime($machine['last_seen']);
        if ($lastSeenTime === false) {
            return 'offline';
        }

        $diff = time() - $lastSeenTime;
        $timeout = MACHINE_HEARTBEAT_TIMEOUT_SECONDS;

        if ($diff <= $timeout) {
            return 'online';
        } elseif ($diff <= ($timeout * MACHINE_HEARTBEAT_STALE_MULTIPLIER)) {
            return 'stale';
        } else {
            return 'offline';
        }
    }

    /**
     * Detect machines still marked 'online' whose heartbeats have expired (> 3x timeout)
     * and emit an accurate single 'Controller Offline' notification on transition.
     */
    public function reconcileOfflineMachines(?int $ownerId = null): int
    {
        $where = "status = 'online' AND last_seen IS NOT NULL AND machine_key != 'ghost_local_01' AND machine_code != 'GHOST-01'";
        $params = [];
        if ($ownerId !== null && $ownerId > 0) {
            $where .= ' AND (owner_id = :owner_id OR id IN (SELECT m2.id FROM machines m2 JOIN product_keys pk ON (pk.machine_id = m2.id OR (pk.hardware_serial != "" AND (pk.hardware_serial = m2.machine_code OR pk.hardware_serial = m2.machine_key))) WHERE pk.owner_id = :owner_id2))';
            $params[':owner_id'] = $ownerId;
            $params[':owner_id2'] = $ownerId;
        }

        $candidates = $this->db->query("SELECT * FROM machines WHERE {$where}", $params)->fetchAll();
        $transitioned = 0;

        foreach ($candidates as $m) {
            if ($this->evaluateOnlineStatus($m) !== 'offline') {
                continue;
            }
            $stmt = $this->db->query(
                "UPDATE machines SET status = 'offline', updated_at = NOW() WHERE id = :id AND status = 'online'",
                [':id' => (int) $m['id']]
            );
            if ($stmt->rowCount() <= 0) {
                continue;
            }

            $transitioned++;
            $notifyOwnerId = $this->resolveOwnerId($m);
            $machineName   = $m['name'] ?? ($m['machine_code'] ?? 'Machine Unit');
            $machineCode   = $m['machine_code'] ?? 'Unit';

            log_activity('MACHINE_DISCONNECTED', "Machine disconnected ({$machineName})", $notifyOwnerId > 0 ? $notifyOwnerId : null);

            if ($notifyOwnerId > 0) {
                try {
                    $settingModel = new Setting();
                    if ($notifyOwnerId > 0) {
                        $detectedAt = date('M j, Y g:i:s A');
                        $this->createNotificationSafely([
                            'user_id'     => $notifyOwnerId,
                            'machine_id'  => (int) $m['id'],
                            'category'    => 'hardware',
                            'type'        => 'danger',
                            'event_key'   => 'machine_offline',
                            'severity'    => 'alert',
                            'title'       => 'Machine Offline',
                            'message'     => "{$machineName} went offline at {$detectedAt}.",
                            'icon'        => 'bi-wifi-off',
                            'badge'       => 'Connection Lost',
                            'is_critical' => 1,
                            'action_link' => BASE_URL . '/dashboard/machines.php',
                            'skip_dedup'  => true,
                        ], 'machine offline transition');
                    }
                } catch (Throwable $e) {
                    error_log('[VendoLink][Notification] Offline transition preference check failed: ' . $e->getMessage());
                }
            }
        }

        return $transitioned;
    }

    /**
     * Get machine alerts.
     */
    public function getMachineAlerts(array $machine, array $maintenanceSummaries = []): array
    {
        $alerts = [];
        $status = $machine['calculated_status'] ?? 'offline';

        if ($status === 'offline') {
            $alerts[] = [
                'type'        => 'danger',
                'title'       => 'Controller Offline',
                'message'     => 'The machine is no longer communicating with VendoLink.',
                'icon'        => 'bi-exclamation-octagon-fill',
                'is_critical' => true
            ];
        } elseif ($status === 'stale') {
            $alerts[] = [
                'type'        => 'warning',
                'title'       => 'Connection Unstable',
                'message'     => 'Controller heartbeats are delayed. Check Wi-Fi signal strength.',
                'icon'        => 'bi-exclamation-triangle-fill',
                'is_critical' => false
            ];
        }

        // Check Low Tank Floater Alerts (ONLY for carwash machines with liquid tanks)
        $machType = strtolower(trim((string)($machine['machine_type'] ?? '')));
        if ($machType === '') {
            $machType = 'carwash';
        }
        if ($machType === 'carwash') {
            if (!empty($machine['water_tank_low'])) {
                $alerts[] = [
                    'type'        => 'warning',
                    'title'       => 'Low Water Level',
                    'message'     => 'Detected by ESP32 tank sensor',
                    'icon'        => 'bi-droplet-half',
                    'is_critical' => true
                ];
            }

            if (!empty($machine['soap_tank_low'])) {
                $alerts[] = [
                    'type'        => 'warning',
                    'title'       => 'Low Soap Level',
                    'message'     => 'Detected by ESP32 tank sensor',
                    'icon'        => 'bi-exclamation-circle-fill',
                    'is_critical' => true
                ];
            }
        }

        // Check Maintenance Alerts (overdue & due today)
        foreach ($maintenanceSummaries as $m) {
            $mStatus = $m['status'] ?? '';
            if ($mStatus === 'overdue' || $mStatus === 'due') {
                $isAutoLock = !array_key_exists('disable_machine_when_due', $m) || !empty($m['disable_machine_when_due']);
                $alerts[] = [
                    'type'        => $isAutoLock ? 'danger' : 'warning',
                    'title'       => $mStatus === 'overdue' ? 'Maintenance Overdue' : 'Maintenance Due Today',
                    'message'     => e($m['name']) . ($isAutoLock
                        ? ' is due — this machine is locked for customers until marked completed.'
                        : ' maintenance is due.'),
                    'icon'        => 'bi-wrench-adjustable-circle-fill',
                    'is_critical' => $isAutoLock
                ];
            }
        }

        return $alerts;
    }

    /**
     * Update machine tank level status (water or soap) from ESP32 sensor report.
     * Enforces de-duplication: logs activity ONLY on state transitions.
     */
    public function updateTankStatus(string $machineKey, string $tankKey, string $status): array
    {
        $machine = $this->findByKey($machineKey);
        if (!$machine) {
            return ['success' => false, 'error' => "Machine identity '{$machineKey}' not found."];
        }

        // For non-carwash machines (air/blower, tire air), physical floaters are not installed
        $machType = strtolower(trim((string)($machine['machine_type'] ?? '')));
        if ($machType === '') {
            $machType = 'carwash';
        }
        if ($machType !== 'carwash') {
            return [
                'success'     => true,
                'message'     => "Tank sensor ignored: machine type is '{$machType}' (tank floaters disabled)",
                'machine_key' => $machineKey,
                'tank_key'    => $tankKey,
                'status'      => 'ignored',
            ];
        }

        $tankKey = strtolower(trim($tankKey));
        $isLow = (strtolower(trim($status)) === 'low');
        $column = ($tankKey === 'water') ? 'water_tank_low' : (($tankKey === 'soap') ? 'soap_tank_low' : null);
        $timeCol = ($tankKey === 'water') ? 'water_tank_updated_at' : (($tankKey === 'soap') ? 'soap_tank_updated_at' : null);

        if (!$column) {
            return ['success' => false, 'error' => 'Invalid tank_key specified. Allowed: water, soap.'];
        }

        $currentVal = (int) ($machine[$column] ?? 0);
        $newVal = $isLow ? 1 : 0;
        $changed = ($currentVal !== $newVal);
        $notificationResult = null;

        if ($changed) {
            $this->db->query(
                "UPDATE machines SET {$column} = :val, {$timeCol} = NOW(), updated_at = NOW() WHERE machine_key = :mkey",
                [':val' => $newVal, ':mkey' => $machineKey]
            );

            $machineName = $machine['name'] ?? 'Machine 01';
            $tankName    = ($tankKey === 'water') ? 'Water' : 'Soap';
            $ownerId     = $this->resolveOwnerId($machine);

            if ($isLow) {
                // 1. Create persistent critical notification for owner
                $gpioPin = ($tankKey === 'water') ? '13' : '12';
                $detectedAt = date('M j, Y g:i:s A');
                $machineCode = $machine['machine_code'] ?? 'Unit';
                $notifTitle = ($tankKey === 'water') ? 'Water Level Low' : 'Soap Level Low';
                $notifMsg = ($tankKey === 'water')
                    ? "Refill the water tank soon. {$machineName} · GPIO {$gpioPin} · detected at {$detectedAt}."
                    : "Refill the soap tank soon. {$machineName} · GPIO {$gpioPin} · detected at {$detectedAt}.";

                $notificationResult = $this->createNotificationSafely([
                    'user_id'     => $ownerId,
                    'machine_id'  => (int)$machine['id'],
                    'event_key'   => $tankKey . '_low',
                    'severity'    => 'alert',
                    'gpio_pin'    => $gpioPin,
                    'category'    => 'critical',
                    'type'        => 'danger',
                    'title'       => $notifTitle,
                    'message'     => $notifMsg,
                    'icon'        => ($tankKey === 'water') ? 'bi-droplet' : 'bi-bottle',
                    'badge'       => ($tankKey === 'water') ? 'Alert' : 'Alert',
                    'is_critical' => 1,
                    'action_link' => BASE_URL . '/dashboard/machines.php',
                    'skip_dedup'  => true,
                ], "{$tankKey} tank low transition");

                if ($tankKey === 'water') {
                    $this->createNotificationSafely([
                        'user_id' => $ownerId, 'machine_id' => (int)$machine['id'],
                        'event_key' => 'float_sensor_activated', 'severity' => 'alert', 'gpio_pin' => $gpioPin,
                        'category' => 'hardware', 'type' => 'danger', 'title' => 'Float Sensor Activated',
                        'message' => "Float sensor on GPIO {$gpioPin} triggered on {$machineName} at {$detectedAt}.",
                        'icon' => 'bi-exclamation-triangle', 'badge' => 'Alert', 'is_critical' => 1,
                        'action_link' => BASE_URL . '/dashboard/machines.php', 'skip_dedup' => true,
                    ], 'float sensor activation');
                }

                // 2. Log activity with owner_id
                log_activity(
                    'ALERT_TRIGGERED',
                    "Low {$tankName} Level - {$machineName} (Detected by ESP32 tank sensor)",
                    $ownerId
                );
            } else {
                // 1. Create recovery notification for owner
                $notificationResult = $this->createNotificationSafely([
                    'user_id'     => $ownerId,
                    'machine_id'  => (int)$machine['id'],
                    'category'    => 'hardware',
                    'type'        => 'success',
                    'event_key'   => $tankKey . '_refilled',
                    'severity'    => 'activity',
                    'title'       => ($tankKey === 'water') ? 'Water Tank Refilled' : 'Soap Tank Refilled',
                    'message'     => "{$tankName} level is back to normal on {$machineName}.",
                    'icon'        => ($tankKey === 'water') ? 'bi-droplet' : 'bi-bottle',
                    'badge'       => 'Updated',
                    'is_critical' => 0,
                    'action_link' => BASE_URL . '/dashboard/machines.php',
                    // A recovery is a distinct state transition and must always
                    // notify the owner, even if an identical recovery is unread.
                    'skip_dedup'  => true,
                ], "{$tankKey} tank restored transition");

                // 2. Log activity with owner_id
                log_activity(
                    'ALERT_RESOLVED',
                    "{$tankName} Tank Restored - {$machineName} (Level returned to normal)",
                    $ownerId
                );
            }

        }

        return [
            'success'        => true,
            'message'        => 'Tank status updated successfully',
            'machine_key'    => $machineKey,
            'tank_key'       => $tankKey,
            'status'         => $isLow ? 'low' : 'normal',
            'state_changed'  => $changed,
            'notification_created' => ($notificationResult === null) ? null : !empty($notificationResult['success']),
            'notification_error'   => ($notificationResult !== null && empty($notificationResult['success']))
                ? (string)($notificationResult['error'] ?? 'Notification creation failed.')
                : null,
            'water_tank_low' => ($column === 'water_tank_low') ? $newVal : (int)($machine['water_tank_low'] ?? 0),
            'soap_tank_low'  => ($column === 'soap_tank_low') ? $newVal : (int)($machine['soap_tank_low'] ?? 0),
        ];
    }

    /**
     * Get operational activity events (strictly non-financial operational logs).
     *
     * @param int         $limit    Number of events to retrieve
     * @param string|null $category Filter category ('connection', 'errors', 'maintenance', 'events', or null/all)
     * @param int|null    $ownerId  Owner ID filter (null for all/admin)
     * @return array
     */
    public function getOperationalActivity(int $limit = 5, ?string $category = null, ?int $ownerId = null): array
    {
        $categoryActions = [
            'connection'  => ['MACHINE_CONNECTED', 'MACHINE_DISCONNECTED', 'MACHINE_RECONNECTED'],
            'errors'      => ['MACHINE_DISCONNECTED', 'SERVICE_FAULT', 'ALERT_TRIGGERED'],
            'maintenance' => ['MAINTENANCE_COMPLETED', 'MAINTENANCE_UPDATED'],
            'events'      => ['SERVICE_COMPLETED', 'SERVICE_STARTED', 'SERVICE_CONFIG_UPDATED', 'SERVICE_ENABLED', 'SERVICE_DISABLED'],
        ];

        $allowedActions = [
            'MACHINE_CONNECTED',
            'MACHINE_DISCONNECTED',
            'MACHINE_RECONNECTED',
            'SERVICE_COMPLETED',
            'SERVICE_STARTED',
            'MAINTENANCE_COMPLETED',
            'MAINTENANCE_UPDATED',
            'SERVICE_CONFIG_UPDATED',
            'SERVICE_ENABLED',
            'SERVICE_DISABLED'
        ];

        $whereConditions = ["action IN (" . implode(',', array_fill(0, count($allowedActions), '?')) . ")"];
        $params = $allowedActions;

        if ($category && isset($categoryActions[$category])) {
            $catActions = $categoryActions[$category];
            $whereConditions = ["action IN (" . implode(',', array_fill(0, count($catActions), '?')) . ")"];
            $params = $catActions;
        }

        if ($ownerId !== null && $ownerId > 0) {
            $whereConditions[] = "user_id = ?";
            $params[] = $ownerId;
        }

        $whereClause = implode(' AND ', $whereConditions);

        $sql = "SELECT id, action, description, created_at
                FROM activity_logs
                WHERE {$whereClause}
                ORDER BY id DESC
                LIMIT " . (int)$limit;

        $rows = $this->db->query($sql, $params)->fetchAll();

        foreach ($rows as &$r) {
            $r['formatted_time'] = $this->formatEventTime($r['created_at']);
            $r['event_info']     = $this->resolveEventInfo($r['action'], $r['description']);
        }

        return $rows;
    }

    /**
     * Format timestamp cleanly for activity stream.
     */
    private function formatEventTime(string $timestamp): string
    {
        $time = strtotime($timestamp);
        if (!$time) return $timestamp;

        $today = strtotime('today');
        $yesterday = strtotime('yesterday');

        if ($time >= $today) {
            return date('g:i A', $time);
        } elseif ($time >= $yesterday) {
            return 'Yesterday, ' . date('g:i A', $time);
        } else {
            return date('M j, g:i A', $time);
        }
    }

    /**
     * Resolve icon, color, and friendly text for operational events.
     */
    private function resolveEventInfo(string $action, ?string $description): array
    {
        return match ($action) {
            'MACHINE_CONNECTED' => [
                'icon'    => 'bi-circle-fill text-success',
                'title'   => 'Machine connected',
                'badge'   => 'bg-success-subtle text-success',
            ],
            'MACHINE_RECONNECTED' => [
                'icon'    => 'bi-arrow-repeat text-info',
                'title'   => 'Machine reconnected',
                'badge'   => 'bg-info-subtle text-info',
            ],
            'MACHINE_DISCONNECTED' => [
                'icon'    => 'bi-wifi-off text-danger',
                'title'   => 'Machine disconnected',
                'badge'   => 'bg-danger-subtle text-danger',
            ],
            'SERVICE_COMPLETED' => [
                'icon'    => 'bi-play-fill text-primary',
                'title'   => !empty($description) ? e($description) : 'Service completed',
                'badge'   => 'bg-primary-subtle text-primary',
            ],
            'MAINTENANCE_COMPLETED' => [
                'icon'    => 'bi-wrench text-warning',
                'title'   => !empty($description) ? e($description) : 'Maintenance completed',
                'badge'   => 'bg-warning-subtle text-warning',
            ],
            'SERVICE_CONFIG_UPDATED' => [
                'icon'    => 'bi-gear-fill text-secondary',
                'title'   => !empty($description) ? e($description) : 'Configuration updated',
                'badge'   => 'bg-secondary-subtle text-secondary',
            ],
            default => [
                'icon'    => 'bi-info-circle-fill text-info',
                'title'   => !empty($description) ? e($description) : ucfirst(strtolower(str_replace('_', ' ', $action))),
                'badge'   => 'bg-info-subtle text-info',
            ],
        };
    }

    /**
     * Get all active machines, optionally filtered by owner.
     */
    public function getAllActive(?int $ownerId = null): array
    {
        if ($ownerId !== null && $ownerId > 0) {
            $machines = $this->db->query(
                'SELECT DISTINCT m.* FROM machines m
                 LEFT JOIN product_keys pk ON (pk.machine_id = m.id OR pk.hardware_serial = m.machine_code OR pk.hardware_serial = m.machine_key)
                 WHERE m.owner_id = :owner_id OR pk.owner_id = :owner_id2
                 ORDER BY m.id ASC',
                [':owner_id' => $ownerId, ':owner_id2' => $ownerId]
            )->fetchAll();
        } else {
            $machines = $this->db->query('SELECT * FROM machines ORDER BY id ASC')->fetchAll();
        }

        foreach ($machines as &$m) {
            $m['calculated_status'] = $this->evaluateOnlineStatus($m);
        }
        return $machines;
    }

    /**
     * Get all machines.
     */
    public function getAll(?int $ownerId = null): array
    {
        return $this->getAllActive($ownerId);
    }

    /**
     * Get a specific machine with its services, enforcing owner isolation.
     *
     * @param int      $machineId Machine ID
     * @param int|null $ownerId   Optional owner ID for multi-tenant isolation
     * @return array|null Machine record with 'services' and 'calculated_status', or null if not found/unauthorized
     */
    public function getByIdWithServices(int $machineId, ?int $ownerId = null): ?array
    {
        if ($machineId <= 0) {
            return null;
        }

        if ($ownerId !== null && $ownerId > 0) {
            $machine = $this->db->query(
                'SELECT DISTINCT m.* FROM machines m
                 LEFT JOIN product_keys pk ON (pk.machine_id = m.id OR pk.hardware_serial = m.machine_code OR pk.hardware_serial = m.machine_key)
                 WHERE m.id = :id AND (m.owner_id = :owner_id OR pk.owner_id = :owner_id2)
                 LIMIT 1',
                [':id' => $machineId, ':owner_id' => $ownerId, ':owner_id2' => $ownerId]
            )->fetch();
        } else {
            $machine = $this->findById($machineId);
        }

        if (!$machine) {
            return null;
        }

        $machine['calculated_status'] = $this->evaluateOnlineStatus($machine);
        $machine['services'] = $this->getServices((int)$machine['id']);

        return $machine;
    }

    /**
     * Update 20x4 LCD screen custom lines.
     */
    public function updateLcdLines(int $machineId, string $line1, string $line2, string $line3, string $line4): bool
    {
        $stmt = $this->db->getConnection()->prepare(
            "UPDATE machines SET lcd_line1 = :l1, lcd_line2 = :l2, lcd_line3 = :l3, lcd_line4 = :l4 WHERE id = :id"
        );
        return $stmt->execute([
            ':l1' => mb_substr($line1, 0, 20),
            ':l2' => mb_substr($line2, 0, 20),
            ':l3' => mb_substr($line3, 0, 20),
            ':l4' => mb_substr($line4, 0, 20),
            ':id' => $machineId
        ]);
    }

    /**
     * Update machine type classification.
     */
    public function updateMachineType(int $machineId, string $machineType): bool
    {
        $allowed = ['carwash', 'air_blower', 'preset_1', 'preset_2', 'custom', 'tire_air'];
        if (!in_array($machineType, $allowed, true)) {
            $machineType = 'carwash';
        }
        $stmt = $this->db->getConnection()->prepare(
            "UPDATE machines SET machine_type = :type, updated_at = NOW() WHERE id = :id"
        );
        return $stmt->execute([':type' => $machineType, ':id' => $machineId]);
    }

    /**
     * Apply a machine configuration template (e.g. 'carwash', 'air_blower', 'preset_1', 'preset_2', 'custom').
     * Adapts services (Outlet 1, Outlet 2), icons, names, and LCD display presets.
     */
    public function applyTemplate(int $machineId, string $templateType, ?int $userId = null): bool
    {
        $machine = $this->findById($machineId);
        if (!$machine) {
            return false;
        }

        $allowedTemplates = ['carwash', 'air_blower', 'preset_1', 'preset_2', 'custom', 'tire_air'];
        if (!in_array($templateType, $allowedTemplates, true)) {
            $templateType = 'carwash';
        }

        $pdo = $this->db->getConnection();
        $pdo->beginTransaction();

        try {
            // 1. Update machine_type
            $stmt = $pdo->prepare("UPDATE machines SET machine_type = :type, updated_at = NOW() WHERE id = :id");
            $stmt->execute([':type' => $templateType, ':id' => $machineId]);

            // 2. Fetch services for this machine
            $services = $this->getServices($machineId);

            // Separate relay 1 (water/outlet 1) and relay 2 (soap/outlet 2)
            $relay1 = null;
            $relay2 = null;
            foreach ($services as $s) {
                if ($s['service_key'] === 'water' || $s['service_key'] === 'air' || $s['service_key'] === 'outlet1') {
                    $relay1 = $s;
                } elseif ($s['service_key'] === 'soap' || $s['service_key'] === 'blower' || $s['service_key'] === 'outlet2') {
                    $relay2 = $s;
                }
            }
            if (!$relay1 && !empty($services[0])) $relay1 = $services[0];
            if (!$relay2 && !empty($services[1])) $relay2 = $services[1];

            if ($templateType === 'preset_1') {
                if ($relay1) {
                    $pdo->prepare("UPDATE services SET name = 'Custom Outlet 1', type = 'air', icon = 'bi-speedometer2', is_enabled = 1, service_seconds = 120 WHERE id = :id")
                        ->execute([':id' => $relay1['id']]);
                }
                if ($relay2) {
                    $pdo->prepare("UPDATE services SET name = 'Custom Outlet 2', type = 'blower', icon = 'bi-wind', is_enabled = 1, service_seconds = 60 WHERE id = :id")
                        ->execute([':id' => $relay2['id']]);
                }
                $this->updateLcdLines(
                    $machineId,
                    '== PRESET 1 UNIT == ',
                    'READY FOR SERVICE!  ',
                    'INSERT COIN FIRST!  ',
                    'OUT1:P5 | OUT2:P5   '
                );
            } elseif ($templateType === 'preset_2') {
                if ($relay1) {
                    $pdo->prepare("UPDATE services SET name = 'Custom Outlet A', type = 'water', icon = 'bi-droplet-fill', is_enabled = 1, service_seconds = 180 WHERE id = :id")
                        ->execute([':id' => $relay1['id']]);
                }
                if ($relay2) {
                    $pdo->prepare("UPDATE services SET name = 'Custom Outlet B', type = 'soap', icon = 'bubble-logo-svg', is_enabled = 1, service_seconds = 120 WHERE id = :id")
                        ->execute([':id' => $relay2['id']]);
                }
                $this->updateLcdLines(
                    $machineId,
                    '== PRESET 2 UNIT == ',
                    'WELCOME CUSTOMER!   ',
                    'INSERT COIN FIRST!  ',
                    'OUT1:P5 | OUT2:P5   '
                );
            } elseif ($templateType === 'air_blower') {
                if ($relay1) {
                    $pdo->prepare("UPDATE services SET name = 'Tire Air', type = 'air', icon = 'bi-speedometer2', is_enabled = 1, service_seconds = 120 WHERE id = :id")
                        ->execute([':id' => $relay1['id']]);
                }
                if ($relay2) {
                    $pdo->prepare("UPDATE services SET name = 'Car Blower', type = 'blower', icon = 'bi-wind', is_enabled = 1, service_seconds = 120 WHERE id = :id")
                        ->execute([':id' => $relay2['id']]);
                }
                $this->updateLcdLines(
                    $machineId,
                    '== AIR & BLOWER ==  ',
                    'AIR & BLOWER READY! ',
                    'INSERT COIN FIRST!  ',
                    'AIR:P5  | BLOWER:P5 '
                );
            } elseif ($templateType === 'tire_air') {
                if ($relay1) {
                    $pdo->prepare("UPDATE services SET name = 'Tire Air', type = 'air', icon = 'bi-speedometer2', is_enabled = 1, service_seconds = 120 WHERE id = :id")
                        ->execute([':id' => $relay1['id']]);
                }
                if ($relay2) {
                    $pdo->prepare("UPDATE services SET name = 'Auxiliary Service', type = 'aux', icon = 'bi-slash-circle', is_enabled = 0, service_seconds = 60 WHERE id = :id")
                        ->execute([':id' => $relay2['id']]);
                }
                $this->updateLcdLines(
                    $machineId,
                    '== TIRE INFLATOR == ',
                    'TIRE AIR READY!     ',
                    'INSERT COIN FIRST!  ',
                    'TIRE AIR: P5 / 2MIN '
                );
            } elseif ($templateType === 'carwash') {
                if ($relay1) {
                    $pdo->prepare("UPDATE services SET name = 'Water Service', type = 'water', icon = 'bi-droplet-fill', is_enabled = 1, service_seconds = 120 WHERE id = :id")
                        ->execute([':id' => $relay1['id']]);
                }
                if ($relay2) {
                    $pdo->prepare("UPDATE services SET name = 'Soap Service', type = 'soap', icon = 'bubble-logo-svg', is_enabled = 1, service_seconds = 60 WHERE id = :id")
                        ->execute([':id' => $relay2['id']]);
                }
                $this->updateLcdLines(
                    $machineId,
                    '== KENJI CARWASH == ',
                    'WELCOME CUSTOMER!   ',
                    'INSERT COIN FIRST!  ',
                    'WATER:P5 | SOAP:P5  '
                );
            }

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Failed to apply machine template: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Resolve badge styling and labels for a machine type.
     */
    public static function getMachineTypeBadge(string $machineType): array
    {
        return match ($machineType) {
            'preset_1' => [
                'label'     => 'Preset 1',
                'short'     => 'PRESET 1',
                'icon'      => 'bi-sliders',
                'color'     => 'emerald',
                'has_tanks' => false,
                'desc'      => 'Custom Dual Preset 1 (No tank sensors required)',
            ],
            'preset_2' => [
                'label'     => 'Preset 2',
                'short'     => 'PRESET 2',
                'icon'      => 'bi-sliders2',
                'color'     => 'warning',
                'has_tanks' => false,
                'desc'      => 'Custom Dual Preset 2 (No tank sensors required)',
            ],
            'air_blower' => [
                'label'     => 'Tire Air & Blower',
                'short'     => 'AIR & BLOWER',
                'icon'      => 'bi-wind',
                'color'     => 'info',
                'has_tanks' => false,
                'desc'      => 'Tire Air Compressor + Car Blower (No tank sensors)',
            ],
            'tire_air' => [
                'label'     => 'Tire Inflator',
                'short'     => 'TIRE AIR',
                'icon'      => 'bi-speedometer2',
                'color'     => 'cyan',
                'has_tanks' => false,
                'desc'      => 'Single Service Tire Inflator (No tank sensors)',
            ],
            'custom' => [
                'label'     => 'Custom Services',
                'short'     => 'CUSTOM',
                'icon'      => 'bi-sliders',
                'color'     => 'secondary',
                'has_tanks' => false,
                'desc'      => 'Custom multi-service configuration',
            ],
            default => [
                'label'     => 'Carwash Vendo',
                'short'     => 'CARWASH',
                'icon'      => 'bi-droplet-half',
                'color'     => 'primary',
                'has_tanks' => true,
                'desc'      => 'Water & Soap wash with dual float reservoir sensors',
            ],
        };
    }

    /**
     * Resolve independent tank sensor telemetry status for a given outlet channel.
     *
     * @param array $machine Machine record with calculated_status, water_tank_low, soap_tank_low, last_seen
     * @param array $service Service record for this outlet (type, icon, service_key, name)
     * @param int $outletNum Outlet index (1 or 2)
     * @return array Status descriptor including status, status_label, level_label, pin, badge_class, icon, style
     */
    public static function getOutletSensorStatus(array $machine, array $service, int $outletNum): array
    {
        $gpioPin = ($outletNum === 1) ? 13 : 12;
        $sensorId = "sensor_{$outletNum}";

        $calcStatus = strtolower(trim($machine['calculated_status'] ?? ''));
        if (empty($calcStatus) && isset($machine['status'])) {
            $calcStatus = strtolower(trim($machine['status']));
        }
        $isOnline = ($calcStatus === 'online');

        $machType = strtolower(trim($machine['machine_type'] ?? 'carwash'));
        $typeBadge = self::getMachineTypeBadge($machType);
        $machHasTanks = (bool)($typeBadge['has_tanks'] ?? true);

        $svcType = strtolower(trim($service['type'] ?? $service['service_key'] ?? ''));
        $svcIcon = strtolower(trim($service['icon'] ?? $svcType));

        $isDryService = in_array($svcType, ['air', 'blower', 'tire_air'], true)
                     || in_array($svcIcon, ['tire_air', 'blower', 'speedometer2', 'wind'], true);

        // 1. Dry service or non-liquid profile: Sensor Disabled
        if (!$machHasTanks || $isDryService) {
            return [
                'sensor_id'    => $sensorId,
                'gpio_pin'     => $gpioPin,
                'supported'    => false,
                'is_connected' => false,
                'status'       => 'disabled',
                'status_label' => 'Disabled (Dry)',
                'level_label'  => 'Not Applicable',
                'badge_class'  => 'badge-sensor-disabled',
                'icon'         => 'bi-dash-circle',
                'color'        => '#94a3b8',
                'bg'           => 'rgba(100,116,139,0.15)',
                'border'       => 'rgba(100,116,139,0.25)',
                'last_updated' => null,
            ];
        }

        // 2. Controller is Offline / Disconnected
        if (!$isOnline) {
            return [
                'sensor_id'    => $sensorId,
                'gpio_pin'     => $gpioPin,
                'supported'    => true,
                'is_connected' => false,
                'status'       => 'disconnected',
                'status_label' => 'Disconnected (Offline)',
                'level_label'  => 'Unknown',
                'badge_class'  => 'badge-sensor-disconnected',
                'icon'         => 'bi-shield-slash',
                'color'        => '#94a3b8',
                'bg'           => 'rgba(148,163,184,0.15)',
                'border'       => 'rgba(148,163,184,0.3)',
                'last_updated' => $machine['last_seen'] ?? null,
            ];
        }

        // 3. Online: Check independent sensor flag
        $isLow = ($outletNum === 1)
            ? !empty($machine['water_tank_low'])
            : !empty($machine['soap_tank_low']);

        $lastUpdated = ($outletNum === 1)
            ? ($machine['water_tank_updated_at'] ?? $machine['last_seen'] ?? null)
            : ($machine['soap_tank_updated_at'] ?? $machine['last_seen'] ?? null);

        if ($isLow) {
            return [
                'sensor_id'    => $sensorId,
                'gpio_pin'     => $gpioPin,
                'supported'    => true,
                'is_connected' => true,
                'status'       => 'low',
                'status_label' => 'Low Level (Refill)',
                'level_label'  => 'Low',
                'badge_class'  => 'badge-sensor-low',
                'icon'         => 'bi-exclamation-triangle-fill',
                'color'        => '#f87171',
                'bg'           => 'rgba(239,68,68,0.15)',
                'border'       => 'rgba(239,68,68,0.35)',
                'last_updated' => $lastUpdated,
            ];
        }

        return [
            'sensor_id'    => $sensorId,
            'gpio_pin'     => $gpioPin,
            'supported'    => true,
            'is_connected' => true,
            'status'       => 'connected',
            'status_label' => 'Connected &bull; Normal Level',
            'level_label'  => 'Normal',
            'badge_class'  => 'badge-sensor-connected',
            'icon'         => 'bi-shield-check',
            'color'        => '#34d399',
            'bg'           => 'rgba(16,185,129,0.15)',
            'border'       => 'rgba(16,185,129,0.35)',
            'last_updated' => $lastUpdated,
        ];
    }
}
