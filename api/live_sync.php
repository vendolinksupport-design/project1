<?php
/**
 * ============================================================
 * VendoLink — Unified Non-Blocking Live Sync API Endpoint
 * ============================================================
 *
 * Streams live snapshots of unread notifications, real-time coin insertions,
 * newly completed transactions, machine telemetry, and scoped page metrics
 * without holding the PHP session file lock across database queries.
 *
 * @package VendoLink
 * @version 1.0
 */

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../models/Machine.php';
require_once __DIR__ . '/../models/Maintenance.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../models/Transaction.php';
require_once __DIR__ . '/../models/Setting.php';

require_auth();

$ownerId           = current_owner_id();
$notifOwnerId      = $ownerId ?: (int) ($_SESSION['user_id'] ?? 0);
$selectedMachineId = current_selected_machine_id($ownerId);

// Release the PHP session file lock immediately so concurrent clicks and forms never stall.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if ($notifOwnerId <= 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden: Invalid user context.']);
    exit;
}

$scope        = strtolower(trim((string) ($_GET['scope'] ?? 'global')));
$allowedScopes = ['global', 'dashboard', 'sales', 'machines', 'maintenance', 'alerts'];
if (!in_array($scope, $allowedScopes, true)) {
    $scope = 'global';
}

$isInitPoll   = !empty($_GET['init']);
$sinceNotifId = max(0, (int) ($_GET['since_notif_id'] ?? 0));
$sinceTxId    = max(0, (int) ($_GET['since_tx_id'] ?? 0));
$sinceCoinSeq = max(0, (int) ($_GET['since_coin_seq'] ?? 0));
$reqMachineId = filter_input(INPUT_GET, 'machine_id', FILTER_VALIDATE_INT) ?: 0;
if ($reqMachineId > 0) {
    $selectedMachineId = $reqMachineId;
}

function format_live_runtime_hours(int $seconds): string
{
    $secs = max(0, $seconds);
    return intdiv($secs, 3600) . 'h ' . intdiv($secs % 3600, 60) . 'm';
}

/**
 * Format a service transaction row consistently for JSON live feeds.
 *
 * @param array<string, mixed> $tx
 * @return array<string, mixed>
 */
function format_live_tx_row(array $tx): array
{
    $txSvcName = !empty($tx['service_name']) ? preg_replace('/\s+Service$/i', '', (string) $tx['service_name']) : '';
    if ($txSvcName === '') {
        $txSvcName = match (strtolower((string) ($tx['service_key'] ?? ''))) {
            'water' => 'Water',
            'soap'  => 'Soap',
            default => 'Service',
        };
    }

    $rawStatus = strtolower((string) ($tx['status'] ?? 'completed'));
    $statusLabel = match ($rawStatus) {
        'completed'   => 'Completed',
        'incomplete'  => 'Incomplete',
        'interrupted' => 'Interrupted',
        'failed'      => 'Unsuccessful',
        'active'      => 'Active',
        'pending'     => 'Pending',
        'cancelled'   => 'Cancelled',
        default       => ucfirst($rawStatus),
    };

    return [
        'id'                   => (int) ($tx['id'] ?? 0),
        'formatted_id'         => $tx['formatted_id'] ?? ('#' . str_pad((string) ($tx['id'] ?? 0), 5, '0', STR_PAD_LEFT)),
        'machine_id'           => (int) ($tx['machine_id'] ?? 0),
        'machine_name'         => $tx['machine_name'] ?? 'Machine 01',
        'service_key'          => strtolower((string) ($tx['service_key'] ?? 'water')),
        'service_name'         => $txSvcName,
        'amount'               => (float) ($tx['amount'] ?? 0),
        'amount_formatted'     => $tx['amount_formatted'] ?? ('₱' . number_format((float) ($tx['amount'] ?? 0), 2)),
        'purchased_time_label' => $tx['purchased_time_label'] ?? Transaction::formatDuration((int) ($tx['runtime_generated_seconds'] ?? 0)),
        'status'               => $rawStatus,
        'status_label'         => $statusLabel,
        'created_at'           => $tx['created_at'] ?? null,
        'formatted_time'       => !empty($tx['created_at']) ? format_date($tx['created_at'], 'M j, Y, g:i A') : '—',
        'time_ago'             => !empty($tx['created_at']) ? time_ago($tx['created_at']) : 'Just now',
    ];
}

/**
 * Build consistent machine owner SQL predicate matching Transaction and Machine models.
 *
 * @return array{sql: string, params: array<string, mixed>}
 */
function build_owner_machine_filter(?int $ownerId, string $alias = 'm', string $prefix = 'own'): array
{
    if ($ownerId === null || $ownerId <= 0) {
        return ['sql' => '1=1', 'params' => []];
    }
    $p1 = ":{$prefix}_oid1";
    $p2 = ":{$prefix}_oid2";
    return [
        'sql'    => "({$alias}.owner_id = {$p1} OR {$alias}.id IN (SELECT m2.id FROM machines m2 JOIN product_keys pk ON (pk.hardware_serial = m2.machine_code OR pk.hardware_serial = m2.machine_key) WHERE pk.owner_id = {$p2}))",
        'params' => [$p1 => $ownerId, $p2 => $ownerId],
    ];
}

try {
    $db               = Database::getInstance();
    $machineModel     = new Machine();
    $maintenanceModel = new Maintenance();
    $notifModel       = new Notification();
    $txModel          = new Transaction();
    $reportModel      = new Report();
    $settingModel     = new Setting();
    $today            = date('Y-m-d');

    // Reconcile offline transitions cleanly before reading notifications or statuses.
    $machineModel->reconcileOfflineMachines($ownerId ?: $notifOwnerId);

    // 1. Notifications Snapshot & Delta
    $latestNotifId = (int) $db->query(
        "SELECT COALESCE(MAX(id), 0) FROM notifications WHERE user_id = :uid AND category != 'financial' AND archived_at IS NULL",
        [':uid' => $notifOwnerId]
    )->fetchColumn();

    $newNotifs = [];
    if (!$isInitPoll && $latestNotifId > $sinceNotifId) {
        $rows = $db->query(
            "SELECT n.id, n.machine_id, n.category, n.type, n.event_key, n.severity, n.gpio_pin, n.title, n.message, n.icon, n.badge, n.is_critical, n.action_link, n.is_read, n.created_at, m.name AS machine_name
             FROM notifications n LEFT JOIN machines m ON m.id=n.machine_id
             WHERE n.user_id = :uid AND n.id > :last_id AND n.category != 'financial' AND n.archived_at IS NULL
             ORDER BY n.created_at DESC, n.id DESC LIMIT 15",
            [':uid' => $notifOwnerId, ':last_id' => $sinceNotifId]
        )->fetchAll();

        foreach ($rows as $r) {
            $newNotifs[] = [
                'id'             => (int) $r['id'],
                'machine_id'     => (int)($r['machine_id'] ?? 0),
                'category'       => $r['category'],
                'type'           => $r['type'],
                'title'          => Notification::cleanDisplayText((string)$r['title']),
                'message'        => Notification::cleanDisplayText((string)$r['message']),
                'icon'           => $r['icon'],
                'badge'          => $r['badge'],
                'is_critical'    => (bool) $r['is_critical'],
                'action_link'    => $r['action_link'] ?: BASE_URL . '/dashboard/alerts.php',
                'is_read'        => (bool) $r['is_read'],
                'event_key'      => $r['event_key'] ?: Notification::eventKeyFromTitle((string)$r['title']),
                'severity'       => $r['severity'] ?: ((bool)$r['is_critical'] ? 'alert' : 'activity'),
                'gpio_pin'       => $r['gpio_pin'],
                'machine_name'   => $r['machine_name'] ?? '',
                'formatted_time' => date('M j, Y g:i A', strtotime($r['created_at'])),
            ];
        }
    }

    $unreadCount = $notifModel->getUnreadCount($notifOwnerId);
    $notifPreferences = [];
    foreach (['machine_offline','water_low','soap_low','float_sensor_activated','machine_online','water_refilled','soap_refilled','coin_received','wash_completed'] as $eventKey) {
        $notifPreferences[$eventKey] = $settingModel->getOwnerNotification($notifOwnerId, 'notif_' . $eventKey . '_web', '1') === '1';
    }
    $notifPayload = [
        'latest_id'      => $latestNotifId,
        'unread_count'   => $unreadCount,
        'summary'        => $notifModel->getSummaryCounts($notifOwnerId),
        'dropdown_items' => $notifModel->getRecentDropdown($notifOwnerId, 5),
        'new_items'      => $newNotifs,
        'event_preferences' => $notifPreferences,
    ];

    // 2. Live Transaction & Coin Insertion Cursors
    $ownFilter = build_owner_machine_filter($ownerId, 'm', 'txown');
    $latestTxId = (int) $db->query(
        "SELECT COALESCE(MAX(st.id), 0)
         FROM service_transactions st
         INNER JOIN machines m ON m.id = st.machine_id
         WHERE {$ownFilter['sql']}",
        $ownFilter['params']
    )->fetchColumn();

    $newTransactions = [];
    if (!$isInitPoll && $latestTxId > $sinceTxId) {
        $recentDelta = $txModel->getPaginated([], 1, 10, $ownerId)['items'] ?? [];
        foreach ($recentDelta as $txRow) {
            if ((int) $txRow['id'] > $sinceTxId) {
                $newTransactions[] = format_live_tx_row($txRow);
            }
        }
    }

    $hasCoinCols = Machine::hasLiveSyncSchema();
    $maxCoinSeq = 0;
    $coinEvents = [];
    if ($hasCoinCols) {
        $coinFilter = build_owner_machine_filter($ownerId, 'm', 'coin');
        $maxCoinSeq = (int) $db->query(
            "SELECT COALESCE(MAX(m.coin_event_seq), 0) FROM machines m WHERE {$coinFilter['sql']}",
            $coinFilter['params']
        )->fetchColumn();

        if (!$isInitPoll && $maxCoinSeq > $sinceCoinSeq) {
            $coinRows = $db->query(
                "SELECT m.id, m.name, m.machine_code, m.live_credit, m.last_coin_amount, m.last_coin_at, m.coin_event_seq
                 FROM machines m
                 WHERE {$coinFilter['sql']} AND m.coin_event_seq > :since_seq
                 ORDER BY m.coin_event_seq DESC LIMIT 10",
                array_merge($coinFilter['params'], [':since_seq' => $sinceCoinSeq])
            )->fetchAll();

            foreach ($coinRows as $cr) {
                $coinEvents[] = [
                    'machine_id'       => (int) $cr['id'],
                    'machine_name'     => $cr['name'] ?: ($cr['machine_code'] ?? 'Machine'),
                    'machine_code'     => $cr['machine_code'] ?? '',
                    'live_credit'      => (float) ($cr['live_credit'] ?? 0),
                    'last_coin_amount' => (float) ($cr['last_coin_amount'] ?? 0),
                    'last_coin_at'     => $cr['last_coin_at'] ?? null,
                    'coin_event_seq'   => (int) ($cr['coin_event_seq'] ?? 0),
                ];
            }
        }
    }

    // 3. Active Selected Machine Snapshot
    $allMachines = $machineModel->getAllActive($ownerId);
    $activeMachine = null;
    if ($selectedMachineId > 0) {
        foreach ($allMachines as $m) {
            if ((int) $m['id'] === $selectedMachineId) {
                $activeMachine = $machineModel->getByIdWithServices((int) $m['id'], $ownerId);
                break;
            }
        }
    }
    if (!$activeMachine) {
        $activeMachine = $machineModel->primaryWithServices($ownerId);
    }

    $todayStats = $reportModel->getSummaryMetrics($today, $today, 'all', $ownerId);
    $activePayload = null;
    if ($activeMachine) {
        $lockDetails = $maintenanceModel->getLockDetails((int) $activeMachine['id']);
        $mLocked     = $lockDetails['locked'];
        $mReason     = $lockDetails['primary_reason'];
        $mStatus     = $activeMachine['calculated_status'] ?? 'offline';
        $isConnected = ($mStatus === 'online');
        $machType    = $activeMachine['machine_type'] ?? 'carwash';

        $servicesByKey = [];
        foreach (($activeMachine['services'] ?? []) as $svc) {
            $servicesByKey[$svc['service_key']] = $svc;
        }
        $waterSvc = $servicesByKey['water'] ?? ($activeMachine['services'][0] ?? null);
        $soapSvc  = $servicesByKey['soap']  ?? ($activeMachine['services'][1] ?? null);

        $waterEnabled = !$mLocked && !empty($waterSvc['is_enabled']);
        $soapEnabled  = !$mLocked && !empty($soapSvc['is_enabled']);
        $waterTankLow = !empty($activeMachine['water_tank_low']);

        if ($mLocked) {
            $coinPowered = false;
        } elseif ($machType === 'carwash') {
            $coinPowered = $isConnected && $waterEnabled && !$waterTankLow;
        } else {
            $coinPowered = $isConnected && ($waterEnabled || $soapEnabled);
        }

        $o1Run  = !empty($waterSvc['is_running']);
        $o1Secs = (int) ($waterSvc['remaining_runtime_seconds'] ?? 0);
        $o2Run  = !empty($soapSvc['is_running']);
        $o2Secs = (int) ($soapSvc['remaining_runtime_seconds'] ?? 0);

        $liveCreditVal = $hasCoinCols ? (float) ($activeMachine['live_credit'] ?? 0.0) : 0.0;
        $activePayload = [
            'id'                 => (int) $activeMachine['id'],
            'name'               => $activeMachine['name'] ?? 'Machine',
            'machine_code'       => $activeMachine['machine_code'] ?? 'Unit 01',
            'status'             => $mStatus,
            'is_connected'       => $isConnected,
            'is_dispensing'      => ($o1Run || $o2Run),
            'ip_address'         => $activeMachine['ip_address'] ?? '192.168.x.x',
            'last_seen'          => !empty($activeMachine['last_seen']) ? time_ago($activeMachine['last_seen']) : 'Never',
            'maintenance_locked' => $mLocked,
            'maintenance_reason' => $mReason,
            'due_items'          => array_map(fn($d) => $d['name'], $lockDetails['due_items']),
            'water_tank_low'     => $waterTankLow,
            'soap_tank_low'      => !empty($activeMachine['soap_tank_low']),
            'live_credit'        => $liveCreditVal,
            'live_credit_label'  => '₱' . number_format($liveCreditVal, 2),
            'last_coin_amount'   => $hasCoinCols && $activeMachine['last_coin_amount'] !== null ? (float) $activeMachine['last_coin_amount'] : null,
            'last_coin_at'       => $hasCoinCols ? ($activeMachine['last_coin_at'] ?? null) : null,
            'coin_event_seq'     => $hasCoinCols ? (int) ($activeMachine['coin_event_seq'] ?? 0) : 0,
            'coin_slot'          => [
                'powered' => $coinPowered,
                'label'   => $isConnected ? ($coinPowered ? '12V Powered' : 'Disabled') : 'OFF',
                'subtext' => $isConnected
                    ? ($mLocked
                        ? ('Under maintenance: Needs ' . ($mReason ?: 'service'))
                        : ($coinPowered ? 'HW-482 relay closed - 12V coin acceptance active' : '12V supply cut off'))
                    : 'No controller heartbeat - 12V coin power disconnected',
            ],
            'outlet1'            => [
                'key'               => $waterSvc['service_key'] ?? 'water',
                'name'              => $waterSvc['name'] ?? 'Outlet 1',
                'is_running'        => $o1Run,
                'is_enabled'        => !empty($waterSvc['is_enabled']),
                'state'             => $isConnected ? ($o1Run ? 'RUNNING' : 'STANDBY (IDLE)') : 'DE-ENERGIZED (OFF)',
                'remaining_seconds' => $o1Secs,
                'remaining_clock'   => sprintf('%02d:%02d', intdiv($o1Secs, 60), $o1Secs % 60),
                'total_runtime'     => format_live_runtime_hours((int) ($waterSvc['runtime_seconds'] ?? 0)),
                'tank_sensor'       => Machine::getOutletSensorStatus($activeMachine, $waterSvc ?? [], 1),
            ],
            'outlet2'            => [
                'key'               => $soapSvc['service_key'] ?? 'soap',
                'name'              => $soapSvc['name'] ?? 'Outlet 2',
                'is_running'        => $o2Run,
                'is_enabled'        => !empty($soapSvc['is_enabled']),
                'state'             => $isConnected ? ($o2Run ? 'RUNNING' : 'STANDBY (IDLE)') : 'DE-ENERGIZED (OFF)',
                'remaining_seconds' => $o2Secs,
                'remaining_clock'   => sprintf('%02d:%02d', intdiv($o2Secs, 60), $o2Secs % 60),
                'total_runtime'     => format_live_runtime_hours((int) ($soapSvc['runtime_seconds'] ?? 0)),
                'tank_sensor'       => Machine::getOutletSensorStatus($activeMachine, $soapSvc ?? [], 2),
            ],
            'runtime'            => [
                'today_seconds'   => (int) ($todayStats['total_purchased_seconds'] ?? 0),
                'today_formatted' => $isConnected ? ($todayStats['formatted_runtime'] ?? '0m 00s') : 'Unavailable (Awaiting ESP32)',
                'is_available'    => $isConnected,
            ],
        ];
    }

    // 4. Scoped Data Blocks
    $scopeData = null;
    if ($scope === 'dashboard') {
        $maintItems = $maintenanceModel->items($ownerId);
        $dueNames = [];
        foreach ($maintItems as $mi) {
            if (in_array($mi['status'], ['soon', 'due', 'overdue'], true)) {
                $dueNames[] = $mi['name'];
            }
        }
        $recentItems = $txModel->getPaginated([], 1, 5, $ownerId)['items'] ?? [];
        $machinesBreakdown = (count($allMachines) > 1 && $ownerId > 0)
            ? $reportModel->getFleetMachineMetrics($ownerId, $today, $today)
            : [];
        $machineAlerts = ($activeMachine && ($activeMachine['machine_type'] ?? 'carwash') === 'carwash')
            ? array_values(array_filter($machineModel->getMachineAlerts($activeMachine, $maintItems), fn($a) => str_contains($a['title'], 'Tank')))
            : [];

        $scopeData = [
            'today_stats'         => $todayStats,
            'today_chart'         => $reportModel->getTimeSeries($today, $today, 'today', 'all', $ownerId),
            'recent_transactions' => array_map('format_live_tx_row', $recentItems),
            'maintenance_banner'  => [
                'has_due'      => !empty($dueNames),
                'due_count'    => count($dueNames),
                'total_count'  => count($maintItems),
                'due_preview'  => array_slice($dueNames, 0, 3),
                'has_more'     => count($dueNames) > 3,
            ],
            'tank_alerts'         => $machineAlerts,
            'machines_breakdown'  => array_map(static function (array $row): array {
                return [
                    'id'           => (int) $row['id'],
                    'name'         => $row['name'],
                    'status'       => $row['status'] ?? 'offline',
                    'revenue'      => (float) ($row['period_revenue'] ?? 0),
                    'transactions' => (int) ($row['period_transactions'] ?? 0),
                ];
            }, $machinesBreakdown),
        ];
    } elseif ($scope === 'sales') {
        $period        = strtolower(trim((string) ($_GET['period'] ?? 'today')));
        $period        = in_array($period, ['today', 'week', 'month', 'year', 'all'], true) ? $period : 'today';
        $salesMachine  = trim((string) ($_GET['machine'] ?? 'all'));
        $salesService  = strtolower(trim((string) ($_GET['service'] ?? 'all')));
        $salesMachId   = ($salesMachine !== 'all' && $salesMachine !== '') ? (int) $salesMachine : null;
        $salesSvc      = in_array($salesService, ['all', 'water', 'soap'], true) ? $salesService : 'all';
        $recentSales   = $txModel->getPaginated(['status' => 'completed'], 1, 5, $ownerId)['items'] ?? [];
        $balMachineId  = $selectedMachineId ?: (int) ($activeMachine['id'] ?? 0);
        $cashBalance   = $balMachineId > 0 ? $txModel->getExpectedCashBalance($balMachineId, is_admin() ? null : $ownerId) : ['success' => false];

        $scopeData = [
            'lifetime'            => $txModel->getAuditMetrics([], $ownerId),
            'analytics'           => $reportModel->getSalesAnalytics($period, $ownerId, $salesMachId, $salesSvc),
            'recent_transactions' => array_map('format_live_tx_row', $recentSales),
            'cash_balance'        => !empty($cashBalance['success']) ? [
                'machine_id'         => $balMachineId,
                'expected_balance'   => (float) $cashBalance['expected_balance'],
                'formatted_expected' => '₱' . number_format((float) $cashBalance['expected_balance'], 2),
            ] : null,
        ];
    } elseif ($scope === 'machines') {
        $maintItems = $maintenanceModel->items($ownerId);
        $mAlerts = $activeMachine ? $machineModel->getMachineAlerts($activeMachine, $maintItems) : [];
        $scopeData = [
            'switcher' => array_map(static fn($m) => [
                'id'     => (int) $m['id'],
                'status' => $m['calculated_status'] ?? 'offline',
            ], $allMachines),
            'alerts'   => $mAlerts,
        ];
    } elseif ($scope === 'maintenance') {
        $items = $maintenanceModel->items($ownerId);
        $mapped = [];
        foreach ($items as $it) {
            $curSecs = (int) ($it['current_runtime_seconds'] ?? 0);
            $intSecs = (int) ($it['runtime_interval_seconds'] ?? 0);
            $usedSecs = max(0, $curSecs - (int) ($it['runtime_baseline_seconds'] ?? 0));
            $mapped[] = [
                'id'              => (int) $it['id'],
                'status'          => $it['status'],
                'is_due'          => !empty($it['is_due']),
                'used_seconds'    => $usedSecs,
                'interval_seconds'=> $intSecs,
                'next_due_label'  => !empty($it['next_due_date']) ? $it['next_due_date']->format('M j, Y') : 'Runtime only',
            ];
        }
        $scopeData = ['items' => $mapped];
    }

    echo json_encode([
        'success'     => true,
        'scope'       => $scope,
        'server_time' => date('Y-m-d H:i:s'),
        'state_hash'  => "{$latestNotifId}:{$unreadCount}:{$latestTxId}:{$maxCoinSeq}",
        'notif'       => $notifPayload,
        'events'      => [
            'latest_tx_id'      => $latestTxId,
            'latest_coin_seq'   => $maxCoinSeq,
            'new_transactions'  => $newTransactions,
            'coin_events'       => $coinEvents,
            'web_notif_enabled' => ($settingModel->getOwnerNotification($notifOwnerId, 'inapp_notif_enabled', '1') === '1'),
            'sound_enabled' => ($settingModel->getOwnerNotification($notifOwnerId, 'notif_sound_enabled', '1') === '1'),
            'sound_critical' => ($settingModel->getOwnerNotification($notifOwnerId, 'notif_sound_critical', '1') === '1'),
            'sound_machine' => ($settingModel->getOwnerNotification($notifOwnerId, 'notif_sound_machine', '1') === '1'),
            'sound_transaction' => ($settingModel->getOwnerNotification($notifOwnerId, 'notif_sound_transaction', '1') === '1'),
            'quiet_hours_active' => $settingModel->isQuietHoursActive($notifOwnerId),
        ],
        'switcher'       => array_map(static fn($m) => [
            'id'     => (int) $m['id'],
            'status' => $m['calculated_status'] ?? 'offline',
        ], $allMachines),
        'active_machine' => $activePayload,
        'data'           => $scopeData,
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('[VendoLink][LiveSync] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Live sync temporarily unavailable.']);
}
