<?php
/**
 * ============================================================
 * VendoLink — Maintenance Model
 * ============================================================
 *
 * Maintenance configuration, due status, and completion history.
 * Supports multi-tenant scoping by Owner ID.
 *
 * @package VendoLink
 * @version 2.0
 */

require_once __DIR__ . '/../config/database.php';

class Maintenance
{
    public const MAX_ACTIVE_REMINDERS = 50;

    private static bool $schemaChecked = false;
    private static bool $hasMaintenanceLockedCol = false;
    private static bool $hasDisableWhenDueCol = false;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ensureMaintenanceLockSchema();
    }

    /**
     * Safely ensure schema_v8 columns exist across MySQL and MariaDB,
     * degrading cleanly instead of throwing HTTP 500 if ALTER is restricted.
     */
    public function ensureMaintenanceLockSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        try {
            $pdo = $this->db->getConnection();

            $hasLocked = (bool) $pdo->query("SHOW COLUMNS FROM `machines` LIKE 'maintenance_locked'")->fetch();
            if (!$hasLocked && !$pdo->inTransaction()) {
                try {
                    $pdo->exec("ALTER TABLE `machines` ADD COLUMN `maintenance_locked` TINYINT(1) NOT NULL DEFAULT 0 AFTER `registration_status`");
                    $hasLocked = (bool) $pdo->query("SHOW COLUMNS FROM `machines` LIKE 'maintenance_locked'")->fetch();
                } catch (Throwable $e) {
                    error_log('[VendoLink][Maintenance] Could not auto-add machines.maintenance_locked: ' . $e->getMessage());
                }
            }
            self::$hasMaintenanceLockedCol = $hasLocked;

            $hasDisableCol = (bool) $pdo->query("SHOW COLUMNS FROM `maintenance_items` LIKE 'disable_machine_when_due'")->fetch();
            if (!$hasDisableCol && !$pdo->inTransaction()) {
                try {
                    $pdo->exec("ALTER TABLE `maintenance_items` ADD COLUMN `disable_machine_when_due` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_deleted`");
                    $hasDisableCol = (bool) $pdo->query("SHOW COLUMNS FROM `maintenance_items` LIKE 'disable_machine_when_due'")->fetch();
                } catch (Throwable $e) {
                    error_log('[VendoLink][Maintenance] Could not auto-add maintenance_items.disable_machine_when_due: ' . $e->getMessage());
                }
            }
            self::$hasDisableWhenDueCol = $hasDisableCol;

            $unitCol = $pdo->query("SHOW COLUMNS FROM `maintenance_items` LIKE 'calendar_interval_unit'")->fetch();
            if ($unitCol && stripos((string)($unitCol['Type'] ?? ''), "'years'") === false && !$pdo->inTransaction()) {
                try {
                    $pdo->exec("ALTER TABLE `maintenance_items` MODIFY COLUMN `calendar_interval_unit` ENUM('days', 'weeks', 'months', 'years') NULL DEFAULT NULL");
                } catch (Throwable $e) {
                    error_log('[VendoLink][Maintenance] Could not widen calendar_interval_unit enum: ' . $e->getMessage());
                }
            }
        } catch (Throwable $e) {
            error_log('[VendoLink][Maintenance] Schema check warning: ' . $e->getMessage());
        }
    }

    public static function hasLockSchema(): bool
    {
        return self::$hasMaintenanceLockedCol && self::$hasDisableWhenDueCol;
    }

    public function services(?int $ownerId = null): array
    {
        if ($ownerId !== null && $ownerId > 0) {
            return $this->db->query(
                'SELECT DISTINCT s.id, s.machine_id, s.name, COALESCE(s.runtime_seconds, 0) AS runtime_seconds, s.service_key
                 FROM services s 
                 INNER JOIN machines m ON s.machine_id = m.id
                 LEFT JOIN product_keys pk ON (pk.hardware_serial = m.machine_code OR pk.hardware_serial = m.machine_key)
                 WHERE m.owner_id = :owner_id OR pk.owner_id = :owner_id2
                 ORDER BY FIELD(s.service_key, "water", "soap"), s.id',
                [':owner_id' => $ownerId, ':owner_id2' => $ownerId]
            )->fetchAll();
        }

        return $this->db->query(
            'SELECT id, machine_id, name, COALESCE(runtime_seconds, 0) AS runtime_seconds, service_key FROM services ORDER BY FIELD(service_key, "water", "soap"), id'
        )->fetchAll();
    }

    /** Machines available to the current owner for machine-bound reminders. */
    public function machines(?int $ownerId = null): array
    {
        $lockedSelect = self::$hasMaintenanceLockedCol ? 'm.maintenance_locked' : '0 AS maintenance_locked';
        if ($ownerId !== null && $ownerId > 0) {
            return $this->db->query(
                "SELECT DISTINCT m.id, m.name, m.machine_code, {$lockedSelect}
                 FROM machines m
                 LEFT JOIN product_keys pk ON (pk.machine_id = m.id OR pk.hardware_serial = m.machine_code OR pk.hardware_serial = m.machine_key)
                 WHERE m.owner_id = :owner_id OR pk.owner_id = :owner_id2
                 ORDER BY m.id ASC",
                [':owner_id' => $ownerId, ':owner_id2' => $ownerId]
            )->fetchAll();
        }
        return $this->db->query("SELECT id, name, machine_code, {$lockedSelect} FROM machines ORDER BY id ASC")->fetchAll();
    }

    /** Confirm a selected machine belongs to the owner (or their claimed key). */
    public function machineBelongsToOwner(int $machineId, ?int $ownerId): bool
    {
        if ($machineId <= 0) return false;
        if ($ownerId === null || $ownerId <= 0) {
            return (bool) $this->db->query('SELECT id FROM machines WHERE id = :id', [':id' => $machineId])->fetch();
        }
        return (bool) $this->db->query(
            'SELECT m.id FROM machines m
             LEFT JOIN product_keys pk ON (pk.machine_id = m.id OR pk.hardware_serial = m.machine_code OR pk.hardware_serial = m.machine_key)
             WHERE m.id = :id AND (m.owner_id = :owner_id OR pk.owner_id = :owner_id2) LIMIT 1',
            [':id' => $machineId, ':owner_id' => $ownerId, ':owner_id2' => $ownerId]
        )->fetch();
    }

    /**
     * Evaluate due state and lock eligibility for a single reminder row.
     * Locks immediately once the calendar due date arrives or runtime reaches interval.
     *
     * @return array{is_due: bool, status: string, next_due_date: ?DateTime}
     */
    private function evaluateItemState(array $item, ?DateTimeImmutable $now = null): array
    {
        $now = $now ?? new DateTimeImmutable();
        $nextDue = $this->nextDueDate($item);

        if (!(int) ($item['is_enabled'] ?? 0)) {
            return ['is_due' => false, 'status' => 'off', 'next_due_date' => $nextDue];
        }

        $rank = 0;
        $todayStr = $now->format('Y-m-d');

        if ($nextDue !== null) {
            $dueStr = $nextDue->format('Y-m-d');
            if ($dueStr < $todayStr) {
                $rank = 3; // overdue
            } elseif ($dueStr === $todayStr) {
                $rank = max($rank, 2); // due today
            } elseif ($nextDue <= $now->modify('+7 days')) {
                $rank = max($rank, 1); // due soon
            }
        }

        $runtimeInterval = (int) ($item['runtime_interval_seconds'] ?? 0);
        if (in_array($item['reminder_type'] ?? '', ['runtime', 'both'], true) && $runtimeInterval > 0) {
            $currentRuntime = !empty($item['service_id'])
                ? (int) ($item['service_runtime_seconds'] ?? $item['current_runtime_seconds'] ?? 0)
                : (int) ($item['machine_runtime_seconds'] ?? $item['current_runtime_seconds'] ?? 0);
            $used = max(0, $currentRuntime - (int) ($item['runtime_baseline_seconds'] ?? 0));
            $ratio = $used / $runtimeInterval;
            if ($ratio > 1.10) {
                $rank = max($rank, 3);
            } elseif ($ratio >= 1.0) {
                $rank = max($rank, 2);
            } elseif ($ratio >= 0.8) {
                $rank = max($rank, 1);
            }
        }

        $statusLabel = ['ok', 'soon', 'due', 'overdue'][$rank];
        return [
            'is_due'        => ($rank >= 2),
            'status'        => $statusLabel,
            'next_due_date' => $nextDue,
        ];
    }

    /**
     * Evaluate and persist lock state for a machine, returning full due-task details.
     *
     * @return array{locked: bool, due_items: array, primary_reason: ?string}
     */
    public function getLockDetails(int $machineId): array
    {
        if ($machineId <= 0) {
            return ['locked' => false, 'due_items' => [], 'primary_reason' => null];
        }

        $autoDisableFilter = self::$hasDisableWhenDueCol ? 'AND mi.disable_machine_when_due = 1' : '';
        $rows = $this->db->query(
            "SELECT mi.*, s.name AS service_name,
                    m.runtime_seconds AS machine_runtime_seconds,
                    COALESCE(s.runtime_seconds, 0) AS service_runtime_seconds
             FROM maintenance_items mi
             INNER JOIN machines m ON m.id = mi.machine_id
             LEFT JOIN services s ON s.id = mi.service_id
             WHERE mi.machine_id = :machine_id
               AND mi.is_deleted = 0
               AND mi.is_enabled = 1
               {$autoDisableFilter}
             ORDER BY mi.last_completed_at ASC, mi.id ASC",
            [':machine_id' => $machineId]
        )->fetchAll();

        $now = new DateTimeImmutable();
        $dueItems = [];
        foreach ($rows as $item) {
            $eval = $this->evaluateItemState($item, $now);
            if ($eval['is_due']) {
                $dueItems[] = [
                    'id'            => (int) $item['id'],
                    'name'          => $item['name'],
                    'service_name'  => $item['service_name'] ?: 'Entire Machine',
                    'status'        => $eval['status'],
                    'next_due_date' => $eval['next_due_date'],
                ];
            }
        }

        $locked = !empty($dueItems);
        $primaryReason = $locked ? (string) $dueItems[0]['name'] : null;

        if (self::$hasMaintenanceLockedCol) {
            $machineRow = $this->db->query(
                'SELECT m.id, m.owner_id, m.name, m.machine_code, m.maintenance_locked,
                        (SELECT pk.owner_id FROM product_keys pk
                         WHERE (pk.machine_id = m.id OR (pk.hardware_serial != "" AND (pk.hardware_serial = m.machine_code OR pk.hardware_serial = m.machine_key)))
                           AND pk.owner_id IS NOT NULL
                         ORDER BY pk.id ASC LIMIT 1) AS key_owner_id
                 FROM machines m WHERE m.id = :id LIMIT 1',
                [':id' => $machineId]
            )->fetch();

            $wasLocked = $machineRow ? !empty($machineRow['maintenance_locked']) : false;

            $this->db->query('UPDATE machines SET maintenance_locked = :locked WHERE id = :id', [
                ':locked' => $locked ? 1 : 0,
                ':id'     => $machineId,
            ]);

            if ($locked && !$wasLocked && $machineRow) {
                $notifyOwnerId = (int) ($machineRow['owner_id'] ?: $machineRow['key_owner_id'] ?: 0);
                if ($notifyOwnerId > 0) {
                    if (!class_exists('Notification')) {
                        require_once __DIR__ . '/Notification.php';
                    }
                    $mLabel = trim((string) ($machineRow['name'] ?? 'Machine')) ?: ($machineRow['machine_code'] ?? 'Machine');
                    $mCode  = trim((string) ($machineRow['machine_code'] ?? 'Unit'));
                    (new Notification())->create([
                        'user_id'     => $notifyOwnerId,
                        'machine_id'  => $machineId,
                        'category'    => 'maintenance',
                        'type'        => 'warning',
                        'title'       => 'Maintenance Due: ' . $primaryReason,
                        'message'     => "{$mLabel} ({$mCode}) is disabled until '{$primaryReason}' is marked completed.",
                        'icon'        => 'bi-tools',
                        'badge'       => 'Maintenance Lock',
                        'is_critical' => 1,
                        'action_link' => BASE_URL . '/dashboard/maintenance.php',
                    ]);
                }
            }
        }

        return [
            'locked'         => $locked,
            'due_items'      => $dueItems,
            'primary_reason' => $primaryReason,
        ];
    }

    /** Refresh a machine's lock from all enabled, auto-disable reminders. */
    public function refreshMachineLock(int $machineId): bool
    {
        return $this->getLockDetails($machineId)['locked'];
    }

    public function isMachineLocked(int $machineId): bool
    {
        return $this->refreshMachineLock($machineId);
    }

    public function getMachineRuntime(?int $ownerId = null): int
    {
        if ($ownerId !== null && $ownerId > 0) {
            $val = $this->db->query(
                'SELECT runtime_seconds FROM machines 
                 WHERE owner_id = :owner_id OR id IN (SELECT m2.id FROM machines m2 JOIN product_keys pk ON (pk.hardware_serial = m2.machine_code OR pk.hardware_serial = m2.machine_key) WHERE pk.owner_id = :owner_id2)
                 ORDER BY id ASC LIMIT 1',
                [':owner_id' => $ownerId, ':owner_id2' => $ownerId]
            )->fetchColumn();
            return (int) ($val ?: 0);
        }

        $val = $this->db->query('SELECT runtime_seconds FROM machines ORDER BY id ASC LIMIT 1')->fetchColumn();
        return (int) ($val ?: 0);
    }

    public function items(?int $ownerId = null): array
    {
        $where = 'mi.is_deleted = 0';
        $params = [];

        if ($ownerId !== null && $ownerId > 0) {
            $where .= ' AND (m.owner_id = :owner_id OR m.id IN (SELECT m2.id FROM machines m2 JOIN product_keys pk ON (pk.hardware_serial = m2.machine_code OR pk.hardware_serial = m2.machine_key) WHERE pk.owner_id = :owner_id2))';
            $params = [':owner_id' => $ownerId, ':owner_id2' => $ownerId];
        }

        $items = $this->db->query(
            "SELECT mi.*, s.name AS service_name, m.name AS machine_name, m.machine_code, m.runtime_seconds AS machine_runtime_seconds,
                    COALESCE(s.runtime_seconds, 0) AS service_runtime_seconds
             FROM maintenance_items mi
             INNER JOIN machines m ON m.id = mi.machine_id
             LEFT JOIN services s ON s.id = mi.service_id
             WHERE {$where}
             ORDER BY mi.is_enabled DESC, mi.updated_at DESC, mi.id DESC",
            $params
        )->fetchAll();

        foreach ($items as &$item) {
            $item['current_runtime_seconds'] = $item['service_id'] ? (int) $item['service_runtime_seconds'] : (int) $item['machine_runtime_seconds'];
            $eval = $this->evaluateItemState($item);
            $item['next_due_date'] = $eval['next_due_date'];
            $item['status'] = $eval['status'];
            $item['is_due'] = $eval['is_due'];
            if (!isset($item['disable_machine_when_due'])) {
                $item['disable_machine_when_due'] = 1;
            }
        }
        unset($item);
        return $items;
    }

    /**
     * Retrieve paginated active/configured reminders for the Active Reminders list.
     *
     * @param int|null $ownerId
     * @param int      $page
     * @param int      $perPage
     * @return array{items: array, total_items: int, page: int, per_page: int, total_pages: int, count_text: string, from: int, to: int}
     */
    public function itemsPaginated(?int $ownerId = null, int $page = 1, int $perPage = 5): array
    {
        $perPage = max(1, min(50, $perPage));
        $allItems = $this->items($ownerId);
        $totalItems = count($allItems);
        $totalPages = max(1, (int) ceil($totalItems / $perPage));

        $page = max(1, $page);
        if ($page > $totalPages) {
            $page = 1;
        }

        $offset = ($page - 1) * $perPage;
        $items = ($totalItems > 0) ? array_slice($allItems, $offset, $perPage) : [];

        $from = ($totalItems > 0) ? ($offset + 1) : 0;
        $to = min($offset + $perPage, $totalItems);
        $countText = ($totalItems === 0)
            ? 'Showing 0 of 0 reminders'
            : "Showing {$from}–{$to} of {$totalItems} reminders";

        return [
            'items'       => $items,
            'total_items' => $totalItems,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
            'count_text'  => $countText,
            'from'        => $from,
            'to'          => $to,
        ];
    }

    /**
     * Count reminders qualifying as active under system rules (is_deleted = 0 AND is_enabled = 1).
     *
     * @param int|null $ownerId
     * @return int
     */
    public function countActive(?int $ownerId = null): int
    {
        $where = 'mi.is_deleted = 0 AND mi.is_enabled = 1';
        $params = [];
        if ($ownerId !== null && $ownerId > 0) {
            $where .= ' AND (m.owner_id = :owner_id OR m.id IN (SELECT m2.id FROM machines m2 JOIN product_keys pk ON (pk.hardware_serial = m2.machine_code OR pk.hardware_serial = m2.machine_key) WHERE pk.owner_id = :owner_id2))';
            $params = [':owner_id' => $ownerId, ':owner_id2' => $ownerId];
        }

        return (int) $this->db->query(
            "SELECT COUNT(*) FROM maintenance_items mi INNER JOIN machines m ON m.id = mi.machine_id WHERE {$where}",
            $params
        )->fetchColumn();
    }

    public function add(array $data, ?int $ownerId = null): void
    {
        $machineId = (int)($data['machine_id'] ?? 0);
        if ($machineId <= 0 && !empty($data['service_id'])) {
            $machineId = (int) $this->db->query(
                'SELECT machine_id FROM services WHERE id = :id LIMIT 1',
                [':id' => (int)$data['service_id']]
            )->fetchColumn();
        }
        if (!$this->machineBelongsToOwner($machineId, $ownerId)) {
            throw new InvalidArgumentException('Choose a machine that belongs to this account.');
        }
        $machine = $this->db->query('SELECT id, runtime_seconds FROM machines WHERE id = :id', [':id' => $machineId])->fetch();

        if (!$machine) {
            throw new RuntimeException('No active vending machine found for this account.');
        }

        if (!empty($data['service_id'])) {
            $validService = $this->db->query('SELECT id FROM services WHERE id = :service_id AND machine_id = :machine_id', [
                ':service_id' => (int)$data['service_id'], ':machine_id' => $machineId,
            ])->fetch();
            if (!$validService) throw new InvalidArgumentException('Choose a service belonging to the selected machine.');
        }
        $pdo = $this->db->getConnection();
        $pdo->beginTransaction();
        try {
            // Lock machine row to serialize concurrent reminder creation for this machine
            $this->db->query('SELECT id FROM machines WHERE id = :id FOR UPDATE', [':id' => $machineId])->fetch();

            // Count only reminders that qualify as active under system rules (is_deleted = 0 AND is_enabled = 1)
            $activeCount = (int) $this->db->query(
                'SELECT COUNT(*) FROM maintenance_items 
                 WHERE machine_id = :machine_id AND is_deleted = 0 AND is_enabled = 1',
                [':machine_id' => $machineId]
            )->fetchColumn();

            if ($activeCount >= self::MAX_ACTIVE_REMINDERS) {
                throw new InvalidArgumentException(
                    'Maximum active reminder limit reached (' . self::MAX_ACTIVE_REMINDERS . ' active reminders per machine). Please delete or disable an existing reminder before adding a new one.'
                );
            }

            $baseline = (int) $machine['runtime_seconds'];
            if (!empty($data['service_id'])) {
                $baseline = (int) $this->db->query('SELECT runtime_seconds FROM services WHERE id = :id', [':id' => $data['service_id']])->fetchColumn();
            }

            $insertParams = [
                ':machine_id'       => $machineId,
                ':service_id'       => $data['service_id'] ?: null,
                ':name'             => $data['name'],
                ':type'             => $data['type'],
                ':enabled'          => $data['enabled'],
                ':last_completed'   => $data['last_completed'],
                ':calendar_value'   => $data['calendar_value'],
                ':calendar_unit'    => $data['calendar_unit'],
                ':runtime_interval' => $data['runtime_interval'],
                ':runtime_baseline' => $baseline,
            ];

            if (self::$hasDisableWhenDueCol) {
                $insertParams[':disable_machine_when_due'] = !empty($data['disable_machine_when_due']) ? 1 : 0;
                $this->db->query(
                    'INSERT INTO maintenance_items
                     (machine_id, service_id, name, reminder_type, is_enabled, last_completed_at,
                      calendar_interval_value, calendar_interval_unit, runtime_interval_seconds, runtime_baseline_seconds, disable_machine_when_due)
                     VALUES (:machine_id, :service_id, :name, :type, :enabled, :last_completed,
                             :calendar_value, :calendar_unit, :runtime_interval, :runtime_baseline, :disable_machine_when_due)',
                    $insertParams
                );
            } else {
                $this->db->query(
                    'INSERT INTO maintenance_items
                     (machine_id, service_id, name, reminder_type, is_enabled, last_completed_at,
                      calendar_interval_value, calendar_interval_unit, runtime_interval_seconds, runtime_baseline_seconds)
                     VALUES (:machine_id, :service_id, :name, :type, :enabled, :last_completed,
                             :calendar_value, :calendar_unit, :runtime_interval, :runtime_baseline)',
                    $insertParams
                );
            }

            $this->refreshMachineLock($machineId);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function delete(int $itemId, ?int $ownerId = null): void
    {
        $item = $this->db->query('SELECT machine_id FROM maintenance_items WHERE id = :id', [':id' => $itemId])->fetch();
        if (!$item) {
            throw new InvalidArgumentException('Maintenance item not found.');
        }
        if ($ownerId !== null && $ownerId > 0 && !$this->machineBelongsToOwner((int)$item['machine_id'], $ownerId)) {
            throw new InvalidArgumentException('Maintenance item not found for this account.');
        }
        $this->db->query('UPDATE maintenance_items SET is_deleted = 1 WHERE id = :id', [':id' => $itemId]);
        $this->refreshMachineLock((int)$item['machine_id']);
    }

    public function edit(int $itemId, array $data, ?int $ownerId = null): void
    {
        $item = $this->db->query('SELECT machine_id FROM maintenance_items WHERE id = :id AND is_deleted = 0', [':id' => $itemId])->fetch();
        if (!$item || !$this->machineBelongsToOwner((int)$item['machine_id'], $ownerId)) throw new InvalidArgumentException('Maintenance item not found for this account.');
        $machineId = (int)$item['machine_id'];
        $machine = $this->db->query('SELECT id, runtime_seconds FROM machines WHERE id = :id', [':id' => $machineId])->fetch();

        if (!$machine) {
            throw new RuntimeException('No active vending machine found for this account.');
        }

        if (!empty($data['service_id'])) {
            $validService = $this->db->query('SELECT id FROM services WHERE id = :service_id AND machine_id = :machine_id', [
                ':service_id' => (int)$data['service_id'], ':machine_id' => $machineId,
            ])->fetch();
            if (!$validService) throw new InvalidArgumentException('Choose a service belonging to this reminder\'s machine.');
        }

        $baseline = (int) $machine['runtime_seconds'];
        if ($data['service_id']) {
            $baseline = (int) $this->db->query('SELECT runtime_seconds FROM services WHERE id = :id', [':id' => $data['service_id']])->fetchColumn();
        }

        $updateParams = [
            ':id'               => $itemId,
            ':service_id'       => $data['service_id'] ?: null,
            ':name'             => $data['name'],
            ':type'             => $data['type'],
            ':enabled'          => $data['enabled'],
            ':last_completed'   => $data['last_completed'],
            ':calendar_value'   => $data['calendar_value'],
            ':calendar_unit'    => $data['calendar_unit'],
            ':runtime_interval' => $data['runtime_interval'],
            ':runtime_baseline' => $baseline,
        ];

        if (self::$hasDisableWhenDueCol) {
            $updateParams[':disable_machine_when_due'] = !empty($data['disable_machine_when_due']) ? 1 : 0;
            $this->db->query(
                'UPDATE maintenance_items
                 SET service_id = :service_id, name = :name, reminder_type = :type, is_enabled = :enabled, last_completed_at = :last_completed,
                     calendar_interval_value = :calendar_value, calendar_interval_unit = :calendar_unit, runtime_interval_seconds = :runtime_interval, runtime_baseline_seconds = :runtime_baseline,
                     disable_machine_when_due = :disable_machine_when_due
                 WHERE id = :id',
                $updateParams
            );
        } else {
            $this->db->query(
                'UPDATE maintenance_items
                 SET service_id = :service_id, name = :name, reminder_type = :type, is_enabled = :enabled, last_completed_at = :last_completed,
                     calendar_interval_value = :calendar_value, calendar_interval_unit = :calendar_unit, runtime_interval_seconds = :runtime_interval, runtime_baseline_seconds = :runtime_baseline
                 WHERE id = :id',
                $updateParams
            );
        }
        $this->refreshMachineLock($machineId);
    }

    public function setEnabled(int $itemId, bool $enabled, ?int $ownerId = null): void
    {
        $item = $this->db->query('SELECT machine_id FROM maintenance_items WHERE id = :id', [':id' => $itemId])->fetch();
        if (!$item) {
            throw new InvalidArgumentException('Maintenance item not found.');
        }
        if ($ownerId !== null && $ownerId > 0 && !$this->machineBelongsToOwner((int)$item['machine_id'], $ownerId)) {
            throw new InvalidArgumentException('Maintenance item not found for this account.');
        }
        $this->db->query('UPDATE maintenance_items SET is_enabled = :enabled WHERE id = :id', [':enabled' => $enabled ? 1 : 0, ':id' => $itemId]);
        $this->refreshMachineLock((int)$item['machine_id']);
    }

    public function complete(int $itemId, ?int $userId, string $notes, ?int $ownerId = null): void
    {
        $pdo = $this->db->getConnection();
        $pdo->beginTransaction();
        try {
            $item = $this->db->query(
                'SELECT mi.*, m.runtime_seconds AS machine_runtime_seconds, COALESCE(s.runtime_seconds, 0) AS service_runtime_seconds
                 FROM maintenance_items mi INNER JOIN machines m ON m.id = mi.machine_id
                 LEFT JOIN services s ON s.id = mi.service_id WHERE mi.id = :id FOR UPDATE',
                [':id' => $itemId]
            )->fetch();
            if (!$item) throw new InvalidArgumentException('Maintenance item was not found.');
            if ($ownerId !== null && $ownerId > 0 && !$this->machineBelongsToOwner((int)$item['machine_id'], $ownerId)) {
                throw new InvalidArgumentException('Maintenance item not found for this account.');
            }

            // Prevent duplicate records from rapid repeated clicks or page refreshes (within 10 seconds)
            $recentCheck = $this->db->query(
                'SELECT id FROM maintenance_history 
                 WHERE maintenance_item_id = :item_id 
                   AND completed_at >= DATE_SUB(NOW(), INTERVAL 10 SECOND)
                 ORDER BY id DESC LIMIT 1',
                [':item_id' => $itemId]
            )->fetch();
            if ($recentCheck) {
                $pdo->commit();
                $this->refreshMachineLock((int)$item['machine_id']);
                return;
            }

            $runtime = $item['service_id'] ? (int) $item['service_runtime_seconds'] : (int) $item['machine_runtime_seconds'];
            $this->db->query(
                'INSERT INTO maintenance_history (maintenance_item_id, completed_by_user_id, completed_at, runtime_at_completion_seconds, notes)
                 VALUES (:item_id, :user_id, NOW(), :runtime, :notes)',
                [':item_id' => $itemId, ':user_id' => $userId, ':runtime' => $runtime, ':notes' => $notes ?: null]
            );
            $this->db->query('UPDATE maintenance_items SET last_completed_at = NOW(), runtime_baseline_seconds = :runtime WHERE id = :id', [':runtime' => $runtime, ':id' => $itemId]);
            $pdo->commit();
            $this->refreshMachineLock((int)$item['machine_id']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Localhost testing helper: advance a reminder's schedule or runtime counter so it
     * becomes immediately due and triggers machine maintenance lock verification.
     */
    public function simulateDue(int $itemId, ?int $ownerId = null): void
    {
        $pdo = $this->db->getConnection();
        $pdo->beginTransaction();
        try {
            $item = $this->db->query(
                'SELECT mi.*, m.runtime_seconds AS machine_runtime_seconds, COALESCE(s.runtime_seconds, 0) AS service_runtime_seconds
                 FROM maintenance_items mi
                 INNER JOIN machines m ON m.id = mi.machine_id
                 LEFT JOIN services s ON s.id = mi.service_id
                 WHERE mi.id = :id AND mi.is_deleted = 0 FOR UPDATE',
                [':id' => $itemId]
            )->fetch();
            if (!$item) {
                throw new InvalidArgumentException('Maintenance item was not found.');
            }
            if ($ownerId !== null && $ownerId > 0 && !$this->machineBelongsToOwner((int) $item['machine_id'], $ownerId)) {
                throw new InvalidArgumentException('Maintenance item not found for this account.');
            }
            if (!(int) ($item['is_enabled'] ?? 0)) {
                throw new InvalidArgumentException('Turn the reminder on before simulating due state.');
            }

            $type = $item['reminder_type'] ?? 'calendar';
            if (in_array($type, ['calendar', 'both'], true) && (int) ($item['calendar_interval_value'] ?? 0) > 0 && !empty($item['calendar_interval_unit'])) {
                $val = (int) $item['calendar_interval_value'];
                $unit = $item['calendar_interval_unit'];
                $targetCompleted = (new DateTimeImmutable())->modify('-' . $val . ' ' . $unit);
                // Ensure edge-of-month date math still evaluates due today or earlier.
                $today = new DateTimeImmutable('today');
                if ($targetCompleted->modify('+' . $val . ' ' . $unit)->format('Y-m-d') > $today->format('Y-m-d')) {
                    $targetCompleted = $targetCompleted->modify('-1 day');
                }
                $this->db->query(
                    'UPDATE maintenance_items SET last_completed_at = :completed_at WHERE id = :id',
                    [':completed_at' => $targetCompleted->format('Y-m-d H:i:s'), ':id' => $itemId]
                );
            }

            if (in_array($type, ['runtime', 'both'], true) && (int) ($item['runtime_interval_seconds'] ?? 0) > 0) {
                $targetRuntime = (int) ($item['runtime_baseline_seconds'] ?? 0) + (int) $item['runtime_interval_seconds'];
                if (!empty($item['service_id'])) {
                    $this->db->query(
                        'UPDATE services SET runtime_seconds = GREATEST(runtime_seconds, :target_runtime) WHERE id = :service_id',
                        [':target_runtime' => $targetRuntime, ':service_id' => (int) $item['service_id']]
                    );
                } else {
                    $this->db->query(
                        'UPDATE machines SET runtime_seconds = GREATEST(runtime_seconds, :target_runtime) WHERE id = :machine_id',
                        [':target_runtime' => $targetRuntime, ':machine_id' => (int) $item['machine_id']]
                    );
                }
            }

            $pdo->commit();
            $this->refreshMachineLock((int) $item['machine_id']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function history(?int $ownerId = null): array
    {
        $result = $this->historyPaginated($ownerId, 1, 20);
        return $result['items'];
    }

    /**
     * Retrieve paginated completed maintenance history.
     *
     * @param int|null $ownerId
     * @param int      $page
     * @param int      $perPage
     * @return array{items: array, total_items: int, page: int, per_page: int, total_pages: int}
     */
    public function historyPaginated(?int $ownerId = null, int $page = 1, int $perPage = 15): array
    {
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);

        $where = '1=1';
        $params = [];

        if ($ownerId !== null && $ownerId > 0) {
            $where .= ' AND (m.owner_id = :owner_id OR m.id IN (SELECT m2.id FROM machines m2 JOIN product_keys pk ON (pk.hardware_serial = m2.machine_code OR pk.hardware_serial = m2.machine_key) WHERE pk.owner_id = :owner_id2))';
            $params = [':owner_id' => $ownerId, ':owner_id2' => $ownerId];
        }

        $countSql = "SELECT COUNT(*) FROM maintenance_history mh 
                     INNER JOIN maintenance_items mi ON mi.id = mh.maintenance_item_id
                     INNER JOIN machines m ON m.id = mi.machine_id
                     WHERE {$where}";
        $totalItems = (int) $this->db->query($countSql, $params)->fetchColumn();

        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $items = $this->db->query(
            "SELECT mh.*, mi.name AS maintenance_name, mi.reminder_type, s.name AS service_name, s.service_key, m.name AS machine_name, u.full_name
             FROM maintenance_history mh 
             INNER JOIN maintenance_items mi ON mi.id = mh.maintenance_item_id
             INNER JOIN machines m ON m.id = mi.machine_id
             LEFT JOIN services s ON s.id = mi.service_id
             LEFT JOIN users u ON u.id = mh.completed_by_user_id
             WHERE {$where}
             ORDER BY mh.completed_at DESC, mh.id DESC LIMIT {$perPage} OFFSET {$offset}",
            $params
        )->fetchAll();

        return [
            'items'       => $items,
            'total_items' => $totalItems,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /** Return the most urgent configured maintenance summary for each service. */
    public function summariesByService(?int $ownerId = null): array
    {
        $summaries = [];
        $rank = ['off' => 0, 'ok' => 1, 'soon' => 2, 'due' => 3, 'overdue' => 4];
        foreach ($this->items($ownerId) as $item) {
            if (!$item['service_id']) {
                continue;
            }
            $serviceId = (int) $item['service_id'];
            if (!isset($summaries[$serviceId]) || $rank[$item['status']] > $rank[$summaries[$serviceId]['status']]) {
                $summaries[$serviceId] = [
                    'name'           => $item['name'],
                    'status'         => $item['status'],
                    'next_due_date'  => $item['next_due_date'],
                    'runtime_status' => in_array($item['reminder_type'], ['runtime', 'both'], true) ? $item['status'] : null,
                ];
            }
        }
        return $summaries;
    }

    /**
     * Return active maintenance alert summaries strictly for a specific machine,
     * including both service-specific and "Entire Machine" reminders.
     */
    public function summariesByMachine(int $machineId): array
    {
        if ($machineId <= 0) {
            return [];
        }

        $rows = $this->db->query(
            'SELECT mi.*, s.name AS service_name, s.service_key AS service_key,
                    m.runtime_seconds AS machine_runtime_seconds,
                    COALESCE(s.runtime_seconds, 0) AS service_runtime_seconds
             FROM maintenance_items mi
             INNER JOIN machines m ON m.id = mi.machine_id
             LEFT JOIN services s ON s.id = mi.service_id
             WHERE mi.machine_id = :mid AND mi.is_deleted = 0 AND mi.is_enabled = 1
             ORDER BY mi.last_completed_at ASC, mi.id ASC',
            [':mid' => $machineId]
        )->fetchAll();

        $rank = ['off' => 0, 'ok' => 1, 'soon' => 2, 'due' => 3, 'overdue' => 4];
        $now = new DateTimeImmutable();
        $list = [];
        foreach ($rows as $row) {
            $eval = $this->evaluateItemState($row, $now);
            $list[] = [
                'id'                       => (int) $row['id'],
                'service_id'               => $row['service_id'] !== null ? (int) $row['service_id'] : null,
                'service_key'              => $row['service_key'] ?? null,
                'name'                     => $row['name'],
                'service_name'             => $row['service_name'] ?: 'Entire Machine',
                'status'                   => $eval['status'],
                'is_due'                   => $eval['is_due'],
                'disable_machine_when_due' => self::$hasDisableWhenDueCol ? !empty($row['disable_machine_when_due']) : true,
                'next_due_date'            => $eval['next_due_date'],
            ];
        }

        usort($list, fn($a, $b) => ($rank[$b['status']] ?? 0) <=> ($rank[$a['status']] ?? 0));
        return $list;
    }

    private function nextDueDate(array $item): ?DateTime
    {
        if (!in_array($item['reminder_type'], ['calendar', 'both'], true) || !$item['calendar_interval_value'] || !$item['calendar_interval_unit']) return null;
        return (new DateTime($item['last_completed_at']))->modify('+' . (int) $item['calendar_interval_value'] . ' ' . $item['calendar_interval_unit']);
    }

    private function status(array $item): string
    {
        return $this->evaluateItemState($item)['status'];
    }
}
