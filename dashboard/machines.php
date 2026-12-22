<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../models/Machine.php';
require_once __DIR__ . '/../models/Maintenance.php';
require_once __DIR__ . '/../controllers/MachineController.php';

require_role([ROLE_ADMIN, ROLE_OWNER]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_hardware_unified') {
        (new MachineController())->saveHardwareUnified();
    } elseif ($action === 'save_lcd_config') {
        (new MachineController())->saveLcdConfiguration();
    } elseif ($action === 'apply_machine_template') {
        (new MachineController())->applyMachineTemplate();
    } elseif ($action === 'claim_machine' || $action === 'add_machine') {
        (new MachineController())->claimMachine();
    } else {
        (new MachineController())->saveServiceConfiguration();
    }
}

$pageTitle = term('machines', 'Machines');
$currentPage = 'machines';
$user = current_user();

$ownerId = current_owner_id();
$machineModel = new Machine();
$allMachines = $machineModel->getAllActive($ownerId);

// Resolve currently selected machine context
$selectedMachineId = current_selected_machine_id($ownerId);
$machine = null;
if ($selectedMachineId > 0) {
    $machine = $machineModel->getByIdWithServices($selectedMachineId, $ownerId);
}
if (!$machine && !empty($allMachines)) {
    $machine = $machineModel->getByIdWithServices((int)$allMachines[0]['id'], $ownerId);
}
if (!$machine) {
    $machine = $machineModel->primaryWithServices($ownerId);
}

$maintenanceModel = new Maintenance();
$lockDetails = $machine ? $maintenanceModel->getLockDetails((int)$machine['id']) : ['locked' => false, 'due_items' => [], 'primary_reason' => null];
$maintenanceLocked = $lockDetails['locked'];
$maintenanceSummaries = $machine ? $maintenanceModel->summariesByMachine((int)$machine['id']) : [];

$machineAlerts = $machine ? $machineModel->getMachineAlerts($machine, $maintenanceSummaries) : [];
$recentActivities = $machine ? $machineModel->getOperationalActivity(5, null, $ownerId) : [];

function service_time_label(int $seconds): string {
    return sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
}

function service_runtime_label(int $seconds): string {
    return intdiv($seconds, 3600) . 'h ' . intdiv($seconds % 3600, 60) . 'm';
}

function runtime_clock_label(int $seconds): string {
    return sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle) ?> — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= e((string) filemtime(ROOT_PATH . '/assets/css/app.css')) ?>">

    <!-- Scoped LCD 2004A Simulator & Machine Profile Styles -->
    <style>
        .lcd-sim-card {
            background: #0f172a;
            border: 1px solid rgba(148, 163, 184, 0.12);
            border-radius: 14px;
            padding: 1.25rem;
            box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.5);
        }
        .lcd-matrix-box {
            background: #020914;
            border: 2px solid #0e7490;
            border-radius: 10px;
            padding: 1rem;
            box-shadow: inset 0 0 20px rgba(6, 182, 212, 0.25), 0 0 25px rgba(6, 182, 212, 0.15);
            font-family: 'Consolas', 'Courier New', monospace;
            color: #67e8f9;
        }
        .lcd-direct-input {
            background: rgba(8, 47, 73, 0.45) !important;
            border: 1px solid rgba(6, 182, 212, 0.35) !important;
            color: #67e8f9 !important;
            font-family: 'Consolas', 'Courier New', monospace !important;
            text-shadow: 0 0 6px rgba(103, 232, 249, 0.6);
            letter-spacing: 0.12em;
            font-size: 0.95rem;
            padding-right: 3.4rem !important;
            transition: all 0.2s ease;
        }
        .lcd-direct-input:focus {
            background: rgba(8, 47, 73, 0.75) !important;
            border-color: #22d3ee !important;
            box-shadow: 0 0 10px rgba(34, 211, 238, 0.4) !important;
            outline: none !important;
        }
        .squircle-badge {
            box-sizing: border-box;
            width: 44px;
            height: 44px;
            padding: 0;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.25s ease;
            flex-shrink: 0;
            cursor: pointer;
        }
        .squircle-badge:hover {
            transform: scale(1.05);
            box-shadow: 0 0 14px rgba(6, 182, 212, 0.35);
        }
        .icon-opt-btn {
            transition: all 0.2s ease;
            cursor: pointer;
        }
        .icon-opt-btn:hover {
            transform: translateY(-1px);
        }

        /* Compact Integrated Toggle Switch (Zero Text) */
        .integrated-switch {
            position: relative;
            display: inline-block;
            width: 44px;
            height: 24px;
            cursor: pointer;
            user-select: none;
            margin-bottom: 0;
        }
        .integrated-switch input {
            opacity: 0;
            width: 0;
            height: 0;
            position: absolute;
        }
        .integrated-slider {
            position: absolute;
            inset: 0;
            border-radius: 9999px;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            background: #334155;
            border: 1px solid #475569;
            box-shadow: inset 0 2px 4px rgba(0,0,0,0.3);
        }
        .integrated-knob {
            position: absolute;
            top: 2px;
            left: 2px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #ffffff;
            box-shadow: 0 2px 5px rgba(0,0,0,0.4);
            transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .integrated-switch input:checked + .integrated-slider {
            background: #0284c7;
            border-color: #38bdf8;
            box-shadow: 0 0 10px rgba(56, 189, 248, 0.35);
        }
        .integrated-switch input:checked + .integrated-slider .integrated-knob {
            transform: translateX(20px);
        }
        .integrated-switch input:not(:checked) + .integrated-slider {
            background: #334155;
            border-color: #475569;
        }
        .integrated-switch input:not(:checked) + .integrated-slider .integrated-knob {
            transform: translateX(0);
        }

        /* Floating Icon Selection Overlay Popover */
        .icon-overlay-popover {
            width: min(240px, calc(100vw - 2.5rem)) !important;
            min-width: 0 !important;
            max-width: calc(100vw - 2.5rem) !important;
            transition: all 0.18s cubic-bezier(0.4, 0, 0.2, 1);
            transform-origin: top left;
        }
        .icon-overlay-popover.hidden-popover {
            opacity: 0;
            pointer-events: none;
            transform: scale(0.95) translateY(-6px);
            display: none !important;
        }
        .icon-overlay-popover.show-popover {
            opacity: 1;
            pointer-events: auto;
            transform: scale(1) translateY(0);
            display: block !important;
        }
        @media (max-width: 576px) {
            .lcd-sim-card {
                padding: 1rem 0.85rem;
            }
            .lcd-matrix-box {
                padding: 0.75rem 0.6rem;
            }
            .lcd-direct-input {
                font-size: 0.8rem !important;
                letter-spacing: 0.05em !important;
            }
        }
    </style>
    <link rel="icon" type="image/svg+xml" href="<?= ASSETS_URL ?>/images/favicon.svg?v=<?= e((string) filemtime(ROOT_PATH . '/assets/images/favicon.svg')) ?>">
</head>
<body class="dashboard-body">
<div class="app-shell">
    <?php require_once __DIR__ . '/../views/layouts/sidebar.php'; ?>
    <div class="main-content" id="mainContent">
        <?php require_once __DIR__ . '/../views/layouts/topnav.php'; ?>
        <main class="page-content" id="pageContent">
            <?php if ($flashHtml = render_flash()): ?><div class="flash-container mb-3"><?= $flashHtml ?></div><?php endif; ?>
            <div class="page-header mb-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                <div>
                    <h1 class="page-title"><i class="bi bi-hdd-stack me-2"></i><?= term('machines') ?></h1>
                    <p class="page-subtitle mb-0">Configure services, LCD display templates, and telemetry for your connected machines.</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-warning text-dark fw-bold px-3 py-2 shadow-sm d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#addMachineModal">
                        <i class="bi bi-plus-circle-fill"></i> Add Another Machine
                    </button>
                </div>
            </div>

            <?php if (count($allMachines) > 1): ?>
            <!-- Machine Quick Switcher Bar -->
            <div class="p-3 mb-4 rounded-3 border border-secondary border-opacity-25" style="background: rgba(15, 23, 42, 0.65);">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="small text-muted text-uppercase fw-bold letter-spacing-1"><i class="bi bi-collection me-1 text-info"></i>Your Connected Machines (<?= count($allMachines) ?>)</span>
                    <span class="small text-muted d-none d-md-inline">Click a machine to manage its live configuration:</span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($allMachines as $mItem):
                        $isCurrent = ($machine && (int)$mItem['id'] === (int)$machine['id']);
                        $mItemStat = $mItem['calculated_status'] ?? 'offline';
                        $mItemDot = ($mItemStat === 'online') ? 'status-online' : (($mItemStat === 'stale') ? 'status-warning' : 'status-offline');
                        $mItemBadge = ($mItemStat === 'online') ? 'bg-success text-success' : (($mItemStat === 'stale') ? 'bg-warning text-warning' : 'bg-secondary text-secondary');
                    ?>
                    <a href="<?= BASE_URL ?>/dashboard/switch_machine.php?id=<?= (int)$mItem['id'] ?>&return_to=<?= urlencode(BASE_URL . '/dashboard/machines.php') ?>" 
                       class="btn btn-sm d-flex align-items-center gap-2 px-3 py-2 text-start rounded-3 <?= $isCurrent ? 'btn-info text-dark fw-bold shadow-sm' : 'btn-dark border-secondary border-opacity-25 text-light' ?>"
                       style="min-width: 0; flex: 1 1 175px; max-width: 100%;">
                        <span class="status-dot <?= $mItemDot ?>"></span>
                        <div class="min-w-0 flex-grow-1 text-truncate">
                            <div class="text-truncate" style="font-size: 0.85rem;"><?= e($mItem['name']) ?></div>
                            <div class="font-monospace small <?= $isCurrent ? 'text-dark opacity-75' : 'text-muted' ?>" style="font-size: 0.72rem;"><?= e($mItem['machine_code']) ?></div>
                        </div>
                        <span class="badge <?= $isCurrent ? 'bg-dark text-info' : $mItemBadge ?> bg-opacity-25 rounded-pill px-2 py-0.5" style="font-size: 0.68rem;">
                            <?= ucfirst($mItemStat) ?>
                        </span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!$machine): ?>
                <div class="p-5 text-center rounded-3 border border-secondary border-opacity-25 my-4" style="background: rgba(15, 23, 42, 0.75);">
                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 64px; height: 64px; background: rgba(56, 189, 248, 0.15); color: #38bdf8;">
                        <i class="bi bi-hdd-network fs-2"></i>
                    </div>
                    <h4 class="text-light fw-bold mb-2">No Vending Machines Registered</h4>
                    <p class="text-secondary small mb-4" style="max-width: 480px; margin: 0 auto;">
                        Connect your first VendoLink machine using the Product Activation Key provided on the physical machine sticker.
                    </p>
                    <button type="button" class="btn btn-warning text-dark fw-bold px-4 py-2" data-bs-toggle="modal" data-bs-target="#addMachineModal">
                        <i class="bi bi-plus-circle-fill me-1"></i> Add Your First Machine
                    </button>
                </div>
            <?php else: ?>
                <?php
                $calcStatus = $machine['calculated_status'] ?? 'offline';
                $statusColor = ($calcStatus === 'online') ? 'success' : 'danger';
                $statusLabel = ($calcStatus === 'online') ? term('online') : term('offline');
                $machineType = $machine['machine_type'] ?? 'carwash';
                $typeBadge = Machine::getMachineTypeBadge($machineType);
                ?>

                <!-- 1. MACHINE STATUS / HEADER -->
                <div class="row g-4 mb-4 mh-summary-row">
                    <div class="col-12 col-xxl-6">
                        <div class="mh-card">
                            <div class="mh-header">
                                <div class="mh-header-left">
                                    <div class="mh-icon-wrap">
                                        <i class="bi bi-hdd-network-fill mh-icon"></i>
                                    </div>
                                    <div class="mh-title-group">
                                        <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                            <h3 class="mh-name mb-0"><?= e($machine['name']) ?></h3>
                                            <span class="badge bg-<?= $typeBadge['color'] ?>-subtle text-<?= $typeBadge['color'] ?> border border-<?= $typeBadge['color'] ?> border-opacity-25 rounded-pill px-2.5 py-0.5" style="font-size: 0.72rem;">
                                                <i class="bi <?= $typeBadge['icon'] ?> me-1"></i><?= e($typeBadge['label']) ?>
                                            </span>
                                            <?php if ($maintenanceLocked): ?>
                                            <span class="badge bg-warning-subtle text-warning border border-warning border-opacity-25 rounded-pill px-2.5 py-0.5" style="font-size: 0.72rem;"><i class="bi bi-tools me-1"></i>Unavailable — Under Maintenance</span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="mh-code"><?= e($machine['machine_code']) ?> &bull; KEY: <?= e($machine['machine_key']) ?></span>
                                    </div>
                                </div>
                                <span class="badge bg-<?= $statusColor ?> rounded-pill mh-status-badge" id="mhMachineStatusBadge">
                                    <i class="bi bi-circle-fill me-1"></i><?= $statusLabel ?>
                                </span>
                            </div>

                            <div id="mhMaintAlertWrap">
                            <?php if ($maintenanceLocked && !empty($lockDetails['due_items'])):
                                $dueTaskLabels = array_map(fn($d) => $d['name'], $lockDetails['due_items']);
                            ?>
                            <div class="alert alert-warning py-2 px-3 mb-3 small d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div>
                                    <i class="bi bi-tools me-1"></i>
                                    <strong>Needs: <?= e(implode(', ', $dueTaskLabels)) ?></strong> — This machine is disabled for customers until completed.
                                </div>
                                <a href="<?= BASE_URL ?>/dashboard/maintenance.php" class="btn btn-sm btn-warning text-dark fw-semibold py-0.5 px-2.5">Mark Done</a>
                            </div>
                            <?php endif; ?>
                            </div>

                            <div class="mh-grid">
                                <div class="mh-box">
                                    <span class="mh-box-label">ESP32 Controller</span>
                                    <span id="mhBoxEsp32" class="mh-box-status status-<?= $calcStatus === 'online' ? 'good' : ($calcStatus === 'stale' ? 'warning' : 'bad') ?>">
                                        <i class="bi bi-circle-fill fs-6"></i> <?= $calcStatus === 'online' ? 'Connected' : ($calcStatus === 'stale' ? 'Unstable' : 'Disconnected') ?>
                                    </span>
                                </div>
                                <div class="mh-box">
                                    <span class="mh-box-label">Wi-Fi</span>
                                    <span id="mhBoxWifi" class="mh-box-status status-<?= $calcStatus === 'online' ? 'good' : ($calcStatus === 'stale' ? 'warning' : 'bad') ?>">
                                        <i class="bi bi-circle-fill fs-6"></i> <?= $calcStatus === 'online' ? 'Connected' : ($calcStatus === 'stale' ? 'Unstable' : 'Disconnected') ?>
                                    </span>
                                </div>
                                <div class="mh-box">
                                    <span class="mh-box-label">VendoLink Server</span>
                                    <span class="mh-box-status status-good">
                                        <i class="bi bi-circle-fill fs-6"></i> Connected
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-xxl-6">
                        <div class="mh-card">
                            <div class="mh-title"><i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>Alerts</div>
                            <div class="alert-box-container" id="mhAlertsBox">
                                <?php if (empty($machineAlerts)): ?>
                                    <div class="alert-banner-ok">
                                        <i class="bi bi-check-circle-fill fs-5"></i>
                                        <span>No active issues</span>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($machineAlerts as $alert): ?>
                                        <div class="alert-banner-<?= $alert['type'] === 'danger' ? 'issue' : 'warning' ?>">
                                            <i class="bi <?= e($alert['icon']) ?> fs-5 mt-0.5"></i>
                                            <div>
                                                <strong class="d-block mb-0.5"><?= e($alert['title']) ?></strong>
                                                <span class="small opacity-90"><?= e($alert['message']) ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- UNIFIED MACHINE HARDWARE & SERVICE CONTROLLER PANEL -->
                <div class="report-section-card mb-4 text-light p-3 p-md-4 rounded-3" style="border: 1px solid rgba(56, 189, 248, 0.25); background: rgba(15, 23, 42, 0.75);">
                    <form id="unifiedHardwareForm" method="POST" action="">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_hardware_unified">
                        <input type="hidden" name="machine_id" value="<?= (int)$machine['id'] ?>">

                        <!-- Panel Header: Profile Switcher (Zero Emojis, Live Instant Change, No Apply Button) -->
                        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between pb-3 mb-3 border-bottom border-secondary border-opacity-25 gap-3">
                            <div>
                                <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                    <div class="p-2 rounded-3 text-info d-flex align-items-center justify-content-center" style="background: rgba(14,165,233,.12); border: 1px solid rgba(14,165,233,.25);">
                                        <i class="bi bi-hdd-rack fs-5"></i>
                                    </div>
                                    <h5 class="fw-bold mb-0 text-white">Machine Hardware &amp; Service Controller</h5>
                                    <span id="activeProfileBadge" class="badge bg-<?= $typeBadge['color'] ?>-subtle text-<?= $typeBadge['color'] ?> border border-<?= $typeBadge['color'] ?> border-opacity-25 rounded-pill px-2.5 py-0.5" style="font-size: 0.72rem;">
                                        Active: <?= e($typeBadge['label']) ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Profile Switcher Dropdown -->
                            <div class="d-flex align-items-center">
                                <div class="input-group input-group-sm w-100 w-sm-auto">
                                    <span class="input-group-text bg-dark text-slate-300 border-secondary border-opacity-25 small fw-semibold">
                                        <i class="bi bi-sliders text-info me-1"></i> Profile
                                    </span>
                                    <select name="machine_template" id="machineTemplateSelect" class="form-select bg-dark text-light border-secondary border-opacity-25" style="min-width: 0; max-width: 100%;">
                                        <option value="carwash" <?= $machineType === 'carwash' ? 'selected' : '' ?>>Carwash Vendo</option>
                                        <option value="air_blower" <?= $machineType === 'air_blower' ? 'selected' : '' ?>>Tire Air &amp; Blower</option>
                                        <option value="preset_1" <?= $machineType === 'preset_1' ? 'selected' : '' ?>>Preset 1 (Custom Dual)</option>
                                        <option value="preset_2" <?= $machineType === 'preset_2' ? 'selected' : '' ?>>Preset 2 (Custom Dual)</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- 1. DIRECT-EDITABLE LCD DISPLAY -->
                        <div class="mb-4">
                            <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-display text-info fs-6"></i>
                                    <span class="small fw-bold text-slate-200 text-uppercase letter-spacing-1">LCD Screen Display</span>
                                </div>
                                <div class="d-flex align-items-center gap-1.5">
                                    <button type="button" id="btnResetToProfile" class="btn btn-outline-secondary btn-sm py-0.5 px-2 text-slate-300" style="font-size: 0.72rem;" title="Reset lines to selected profile defaults">
                                        <i class="bi bi-arrow-counterclockwise me-1 text-info"></i>Reset Defaults
                                    </button>
                                    <button type="button" id="btnClearLcd" class="btn btn-outline-secondary btn-sm py-0.5 px-2 text-slate-400" style="font-size: 0.72rem;" title="Clear all lines">
                                        <i class="bi bi-eraser me-1"></i>Clear
                                    </button>
                                </div>
                            </div>

                            <!-- Single Direct-Editable 2004A Bezel -->
                            <div class="lcd-matrix-box">
                                <!-- 4 Directly Editable Lines (maxlength 20) -->
                                <div class="d-flex flex-column gap-2">
                                    <div class="position-relative d-flex align-items-center">
                                        <input type="text" maxlength="20" id="lcdLine1" name="lcd_line1" class="form-control form-control-sm lcd-direct-input text-uppercase px-3 py-2" value="<?= e($machine['lcd_line1'] ?? '== VendoLink v3.0 ==') ?>" autocomplete="off" spellcheck="false">
                                        <span id="cntLine1" class="position-absolute end-0 pe-3 font-monospace pointer-events-none" style="font-size: 0.7rem; color: rgba(103,232,249,0.5);">20/20</span>
                                    </div>

                                    <div class="position-relative d-flex align-items-center">
                                        <input type="text" maxlength="20" id="lcdLine2" name="lcd_line2" class="form-control form-control-sm lcd-direct-input text-uppercase px-3 py-2" value="<?= e($machine['lcd_line2'] ?? 'WELCOME CUSTOMER!') ?>" autocomplete="off" spellcheck="false">
                                        <span id="cntLine2" class="position-absolute end-0 pe-3 font-monospace pointer-events-none" style="font-size: 0.7rem; color: rgba(103,232,249,0.5);">20/20</span>
                                    </div>

                                    <div class="position-relative d-flex align-items-center">
                                        <input type="text" maxlength="20" id="lcdLine3" name="lcd_line3" class="form-control form-control-sm lcd-direct-input text-uppercase px-3 py-2" value="<?= e($machine['lcd_line3'] ?? 'INSERT COIN FIRST!') ?>" autocomplete="off" spellcheck="false">
                                        <span id="cntLine3" class="position-absolute end-0 pe-3 font-monospace pointer-events-none" style="font-size: 0.7rem; color: rgba(103,232,249,0.5);">20/20</span>
                                    </div>

                                    <div class="position-relative d-flex align-items-center">
                                        <input type="text" maxlength="20" id="lcdLine4" name="lcd_line4" class="form-control form-control-sm lcd-direct-input text-uppercase px-3 py-2" value="<?= e($machine['lcd_line4'] ?? 'WATER:P5 | SOAP:P5') ?>" autocomplete="off" spellcheck="false">
                                        <span id="cntLine4" class="position-absolute end-0 pe-3 font-monospace pointer-events-none" style="font-size: 0.7rem; color: rgba(103,232,249,0.5);">20/20</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Divider -->
                        <hr class="border-secondary border-opacity-25 my-4">

                        <!-- 2. DUAL SWITCHED OUTLETS WITH 4 SQUIRCLE ICONS -->
                        <div class="mb-4">
                            <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-plug-fill text-info fs-5"></i>
                                    <h5 class="fw-bold mb-0 text-white">Machine Outlets</h5>
                                </div>
                            </div>

                            <div class="row g-4">
                            <?php foreach ($machine['services'] as $idx => $service):
                                $outletNum = $idx + 1;
                                $gpioPin = ($outletNum === 1) ? 25 : 33;
                                $serviceId = (int)$service['id'];
                                $serviceKey = e($service['service_key']);
                                $serviceTitle = !empty($service['name']) ? $service['name'] : ($outletNum === 1 ? 'Water Service' : 'Soap Service');
                                $serviceType = $service['type'] ?? ($outletNum === 1 ? 'water' : 'soap');
                                $serviceIcon = $service['icon'] ?? ($outletNum === 1 ? 'water' : 'soap');
                                $isRunning = (bool)($service['is_running'] ?? false);
                                $maintenanceSummary = $maintenanceSummaries[$service['service_key']] ?? null;
                                if (!$maintenanceSummary && is_array($maintenanceSummaries)) {
                                    $machineWideDueSummary = null;
                                    foreach ($maintenanceSummaries as $sumItem) {
                                        if (!is_array($sumItem)) {
                                            continue;
                                        }
                                        $sumServiceId = (int) ($sumItem['service_id'] ?? 0);
                                        $sumServiceKey = $sumItem['service_key'] ?? '';
                                        if ($sumServiceId === $serviceId || ($sumServiceKey !== '' && $sumServiceKey === $service['service_key'])) {
                                            $maintenanceSummary = $sumItem;
                                            break;
                                        }
                                        if ($sumServiceId === 0 && !empty($sumItem['is_due']) && $machineWideDueSummary === null) {
                                            $machineWideDueSummary = $sumItem;
                                        }
                                    }
                                    if (!$maintenanceSummary && !empty($maintenanceLocked) && $machineWideDueSummary !== null) {
                                        $maintenanceSummary = $machineWideDueSummary;
                                    }
                                }
                                $sensorStatus = Machine::getOutletSensorStatus($machine, $service, $outletNum);
                            ?>
                                <div class="col-12 col-lg-6">
                                    <div class="service-section-box p-3 p-md-4 rounded-3 h-100" style="background: rgba(15,23,42,0.85); border: 1px solid rgba(148,163,184,0.15); overflow: visible !important;" data-service-section="<?= $serviceKey ?>">
                                        <input type="hidden" name="services[<?= $serviceId ?>][id]" value="<?= $serviceId ?>">
                                        <input type="hidden" name="services[<?= $serviceId ?>][key]" value="<?= $serviceKey ?>">
                                        <input type="hidden" name="services[<?= $serviceId ?>][coin_value]" value="<?= number_format((float)($service['coin_value'] ?? 5.0), 2, '.', '') ?>">
                                        <input type="hidden" name="services[<?= $serviceId ?>][icon]" id="out<?= $outletNum ?>InputIcon" value="<?= e($serviceIcon) ?>">
                                        <input type="hidden" name="services[<?= $serviceId ?>][type]" id="out<?= $outletNum ?>InputType" value="<?= e($serviceType) ?>">

                                        <!-- Outlet Card Header: Squircle Icon Badge + Name & GPIO -->
                                        <div class="d-flex align-items-start justify-content-between flex-wrap mb-3 gap-2">
                                            <div class="d-flex align-items-center min-w-0" style="gap: 12px; flex: 1 1 180px;">
                                                <div class="position-relative" style="z-index: 1020;">
                                                    <button type="button" onclick="toggleIconOverlay(<?= $outletNum ?>)" id="out<?= $outletNum ?>IconBadge" class="squircle-badge shadow-sm position-relative border-0" style="background: rgba(<?= $outletNum === 1 ? '6,182,212' : '245,158,11' ?>,.15); border: 1px solid rgba(<?= $outletNum === 1 ? '6,182,212' : '245,158,11' ?>,.35) !important; color: <?= $outletNum === 1 ? '#22d3ee' : '#fbbf24' ?>; cursor: pointer;" title="Click to choose a new icon">
                                                        <?php if ($serviceIcon === 'water'): ?>
                                                            <i class="bi bi-droplet-fill fs-5"></i>
                                                        <?php elseif ($serviceIcon === 'soap'): ?>
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                                <circle cx="9.5" cy="14.5" r="5" fill="rgba(245, 158, 11, 0.25)"/>
                                                                <path d="M8 12.5a2 2 0 0 1 2-1" stroke="#ffffff" stroke-width="1.2"/>
                                                                <circle cx="16" cy="8.5" r="3.5" fill="rgba(245, 158, 11, 0.25)"/>
                                                                <circle cx="6" cy="6" r="2" fill="rgba(245, 158, 11, 0.2)"/>
                                                            </svg>
                                                        <?php elseif ($serviceIcon === 'tire_air'): ?>
                                                            <i class="bi bi-speedometer2 fs-5"></i>
                                                        <?php elseif ($serviceIcon === 'blower'): ?>
                                                            <i class="bi bi-wind fs-5"></i>
                                                        <?php else: ?>
                                                            <i class="bi bi-droplet-fill fs-5"></i>
                                                        <?php endif; ?>
                                                        <span class="position-absolute rounded-circle d-flex align-items-center justify-content-center bg-dark border border-secondary text-info shadow" style="width: 16px; height: 16px; bottom: 0; right: 0; font-size: 8px;">
                                                            <i class="bi bi-pencil-fill"></i>
                                                        </span>
                                                    </button>

                                                    <!-- Floating Overlay: Select New Icon Popover -->
                                                    <div id="out<?= $outletNum ?>Overlay" onclick="if(window.event)window.event.stopPropagation();" class="icon-overlay-popover hidden-popover position-absolute p-2.5 rounded-3 border border-cyan-500 border-opacity-50 shadow-lg" style="top: 50px; left: 0; width: min(240px, calc(100vw - 2.5rem)) !important; min-width: 0 !important; max-width: calc(100vw - 2.5rem) !important; z-index: 1050; background: #0b1324 !important;">
                                                        <div class="d-flex align-items-center justify-content-between pb-1.5 mb-2 border-bottom border-secondary border-opacity-25" style="font-size: 0.72rem;">
                                                            <span class="fw-bold text-info d-flex align-items-center gap-1 font-monospace">
                                                                <i class="bi bi-palette"></i> Select New Icon
                                                            </span>
                                                            <button type="button" onclick="closeIconOverlay(<?= $outletNum ?>)" class="btn btn-sm btn-link text-muted p-0 text-decoration-none">
                                                                <i class="bi bi-x-lg" style="font-size: 0.7rem;"></i>
                                                            </button>
                                                        </div>
                                                        <div class="row g-1" style="margin: 0;">
                                                            <div class="col-6 p-1">
                                                                <button type="button" data-icon-key="water" onclick="selectOutletIcon(<?= $outletNum ?>, 'water')" class="btn btn-sm w-100 d-flex align-items-center gap-1.5 p-1.5 rounded-2 text-start icon-tab-opt <?= $serviceIcon === 'water' ? 'btn-info text-dark fw-bold' : 'btn-dark text-slate-300 border border-secondary border-opacity-25' ?>" style="font-size: 0.75rem;">
                                                                    <i class="bi bi-droplet-fill fs-6"></i>
                                                                    <span>Water</span>
                                                                </button>
                                                            </div>
                                                            <div class="col-6 p-1">
                                                                <button type="button" data-icon-key="soap" onclick="selectOutletIcon(<?= $outletNum ?>, 'soap')" class="btn btn-sm w-100 d-flex align-items-center gap-1.5 p-1.5 rounded-2 text-start icon-tab-opt <?= $serviceIcon === 'soap' ? 'btn-warning text-dark fw-bold' : 'btn-dark text-slate-300 border border-secondary border-opacity-25' ?>" style="font-size: 0.75rem;">
                                                                    <i class="bi bi-stars fs-6"></i>
                                                                    <span>Soap</span>
                                                                </button>
                                                            </div>
                                                            <div class="col-6 p-1">
                                                                <button type="button" data-icon-key="tire_air" onclick="selectOutletIcon(<?= $outletNum ?>, 'tire_air')" class="btn btn-sm w-100 d-flex align-items-center gap-1.5 p-1.5 rounded-2 text-start icon-tab-opt <?= $serviceIcon === 'tire_air' ? 'btn-info text-dark fw-bold' : 'btn-dark text-slate-300 border border-secondary border-opacity-25' ?>" style="font-size: 0.75rem;">
                                                                    <i class="bi bi-speedometer2 fs-6"></i>
                                                                    <span>Tire Air</span>
                                                                </button>
                                                            </div>
                                                            <div class="col-6 p-1">
                                                                <button type="button" data-icon-key="blower" onclick="selectOutletIcon(<?= $outletNum ?>, 'blower')" class="btn btn-sm w-100 d-flex align-items-center gap-1.5 p-1.5 rounded-2 text-start icon-tab-opt <?= $serviceIcon === 'blower' ? 'btn-warning text-dark fw-bold' : 'btn-dark text-slate-300 border border-secondary border-opacity-25' ?>" style="font-size: 0.75rem;">
                                                                    <i class="bi bi-wind fs-6"></i>
                                                                    <span>Blower</span>
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="min-w-0 flex-grow-1">
                                                    <input type="text" name="services[<?= $serviceId ?>][name]" id="out<?= $outletNum ?>InputName" class="form-control form-control-sm bg-dark text-light border-secondary border-opacity-25 fw-bold px-3 py-1.5 mb-2" style="min-width: 0; width: 100%; max-width: 240px; font-size: 0.95rem;" value="<?= e($serviceTitle) ?>" title="Edit service display name">
                                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                                        <span class="badge font-monospace" style="background: rgba(<?= $outletNum === 1 ? '6,182,212' : '245,158,11' ?>,.15); border: 1px solid rgba(<?= $outletNum === 1 ? '6,182,212' : '245,158,11' ?>,.35); color: <?= $outletNum === 1 ? '#22d3ee' : '#fbbf24' ?>; font-size: 0.72rem;">
                                                            <i class="bi bi-plug-fill me-0.5"></i>Outlet <?= $outletNum ?>
                                                        </span>
                                                        <span id="out<?= $outletNum ?>SensorBadge" class="badge font-monospace <?= e($sensorStatus['badge_class']) ?>" style="background: <?= e($sensorStatus['bg']) ?>; border: 1px solid <?= e($sensorStatus['border']) ?>; color: <?= e($sensorStatus['color']) ?>; font-size: 0.72rem;" title="GPIO <?= $sensorStatus['gpio_pin'] ?> reservoir sensor status">
                                                            <i class="bi <?= e($sensorStatus['icon']) ?> me-1"></i><?= $sensorStatus['status_label'] ?>
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Compact Integrated Toggle Switch (Zero Text) -->
                                            <label class="integrated-switch flex-shrink-0" title="<?= $service['is_enabled'] ? 'Outlet enabled' : 'Outlet disabled' ?>">
                                                <input type="checkbox" class="checkbox service-enable-toggle" id="enabled-<?= $serviceId ?>" name="services[<?= $serviceId ?>][is_enabled]" role="switch" aria-label="Enable <?= e($service['name']) ?>" <?= $service['is_enabled'] ? 'checked' : '' ?>>
                                                <span class="integrated-slider">
                                                    <span class="integrated-knob"></span>
                                                </span>
                                            </label>
                                        </div>

                                        <!-- Runtime & Session Grid -->
                                        <div class="service-runtime-grid runtime-summary mb-3">
                                            <div><span><?= term('current_session_time', 'Current Session Time') ?></span><strong id="outletSessionTime-<?= e($service['service_key']) ?>"><?= $isRunning ? runtime_clock_label((int) ($service['remaining_runtime_seconds'] ?? 0)) : '00:00' ?></strong></div>
                                            <div><span><?= term('total_runtime', 'Total Runtime') ?></span><strong id="outletTotalRuntime-<?= e($service['service_key']) ?>"><?= service_runtime_label((int) ($service['runtime_seconds'] ?? 0)) ?></strong></div>
                                            <div><span><?= term('machine_status', 'Machine Status') ?></span><strong id="outletMachineStatus-<?= e($service['service_key']) ?>" class="runtime-status <?= !empty($maintenanceLocked) ? 'text-warning' : ($isRunning ? 'runtime-running' : '') ?>"><?= !empty($maintenanceLocked) ? 'Locked (Maintenance)' : ($isRunning ? 'Running' : 'Idle') ?></strong></div>
                                        </div>

                                        <!-- Maintenance Summary (if configured) -->
                                        <?php if ($maintenanceSummary): ?>
                                        <div class="service-maintenance-summary mb-3">
                                            <div class="maintenance-summary-heading"><i class="bi bi-wrench-adjustable text-info me-1"></i><?= term('maintenance', 'Maintenance') ?></div>
                                            <p class="mb-1"><strong class="maintenance-inline-status status-<?= e($maintenanceSummary['status']) ?>"><?= $maintenanceSummary['status'] === 'soon' ? 'Upcoming' : ($maintenanceSummary['status'] === 'due' || $maintenanceSummary['status'] === 'overdue' ? 'Due' : strtoupper(e($maintenanceSummary['status']))) ?></strong> <?= e($maintenanceSummary['name']) ?></p>
                                            <p class="mb-0">Next maintenance: <?= $maintenanceSummary['next_due_date'] ? e($maintenanceSummary['next_due_date']->format('M j, Y')) : 'Not date-based' ?></p>
                                        </div>
                                        <?php endif; ?>

                                        <!-- Stepper Timer -->
                                        <div class="config-field border-bottom-0 pb-0">
                                            <div>
                                                <label><?= term('timer', 'Timer') ?></label>
                                                <p class="config-help">Machine runtime per ₱5 coin inserted.</p>
                                            </div>
                                            <div class="stepper time-stepper" data-step="10" data-min="10" data-max="600" data-service-name="<?= e($serviceTitle) ?>">
                                                <button type="button" class="stepper-btn" data-stepper="down" aria-label="Decrease service time for <?= e($serviceTitle) ?>"><i class="bi bi-dash-lg"></i></button>
                                                <input name="services[<?= $serviceId ?>][service_seconds]" id="out<?= $outletNum ?>InputSeconds" type="hidden" value="<?= (int) $service['service_seconds'] ?>">
                                                <input class="time-entry" type="text" inputmode="numeric" value="<?= service_time_label((int) $service['service_seconds']) ?>" aria-label="Service time in minutes and seconds for <?= e($serviceTitle) ?>" title="Enter time as MM:SS">
                                                <button type="button" class="stepper-btn" data-stepper="up" aria-label="Increase service time for <?= e($serviceTitle) ?>"><i class="bi bi-plus-lg"></i></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- 3. ACTION BAR: CANCEL + SINGLE SAVE BUTTON -->
                        <div class="pt-3 border-top border-secondary border-opacity-25 d-flex align-items-center justify-content-end flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-secondary px-3.5 py-2" id="btnTriggerCancelConfig" data-bs-toggle="modal" data-bs-target="#confirmCancelConfigModal">
                                <i class="bi bi-x-circle me-1"></i>Cancel
                            </button>
                            <button type="button" class="btn btn-info text-dark fw-bold px-4 py-2" id="unifiedMasterSaveBtn" data-bs-toggle="modal" data-bs-target="#confirmSaveConfigModal" title="<?= term('save_changes', 'Save Changes') ?>">
                                <i class="bi bi-save2-fill me-1"></i>Save Configuration as <span id="saveBtnPresetLabel"><?= e($typeBadge['label']) ?></span>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- RECENT MACHINE CONFIGURATION ACTIVITY -->
                <section class="activity-card">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h5 class="fw-bold mb-0 text-light"><i class="bi bi-sliders text-info me-2"></i><?= term('machine_configuration', 'Machine Configuration') ?></h5>
                        <a href="<?= BASE_URL ?>/dashboard/archive.php?tab=configuration" class="btn-view-activity text-decoration-none d-inline-flex align-items-center">
                            <?= term('view_more', 'View More') ?>
                        </a>
                    </div>
                    <div class="activity-list">
                        <?php if (empty($recentActivities)): ?>
                            <div class="text-center py-3 text-slate-400 small">No recent machine activity recorded.</div>
                        <?php else: ?>
                            <?php foreach ($recentActivities as $act): ?>
                                <div class="activity-item-row">
                                    <div class="activity-item-content">
                                        <i class="bi <?= $act['event_info']['icon'] ?> fs-6"></i>
                                        <span class="activity-item-title"><?= e($act['event_info']['title']) ?></span>
                                    </div>
                                    <span class="activity-item-time"><?= e($act['formatted_time']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

            <?php endif; ?>
        </main>
        <footer class="app-footer"><span><?= APP_NAME ?> &copy; <?= date('Y') ?></span><span>Powered by VendoCore IoT Controller</span></footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= ASSETS_URL ?>/js/app.js?v=<?= e((string) filemtime(ROOT_PATH . '/assets/js/app.js')) ?>"></script>
<script src="<?= ASSETS_URL ?>/js/machine-config.js?v=<?= e((string) filemtime(ROOT_PATH . '/assets/js/machine-config.js')) ?>"></script>

<!-- Direct-Editable 2004A LCD & Hardware Profile Controller Script -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputs = [
        { input: document.getElementById('lcdLine1'), count: document.getElementById('cntLine1') },
        { input: document.getElementById('lcdLine2'), count: document.getElementById('cntLine2') },
        { input: document.getElementById('lcdLine3'), count: document.getElementById('cntLine3') },
        { input: document.getElementById('lcdLine4'), count: document.getElementById('cntLine4') }
    ];

    function updateLineCount(item) {
        if (!item.input || !item.count) return;
        let text = item.input.value;
        if (text.length > 20) {
            text = text.substring(0, 20);
            item.input.value = text;
        }
        item.count.textContent = text.length + '/20';
    }

    inputs.forEach(function (item) {
        if (item.input) {
            item.input.addEventListener('input', function () { updateLineCount(item); });
            updateLineCount(item);
        }
    });

    const iconTemplates = {
        water: {
            name: 'Water Service',
            html: '<i class="bi bi-droplet-fill fs-5"></i>',
            style: 'background: rgba(6,182,212,.15); border: 1px solid rgba(6,182,212,.35); color: #22d3ee;',
            activeClass: 'btn-info text-dark fw-bold',
            type: 'water'
        },
        soap: {
            name: 'Soap Service',
            html: '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9.5" cy="14.5" r="5" fill="rgba(245, 158, 11, 0.25)"/><path d="M8 12.5a2 2 0 0 1 2-1" stroke="#ffffff" stroke-width="1.2"/><circle cx="16" cy="8.5" r="3.5" fill="rgba(245, 158, 11, 0.25)"/><circle cx="6" cy="6" r="2" fill="rgba(245, 158, 11, 0.2)"/></svg>',
            style: 'background: rgba(245,158,11,.15); border: 1px solid rgba(245,158,11,.35); color: #fbbf24;',
            activeClass: 'btn-warning text-dark fw-bold',
            type: 'soap'
        },
        tire_air: {
            name: 'Tire Air',
            html: '<i class="bi bi-speedometer2 fs-5"></i>',
            style: 'background: rgba(6,182,212,.15); border: 1px solid rgba(6,182,212,.35); color: #22d3ee;',
            activeClass: 'btn-info text-dark fw-bold',
            type: 'air'
        },
        blower: {
            name: 'Blower',
            html: '<i class="bi bi-wind fs-5"></i>',
            style: 'background: rgba(245,158,11,.15); border: 1px solid rgba(245,158,11,.35); color: #fbbf24;',
            activeClass: 'btn-warning text-dark fw-bold',
            type: 'blower'
        }
    };

    window.toggleIconOverlay = function (outletNum) {
        if (window.event) {
            window.event.preventDefault();
            window.event.stopPropagation();
        }
        const overlay = document.getElementById('out' + outletNum + 'Overlay');
        const otherNum = outletNum === 1 ? 2 : 1;
        window.closeIconOverlay(otherNum);
        if (overlay) {
            if (overlay.classList.contains('hidden-popover')) {
                overlay.classList.remove('hidden-popover');
                overlay.classList.add('show-popover');
            } else {
                window.closeIconOverlay(outletNum);
            }
        }
    };

    window.closeIconOverlay = function (outletNum) {
        const overlay = document.getElementById('out' + outletNum + 'Overlay');
        if (overlay) {
            overlay.classList.remove('show-popover');
            overlay.classList.add('hidden-popover');
        }
    };

    function updateOutletSensorBadge(outletNum, iconKey) {
        const badge = document.getElementById('out' + outletNum + 'SensorBadge');
        if (!badge) return;
        const nonTankIcons = ['tire_air', 'blower', 'speedometer2', 'wind'];
        const isDry = nonTankIcons.includes(iconKey);
        if (isDry) {
            badge.style.background = 'rgba(100,116,139,0.15)';
            badge.style.border = '1px solid rgba(100,116,139,0.25)';
            badge.style.color = '#94a3b8';
            badge.innerHTML = '<i class="bi bi-dash-circle me-1"></i>Disabled (Dry)';
            badge.title = 'Dry service - tank sensor bypassed';
        } else {
            const isLow = (outletNum === 1) ? <?= !empty($machine['water_tank_low']) ? 'true' : 'false' ?> : <?= !empty($machine['soap_tank_low']) ? 'true' : 'false' ?>;
            const isOnline = <?= ($machine['calculated_status'] ?? 'offline') === 'online' ? 'true' : 'false' ?>;
            if (!isOnline) {
                badge.style.background = 'rgba(148,163,184,0.15)';
                badge.style.border = '1px solid rgba(148,163,184,0.3)';
                badge.style.color = '#94a3b8';
                badge.innerHTML = '<i class="bi bi-shield-slash me-1"></i>Disconnected (Offline)';
                badge.title = 'Controller offline - awaiting heartbeat';
            } else if (isLow) {
                badge.style.background = 'rgba(239,68,68,0.15)';
                badge.style.border = '1px solid rgba(239,68,68,0.35)';
                badge.style.color = '#f87171';
                badge.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i>Low Level (Refill)';
                badge.title = 'Sensor indicates low reservoir level';
            } else {
                badge.style.background = 'rgba(16,185,129,0.15)';
                badge.style.border = '1px solid rgba(16,185,129,0.35)';
                badge.style.color = '#34d399';
                badge.innerHTML = '<i class="bi bi-shield-check me-1"></i>Connected &bull; Normal Level';
                badge.title = 'Sensor connected - adequate reservoir level';
            }
        }
    }

    function updateTankSensorState() {
        const out1IconInput = document.getElementById('out1InputIcon');
        const out2IconInput = document.getElementById('out2InputIcon');
        const out1Icon = out1IconInput ? out1IconInput.value : '';
        const out2Icon = out2IconInput ? out2IconInput.value : '';

        const nonTankIcons = ['tire_air', 'blower', 'speedometer2', 'wind'];
        const isOut1NonTank = nonTankIcons.includes(out1Icon);
        const isOut2NonTank = nonTankIcons.includes(out2Icon);

        updateOutletSensorBadge(1, out1Icon);
        updateOutletSensorBadge(2, out2Icon);

        const machineTemplateSelect = document.getElementById('machineTemplateSelect');
        const activeProfileBadge = document.getElementById('activeProfileBadge');
        const saveBtnLabel = document.getElementById('saveBtnPresetLabel');

        // If BOTH outlets are Tire Air or Blower: automatically switch template to air_blower!
        if (isOut1NonTank && isOut2NonTank) {
            if (machineTemplateSelect && machineTemplateSelect.value === 'carwash') {
                machineTemplateSelect.value = 'air_blower';
                if (activeProfileBadge) activeProfileBadge.textContent = 'Active: Tire Air & Blower';
                if (saveBtnLabel) saveBtnLabel.textContent = 'Tire Air & Blower';
            }
        } else if (out1Icon === 'water' || out1Icon === 'soap' || out2Icon === 'water' || out2Icon === 'soap') {
            if (machineTemplateSelect && machineTemplateSelect.value === 'air_blower' && (out1Icon === 'water' && out2Icon === 'soap')) {
                machineTemplateSelect.value = 'carwash';
                if (activeProfileBadge) activeProfileBadge.textContent = 'Active: Carwash Vendo';
                if (saveBtnLabel) saveBtnLabel.textContent = 'Carwash Vendo';
            }
        }
    }

    window.selectOutletIcon = function (outletNum, iconKey) {
        if (window.event) {
            window.event.preventDefault();
            window.event.stopPropagation();
        }
        const tmpl = iconTemplates[iconKey];
        if (!tmpl) return;

        // Set hidden input values
        const iconInput = document.getElementById('out' + outletNum + 'InputIcon');
        const typeInput = document.getElementById('out' + outletNum + 'InputType');
        if (iconInput) iconInput.value = iconKey;
        if (typeInput) typeInput.value = tmpl.type;

        // Auto-update visible outlet service name while keeping manual typing optional
        const nameInput = document.getElementById('out' + outletNum + 'InputName');
        if (nameInput && tmpl.name) {
            nameInput.value = tmpl.name;
            nameInput.dispatchEvent(new Event('input', { bubbles: true }));
            nameInput.dispatchEvent(new Event('change', { bubbles: true }));
        }

        // Update squircle badge preserving the edit pencil badge
        const badge = document.getElementById('out' + outletNum + 'IconBadge');
        if (badge) {
            badge.innerHTML = tmpl.html + '<span class="position-absolute rounded-circle d-flex align-items-center justify-content-center bg-dark border border-secondary text-info shadow" style="width: 16px; height: 16px; bottom: 0; right: 0; font-size: 8px;"><i class="bi bi-pencil-fill"></i></span>';
            badge.style.cssText = tmpl.style + ' cursor: pointer;';
            badge.setAttribute('style', tmpl.style + ' cursor: pointer;');
        }

        // Dynamically update active highlight classes on buttons in the overlay popover
        const overlay = document.getElementById('out' + outletNum + 'Overlay');
        if (overlay) {
            overlay.querySelectorAll('.icon-tab-opt').forEach(function (btn) {
                const btnKey = btn.dataset.iconKey;
                const btnTmpl = iconTemplates[btnKey];
                if (btnKey === iconKey) {
                    btn.className = 'btn btn-sm w-100 d-flex align-items-center gap-1.5 p-1.5 rounded-2 text-start icon-tab-opt ' + (btnTmpl ? btnTmpl.activeClass : 'btn-info text-dark fw-bold');
                } else {
                    btn.className = 'btn btn-sm w-100 d-flex align-items-center gap-1.5 p-1.5 rounded-2 text-start icon-tab-opt btn-dark text-slate-300 border border-secondary border-opacity-25';
                }
            });
        }

        // Automatically update floater sensor state when selecting Tire Air or Blower
        updateTankSensorState();

        // Close overlay popover automatically upon selection
        window.closeIconOverlay(outletNum);
    };

    // Close overlays when clicking outside
    document.addEventListener('click', function (e) {
        [1, 2].forEach(function (num) {
            const badge = document.getElementById('out' + num + 'IconBadge');
            const overlay = document.getElementById('out' + num + 'Overlay');
            if (badge && overlay && !badge.contains(e.target) && !overlay.contains(e.target)) {
                window.closeIconOverlay(num);
            }
        });
    });

    const profilePresets = {
        carwash: {
            label: 'Carwash Vendo',
            lines: [
                '== KENJI CARWASH ==',
                'WELCOME CUSTOMER!',
                'INSERT COIN FIRST!',
                'WATER:P5 | SOAP:P5'
            ],
            floater: 'Active',
            outlets: [
                { name: 'Water Service', icon: 'water', type: 'water' },
                { name: 'Soap Service', icon: 'soap', type: 'soap' }
            ]
        },
        air_blower: {
            label: 'Tire Air & Blower',
            lines: [
                '== AIR & BLOWER ==',
                'AIR & BLOWER READY!',
                'INSERT COIN FIRST!',
                'AIR:P5  | BLOWER:P5'
            ],
            floater: 'Disabled',
            outlets: [
                { name: 'Tire Air Compressor', icon: 'tire_air', type: 'air' },
                { name: 'Car Blower Fan', icon: 'blower', type: 'blower' }
            ]
        },
        preset_1: {
            label: 'Preset 1 (Custom Dual)',
            lines: [
                '== CUSTOM PRESET 1==',
                'SELECT YOUR SERVICE ',
                'INSERT P5 COIN NOW  ',
                'FAST DUAL OPERATION '
            ],
            floater: 'Disabled',
            outlets: [
                { name: 'Custom Outlet 1', icon: 'water', type: 'water' },
                { name: 'Custom Outlet 2', icon: 'soap', type: 'soap' }
            ]
        },
        preset_2: {
            label: 'Preset 2 (Custom Dual)',
            lines: [
                '== CUSTOM PRESET 2==',
                'SELECT YOUR SERVICE ',
                'INSERT P5 COIN NOW  ',
                'FAST DUAL OPERATION '
            ],
            floater: 'Disabled',
            outlets: [
                { name: 'Custom Outlet 1', icon: 'tire_air', type: 'air' },
                { name: 'Custom Outlet 2', icon: 'blower', type: 'blower' }
            ]
        }
    };

    function applyPreset(presetKey) {
        const preset = profilePresets[presetKey];
        if (!preset) return;

        // Update labels
        const saveBtnLabel = document.getElementById('saveBtnPresetLabel');
        if (saveBtnLabel) saveBtnLabel.textContent = preset.label;

        const saveTargetLabel = document.getElementById('saveTargetLabel');
        if (saveTargetLabel) saveTargetLabel.textContent = preset.label;

        const activeProfileBadge = document.getElementById('activeProfileBadge');
        if (activeProfileBadge) activeProfileBadge.textContent = 'Active: ' + preset.label;


        // Populate LCD lines
        preset.lines.forEach(function (text, i) {
            if (inputs[i] && inputs[i].input) {
                inputs[i].input.value = text;
                updateLineCount(inputs[i]);
            }
        });

        // Populate Outlets
        if (preset.outlets && preset.outlets.length >= 2) {
            const out1Name = document.getElementById('out1InputName');
            if (out1Name) out1Name.value = preset.outlets[0].name;
            window.selectOutletIcon(1, preset.outlets[0].icon);

            const out2Name = document.getElementById('out2InputName');
            if (out2Name) out2Name.value = preset.outlets[1].name;
            window.selectOutletIcon(2, preset.outlets[1].icon);
        }
    }

    const machineTemplateSelect = document.getElementById('machineTemplateSelect');
    if (machineTemplateSelect) {
        machineTemplateSelect.addEventListener('change', function () {
            applyPreset(this.value);
        });
    }

    const btnResetToProfile = document.getElementById('btnResetToProfile');
    if (btnResetToProfile) {
        btnResetToProfile.addEventListener('click', function () {
            const currentVal = machineTemplateSelect ? machineTemplateSelect.value : '<?= e($machineType) ?>';
            applyPreset(currentVal);
        });
    }

    const btnClearLcd = document.getElementById('btnClearLcd');
    if (btnClearLcd) {
        btnClearLcd.addEventListener('click', function () {
            inputs.forEach(function (item) {
                if (item.input) {
                    item.input.value = '';
                    updateLineCount(item);
                }
            });
        });
    }

    const confirmSaveModal = document.getElementById('confirmSaveConfigModal');
    if (confirmSaveModal) {
        confirmSaveModal.addEventListener('show.bs.modal', function () {
            const target = document.getElementById('modalSavePresetTarget');
            const source = document.getElementById('saveBtnPresetLabel');
            if (target && source) {
                target.textContent = source.textContent;
            }
        });
    }

    function escMch(str) {
        const d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    document.addEventListener('vendolink:live-sync', function (e) {
        const payload = e.detail;
        if (!payload || payload.scope !== 'machines' || !payload.active_machine) return;
        const m = payload.active_machine;
        const st = m.status || 'offline';
        const isOnline = (st === 'online');
        const boxCls = st === 'online' ? 'status-good' : (st === 'stale' ? 'status-warning' : 'status-bad');
        const boxText = st === 'online' ? 'Connected' : (st === 'stale' ? 'Unstable' : 'Disconnected');

        const statusBadge = document.getElementById('mhMachineStatusBadge');
        if (statusBadge) {
            statusBadge.className = 'badge bg-' + (isOnline ? 'success' : 'danger') + ' rounded-pill mh-status-badge';
            statusBadge.innerHTML = '<i class="bi bi-circle-fill me-1"></i> ' + (isOnline ? 'Online' : 'Offline');
        }
        const bEsp = document.getElementById('mhBoxEsp32');
        const bWifi = document.getElementById('mhBoxWifi');
        if (bEsp) { bEsp.className = 'mh-box-status ' + boxCls; bEsp.innerHTML = '<i class="bi bi-circle-fill fs-6"></i> ' + boxText; }
        if (bWifi) { bWifi.className = 'mh-box-status ' + boxCls; bWifi.innerHTML = '<i class="bi bi-circle-fill fs-6"></i> ' + boxText; }

        const lockWrap = document.getElementById('mhMaintAlertWrap');
        if (lockWrap) {
            if (m.maintenance_locked && Array.isArray(m.due_items) && m.due_items.length > 0) {
                lockWrap.innerHTML = '<div class="alert alert-warning py-2 px-3 mb-3 small d-flex flex-wrap align-items-center justify-content-between gap-2"><div><i class="bi bi-tools me-1"></i><strong>Needs: ' + escMch(m.due_items.join(', ')) + '</strong> — This machine is disabled for customers until completed.</div><a href="<?= BASE_URL ?>/dashboard/maintenance.php" class="btn btn-sm btn-warning text-dark fw-semibold py-0.5 px-2.5">Mark Done</a></div>';
            } else {
                lockWrap.innerHTML = '';
            }
        }

        [m.outlet1, m.outlet2].forEach(function (out) {
            if (!out || !out.key) return;
            const tEl = document.getElementById('outletSessionTime-' + out.key);
            const rEl = document.getElementById('outletTotalRuntime-' + out.key);
            const sEl = document.getElementById('outletMachineStatus-' + out.key);
            if (tEl) {
                tEl.textContent = out.is_running ? out.remaining_clock : '00:00';
                tEl.dataset.running = out.is_running ? '1' : '0';
                tEl.dataset.remSec = out.is_running ? String(parseInt(out.remaining_seconds || 0, 10)) : '0';
            }
            if (rEl && out.total_runtime) rEl.textContent = out.total_runtime;
            if (sEl) {
                if (m.maintenance_locked) {
                    sEl.className = 'runtime-status text-warning';
                    sEl.textContent = 'Locked (Maintenance)';
                } else if (out.is_running) {
                    sEl.className = 'runtime-status runtime-running';
                    sEl.textContent = 'Running';
                } else {
                    sEl.className = 'runtime-status';
                    sEl.textContent = 'Idle';
                }
            }
        });

        const alertsBox = document.getElementById('mhAlertsBox');
        if (alertsBox && payload.data && Array.isArray(payload.data.alerts)) {
            if (payload.data.alerts.length === 0) {
                alertsBox.innerHTML = '<div class="alert-banner-ok"><i class="bi bi-check-circle-fill fs-5"></i><span>No active issues</span></div>';
            } else {
                let aHtml = '';
                payload.data.alerts.forEach(function (al) {
                    const cls = al.type === 'danger' ? 'issue' : 'warning';
                    aHtml += '<div class="alert-banner-' + cls + '"><i class="bi ' + escMch(al.icon || 'bi-exclamation-triangle-fill') + ' fs-5 mt-0.5"></i><div><strong class="d-block mb-0.5">' + escMch(al.title) + '</strong><span class="small opacity-90">' + escMch(al.message) + '</span></div></div>';
                });
                alertsBox.innerHTML = aHtml;
            }
        }
    });

    setInterval(function () {
        document.querySelectorAll('[id^="outletSessionTime-"]').forEach(function (el) {
            if (el.dataset.running !== '1') return;
            let rem = parseInt(el.dataset.remSec || '0', 10);
            if (rem > 0) {
                rem -= 1;
                el.dataset.remSec = String(rem);
                const m = String(Math.floor(rem / 60)).padStart(2, '0');
                const s = String(rem % 60).padStart(2, '0');
                el.textContent = m + ':' + s;
            }
        });
    }, 1000);
});
</script>

<!-- Modal: Confirm Save Configuration -->
<div class="modal fade" id="confirmSaveConfigModal" tabindex="-1" aria-labelledby="confirmSaveConfigModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content text-light border-secondary border-opacity-25 shadow-2xl" style="background:#0f172a; border-color:#1e293b; border-radius: 1rem;">
            <div class="modal-header border-secondary border-opacity-25 pb-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-2 p-1.5 d-flex align-items-center justify-content-center text-info" style="background: rgba(14, 165, 233, 0.15); border: 1px solid rgba(14, 165, 233, 0.3);">
                        <i class="bi bi-floppy-fill fs-5"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-white fs-6 mb-0" id="confirmSaveConfigModalLabel">Save Configuration Changes?</h5>
                        <div class="text-secondary small" style="font-size: .75rem;">Apply updated hardware timers and outlet settings</div>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-sm-4">
                <p class="text-slate-300 small mb-2">
                    Are you sure you want to save and dispatch these hardware configuration changes for <strong class="text-white"><?= e($machine['name'] ?? 'Machine') ?></strong>?
                </p>
                <div class="p-2.5 rounded-3 bg-dark bg-opacity-50 border border-secondary border-opacity-25 text-muted small font-monospace" style="font-size: 0.75rem;">
                    Configuration Profile: <span class="text-info font-bold" id="modalSavePresetTarget"><?= e($typeBadge['label']) ?></span>
                </div>
            </div>
            <div class="modal-footer border-secondary border-opacity-25 pt-3">
                <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal">Keep Editing</button>
                <button type="button" class="btn btn-info text-dark fw-bold px-3.5" id="btnExecuteSaveConfig" onclick="document.getElementById('unifiedHardwareForm').submit();">
                    <i class="bi bi-check-circle-fill me-1"></i>Confirm &amp; Save
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Confirm Cancel Configuration -->
<div class="modal fade" id="confirmCancelConfigModal" tabindex="-1" aria-labelledby="confirmCancelConfigModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content text-light border-secondary border-opacity-25 shadow-2xl" style="background:#0f172a; border-color:#1e293b; border-radius: 1rem;">
            <div class="modal-header border-secondary border-opacity-25 pb-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-2 p-1.5 d-flex align-items-center justify-content-center text-warning" style="background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.3);">
                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-white fs-6 mb-0" id="confirmCancelConfigModalLabel">Discard Unsaved Changes?</h5>
                        <div class="text-secondary small" style="font-size: .75rem;">Cancel machine configuration modifications</div>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-sm-4">
                <p class="text-slate-300 small mb-0">
                    Are you sure you want to cancel? Any unsaved modifications to service runtime timers or hardware outlet toggles will be discarded.
                </p>
            </div>
            <div class="modal-footer border-secondary border-opacity-25 pt-3">
                <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal">Continue Editing</button>
                <a href="<?= BASE_URL ?>/dashboard/machines.php" class="btn btn-danger fw-semibold px-3.5" id="btnExecuteCancelConfig">
                    <i class="bi bi-x-circle me-1"></i>Discard Changes
                </a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
