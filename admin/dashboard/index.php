<?php
/**
 * ============================================================
 * VendoLink — Internal Admin Platform Dashboard
 * ============================================================
 *
 * Space-efficient, streamlined platform-wide overview for VendoLink
 * Administrators. Consolidates key metrics into 4 essential KPI cards,
 * provides connected machines status, product keys summary, and a fixed-header
 * scrollable stream of recent platform activity.
 *
 * STRICTLY RESTRICTED TO VENDOLINK ADMINISTRATORS (role = 'administrator').
 *
 * @package VendoLink
 * @version 2.0
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../models/AdminDashboard.php';

// Strict Server-Side Admin Authorization Guard
require_admin();

$user           = current_user();
$dashboardModel = new AdminDashboard();

// Fetch real database aggregate metrics & datasets
$metrics          = $dashboardModel->getSummaryMetrics();
$machinesOverview = $dashboardModel->getMachinesOverview(6);
$recentActivity   = $dashboardModel->getAdminActivity(10);
$latestRelease    = $dashboardModel->getLatestOtaRelease();
$latestFwVersion  = !empty($latestRelease['version']) ? $latestRelease['version'] : '3.0.0';

$pageTitle   = term('overview');
$currentPage = 'index';
$currentDir  = 'dashboard';

/**
 * Format activity action into clean, human-readable title.
 */
function format_admin_activity_title(array $act): string {
    $action = $act['action'] ?? '';
    switch ($action) {
        case 'SERVICE_CONFIG_UPDATE':
            return 'Service pricing & config updated';
        case 'PASSWORD_RESET_REQUEST':
            return 'Password reset requested';
        case 'LOGIN_FAILED':
            return 'Failed login attempt detected';
        case 'USER_LOGIN':
            return 'User signed in';
        case 'LOGOUT':
            return 'User signed out';
        case 'MACHINE_HEARTBEAT':
            return 'Heartbeat synced from machine';
        case 'LICENSE_KEY_GENERATED':
            return 'Product license key generated';
        case 'VERIFICATION_SUCCESS':
        case 'OTP_VERIFIED':
            return 'Customer verified OTP';
        case 'CUSTOMER_REGISTERED':
            return 'New customer registered';
        default:
            return ucwords(strtolower(str_replace(['_', '-'], ' ', $action)));
    }
}

/**
 * Format activity details / user subtitle.
 */
function format_admin_activity_subtitle(array $act): string {
    $details = trim($act['details'] ?? '');
    $user = trim($act['full_name'] ?? $act['username'] ?? '');
    if (!empty($details) && $details !== ($act['action'] ?? '')) {
        return $details;
    }
    if (!empty($user)) {
        return 'Initiated by ' . $user;
    }
    return 'System operational event';
}

/**
 * Partially mask a product key for secure display (e.g., VL-2026-••••-••••-E37C).
 */
function mask_product_key(string $key): string {
    $parts = explode('-', trim($key));
    if (count($parts) >= 4) {
        $masked = array_fill(2, count($parts) - 3, '••••');
        return $parts[0] . '-' . $parts[1] . '-' . implode('-', $masked) . '-' . end($parts);
    } elseif (strlen($key) > 8) {
        return substr($key, 0, 7) . '-••••-' . substr($key, -4);
    }
    return $key;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../../views/partials/theme_init.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= APP_NAME ?> Internal Admin Platform Dashboard">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle) ?> &mdash; VendoAdmin</title>

    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- VendoLink CSS -->
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= e((string) filemtime(ROOT_PATH . '/assets/css/app.css')) ?>">

    <!-- Scoped Admin Dashboard Styles (Matching dashboard_preview.html) -->
    <style>
        .admin-dashboard-wrapper {
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
        }

        .admin-card {
            background: var(--vl-surface-1);
            border: 1px solid var(--vl-border);
            border-radius: 12px;
            padding: 1.25rem;
            box-shadow: var(--shadow-sm);
            box-sizing: border-box;
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        @media (max-width: 575.98px) {
            .admin-card {
                padding: 0.95rem;
            }
        }

        .admin-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .preview-header-link {
            color: var(--vl-info);
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            transition: color 0.15s ease;
        }

        .preview-header-link:hover {
            color: var(--vl-primary);
            text-decoration: none;
        }

        .admin-stat-card {
            background: var(--vl-surface-1);
            border: 1px solid var(--vl-border);
            border-radius: 12px;
            padding: 1.15rem 1.25rem;
            box-shadow: var(--shadow-sm);
            position: relative;
            overflow: hidden;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-sizing: border-box;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
            cursor: pointer;
            text-decoration: none !important;
        }

        .admin-stat-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            border-color: rgba(var(--vl-primary-rgb), 0.45) !important;
            text-decoration: none !important;
        }

        .admin-stat-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            flex-shrink: 0;
        }

        .admin-stat-value {
            font-size: 1.75rem;
            font-weight: 800;
            line-height: 1.15;
            margin-bottom: 0.15rem;
        }

        .admin-stat-label {
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--vl-text-secondary);
            white-space: nowrap;
        }

        .admin-stat-secondary {
            font-size: 0.8rem;
            margin-top: 0.25rem;
            font-weight: 500;
        }

        /* Machine item cards (matching dashboard_preview.html) */
        .preview-machine-card {
            background: var(--vl-surface-2);
            border: 1px solid var(--vl-border);
            border-radius: 10px;
            padding: 1rem;
            transition: border-color 0.15s ease, background 0.15s ease;
        }

        .preview-machine-card:hover {
            border-color: rgba(var(--vl-primary-rgb), 0.45);
            background: var(--vl-surface-3);
        }

        /* Status Pills: Explicit high-contrast colors matching preview */
        .preview-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.22rem 0.65rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
            flex-shrink: 0;
            text-decoration: none;
        }

        .preview-status-pill.status-online {
            background: rgba(34, 197, 94, 0.14) !important;
            color: var(--vl-success) !important;
            border: 1px solid rgba(34, 197, 94, 0.32) !important;
        }

        .preview-status-pill.status-stale {
            background: rgba(245, 158, 11, 0.14) !important;
            color: var(--vl-warning) !important;
            border: 1px solid rgba(245, 158, 11, 0.32) !important;
        }

        .preview-status-pill.status-offline {
            background: rgba(239, 68, 68, 0.13) !important;
            color: var(--vl-danger) !important;
            border: 1px solid rgba(239, 68, 68, 0.3) !important;
        }

        .preview-status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            display: inline-block;
        }

        .preview-status-pill.status-online .preview-status-dot {
            background: var(--vl-success);
        }

        .preview-status-pill.status-stale .preview-status-dot {
            background: var(--vl-warning);
        }

        .preview-status-pill.status-offline .preview-status-dot {
            background: var(--vl-danger);
        }

        .preview-badge-code {
            background: rgba(14, 165, 233, 0.12) !important;
            color: #38bdf8 !important;
            border: 1px solid rgba(56, 189, 248, 0.25) !important;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
            font-size: 0.75rem !important;
            font-weight: 600 !important;
            padding: 0.2rem 0.55rem !important;
            border-radius: 6px !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 0.35rem !important;
            white-space: nowrap !important;
            text-decoration: none !important;
        }

        .preview-badge-key {
            background: rgba(245, 158, 11, 0.12) !important;
            color: #fde047 !important;
            border: 1px solid rgba(245, 158, 11, 0.25) !important;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
            font-size: 0.75rem !important;
            font-weight: 600 !important;
            padding: 0.2rem 0.55rem !important;
            border-radius: 6px !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 0.35rem !important;
            max-width: 220px !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            text-decoration: none !important;
        }

        .preview-badge-count {
            background: var(--vl-surface-2) !important;
            color: var(--vl-text-secondary) !important;
            border: 1px solid var(--vl-border) !important;
            font-size: 0.72rem !important;
            font-weight: 600 !important;
            padding: 0.2rem 0.6rem !important;
            border-radius: 9999px !important;
            line-height: 1.2;
            display: inline-block;
        }

        .preview-link-arrow {
            color: var(--vl-text-secondary);
            font-size: 0.75rem;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            transition: color 0.15s ease;
        }

        .preview-link-arrow:hover {
            color: var(--vl-text-primary);
            text-decoration: underline;
        }

        /* Banner styles */
        .preview-banner-success {
            padding: 0.75rem 1rem;
            border-radius: 8px;
            background: rgba(16, 185, 129, 0.08);
            border: 1px solid rgba(16, 185, 129, 0.2);
            margin-bottom: 1rem;
        }

        .preview-banner-warning {
            padding: 0.75rem 1rem;
            border-radius: 8px;
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.25);
            margin-bottom: 1rem;
        }

        /* Recent Activity Scroll & Items */
        .preview-activity-scroll {
            max-height: 340px;
            overflow-y: auto;
            padding-right: 4px;
            scrollbar-width: thin;
            scrollbar-color: var(--vl-border) transparent;
        }

        .preview-activity-scroll::-webkit-scrollbar {
            width: 4px;
        }

        .preview-activity-scroll::-webkit-scrollbar-thumb {
            background: var(--vl-border);
            border-radius: 4px;
        }

        .preview-activity-item {
            padding: 0.75rem 0.9rem;
            background: var(--vl-surface-2);
            border: 1px solid var(--vl-border);
            border-radius: 10px;
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .preview-activity-item:hover {
            background: var(--vl-surface-3);
            border-color: var(--vl-primary);
        }

        .preview-activity-icon {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }

        .activity-tone-info {
            background: rgba(var(--vl-primary-rgb), 0.12);
            color: var(--vl-info);
            border: 1px solid rgba(var(--vl-primary-rgb), 0.28);
        }

        .activity-tone-success {
            background: rgba(34, 197, 94, 0.12);
            color: var(--vl-success);
            border: 1px solid rgba(34, 197, 94, 0.28);
        }

        .activity-tone-warning {
            background: rgba(245, 158, 11, 0.12);
            color: var(--vl-warning);
            border: 1px solid rgba(245, 158, 11, 0.28);
        }

        .activity-tone-danger {
            background: rgba(239, 68, 68, 0.12);
            color: var(--vl-danger);
            border: 1px solid rgba(239, 68, 68, 0.28);
        }

        .preview-activity-body {
            flex: 1 1 0;
            min-width: 0;
        }

        .preview-activity-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.65rem;
        }

        .preview-activity-title {
            font-size: 0.85rem;
            font-weight: 600;
            line-height: 1.35;
            color: var(--vl-text-primary);
            overflow-wrap: break-word;
        }

        .preview-activity-time {
            font-size: 0.72rem;
            color: var(--vl-text-muted);
            white-space: nowrap;
            flex-shrink: 0;
            padding-top: 2px;
        }

        .preview-activity-subtitle {
            font-size: 0.76rem;
            line-height: 1.4;
            color: var(--vl-text-secondary);
            margin-top: 0.2rem;
            overflow-wrap: break-word;
        }

        @media (max-width: 420px) {
            .preview-activity-head {
                flex-direction: column;
                gap: 0.15rem;
            }
            .preview-activity-time {
                padding-top: 0;
            }
        }

        .preview-activity-footer {
            margin-top: auto;
            padding-top: 0.75rem;
            border-top: 1px solid var(--vl-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            font-size: 0.74rem;
            color: var(--vl-text-secondary);
        }

        .preview-activity-empty {
            background: var(--vl-surface-2);
            border: 1px dashed var(--vl-border);
            border-radius: 10px;
            padding: 1.75rem 1rem;
            text-align: center;
        }
    </style>
    <link rel="icon" type="image/svg+xml" href="<?= ASSETS_URL ?>/images/favicon.svg?v=<?= e((string) filemtime(ROOT_PATH . '/assets/images/favicon.svg')) ?>">
</head>
<body class="dashboard-body">

<div class="app-shell">

    <!-- Admin Sidebar -->
    <?php require_once __DIR__ . '/../../views/layouts/admin_sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="main-content" id="mainContent">

        <!-- Admin Top Navigation -->
        <?php require_once __DIR__ . '/../../views/layouts/admin_topnav.php'; ?>

        <!-- Page Content -->
        <main class="page-content admin-dashboard-wrapper" id="pageContent">

            <!-- Flash Messages -->
            <?php if ($flashHtml = render_flash()): ?>
            <div class="flash-container mb-3"><?= $flashHtml ?></div>
            <?php endif; ?>

            <!-- Compact Page Header -->
            <div class="admin-page-header">
                <div>
                    <h1 class="admin-page-title">
                        <i class="bi bi-grid-1x2-fill text-info"></i>Platform Overview
                    </h1>
                    <p class="admin-page-subtitle">
                        <?= number_format($metrics['total_customers']) ?> <?= $metrics['total_customers'] == 1 ? 'customer' : 'customers' ?> &bull; <?= number_format($metrics['total_machines']) ?> <?= $metrics['total_machines'] == 1 ? 'machine' : 'machines' ?> &bull; v<?= e(ltrim($latestFwVersion, 'vV')) ?> OTA ready
                    </p>
                </div>
                <div class="page-header-actions d-none">
                    <div class="page-date text-slate-300 d-inline-flex align-items-center text-nowrap" style="gap: 10px;">
                        <!-- Live Status Indicator -->
                        <div class="d-inline-flex align-items-center">
                            <span class="live-dot me-1.5" style="width: 8px; height: 8px; background: #22c55e; border-radius: 50%; display: inline-block; box-shadow: 0 0 8px rgba(34, 197, 94, 0.7);"></span>
                            <span class="text-success fw-bold small text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.05em;">Live</span>
                        </div>

                        <span class="text-slate-600">&bull;</span>

                        <!-- Calendar Date -->
                        <span class="fw-medium text-slate-300 small"><?= date('l, F j, Y') ?></span>

                        <span class="text-slate-600">&bull;</span>

                        <!-- Live Digital Clock Display -->
                        <span id="adminClockDisplay" class="clock-display font-monospace text-white fw-bold fs-6" style="letter-spacing: 0.5px; line-height: 1;"><?= date('h:i A') ?></span>
                    </div>
                </div>
            </div>

            <!-- 1. CONSOLIDATED KPI SUMMARY CARDS (4 Interactive Cards Directing to Specific Panels) -->
            <div class="row g-3 mb-4">
                
                <!-- Card 1 — Customers -->
                <div class="col-12 col-sm-6 col-xl-3">
                    <a href="<?= BASE_URL ?>/admin/customers/index.php" class="admin-stat-card admin-stat-primary text-decoration-none" title="View All Customers">
                        <div>
                            <div class="admin-stat-label">Customers</div>
                            <div class="admin-stat-value text-white"><?= number_format($metrics['total_customers']) ?></div>
                            <div class="admin-stat-secondary text-slate-400">
                                <?= number_format($metrics['active_customers']) ?> active accounts
                            </div>
                        </div>
                        <div class="admin-stat-icon admin-kpi-icon-calm">
                            <i class="bi bi-people"></i>
                        </div>
                    </a>
                </div>

                <!-- Card 2 — Machines -->
                <div class="col-12 col-sm-6 col-xl-3">
                    <a href="<?= BASE_URL ?>/admin/machines/index.php" class="admin-stat-card admin-stat-info text-decoration-none" title="View All Machines">
                        <div>
                            <div class="admin-stat-label">Machines</div>
                            <div class="admin-stat-value text-white"><?= number_format($metrics['total_machines']) ?></div>
                            <div class="admin-stat-secondary">
                                <span class="text-success"><?= number_format($metrics['online_machines']) ?> online</span>
                                <span class="text-slate-500 mx-1">&bull;</span>
                                <span class="<?= (int)$metrics['offline_machines'] > 0 ? 'text-danger' : 'text-slate-400' ?>"><?= number_format($metrics['offline_machines']) ?> offline</span>
                            </div>
                        </div>
                        <div class="admin-stat-icon admin-kpi-icon-calm">
                            <i class="bi bi-cpu"></i>
                        </div>
                    </a>
                </div>

                <!-- Card 3 — Product Keys -->
                <div class="col-12 col-sm-6 col-xl-3">
                    <a href="<?= BASE_URL ?>/admin/licenses/index.php" class="admin-stat-card admin-stat-warning text-decoration-none" title="Manage & Generate Product Keys">
                        <div>
                            <div class="admin-stat-label">Product Keys</div>
                            <div class="admin-stat-value text-white"><?= number_format($metrics['unused_keys']) ?></div>
                            <div class="admin-stat-secondary text-slate-400">
                                unused &bull; <?= number_format($metrics['active_activations']) ?> active
                            </div>
                        </div>
                        <div class="admin-stat-icon admin-kpi-icon-calm">
                            <i class="bi bi-key"></i>
                        </div>
                    </a>
                </div>

                <!-- Card 4 — Firmware & OTA -->
                <div class="col-12 col-sm-6 col-xl-3">
                    <a href="<?= BASE_URL ?>/admin/ota/index.php" class="admin-stat-card admin-stat-indigo text-decoration-none" title="View OTA Firmware Releases">
                        <div>
                            <div class="admin-stat-label">Firmware</div>
                            <div class="admin-stat-value text-white">v<?= e(ltrim($latestFwVersion, 'vV')) ?></div>
                            <div class="admin-stat-secondary text-success">
                                OTA operational
                            </div>
                        </div>
                        <div class="admin-stat-icon admin-kpi-icon-calm">
                            <i class="bi bi-cloud-check"></i>
                        </div>
                    </a>
                </div>

            </div>

            <!-- 2. MAIN OPERATIONAL PANELS (Left: Machine Status | Right: Recent Activity) -->
            <div class="row g-4 mb-4">
                
                <!-- Left Column: Machine Status (col-12 col-lg-7) -->
                <div class="col-12 col-lg-7">
                    <div class="admin-card">
                        <div class="admin-card-header">
                            <div class="d-flex align-items-center gap-2">
                                <span class="preview-status-dot" style="background: #22c55e; box-shadow: 0 0 6px rgba(34, 197, 94, 0.6); width: 8px; height: 8px;"></span>
                                <h5 class="card-title text-white fw-bold mb-0 fs-6">Machine Status</h5>
                                <span class="preview-badge-count font-monospace">
                                    <?= count($machinesOverview) ?> <?= count($machinesOverview) === 1 ? 'Unit' : 'Units' ?>
                                </span>
                            </div>
                            <a href="<?= BASE_URL ?>/admin/machines/index.php" class="preview-header-link">
                                View All Machines <i class="bi bi-chevron-right ms-0.5"></i>
                            </a>
                        </div>

                        <!-- Operational Health Status Banner -->
                        <?php
                            $hasOfflineInOverview = false;
                            foreach ($machinesOverview as $chk) {
                                $chkSt = $chk['calculated_status'] ?? $chk['status'] ?? 'offline';
                                if ($chkSt === 'offline') {
                                    $hasOfflineInOverview = true;
                                    break;
                                }
                            }
                            $allOperational = !empty($machinesOverview) && !$hasOfflineInOverview && (int)$metrics['offline_machines'] === 0;
                        ?>
                        <?php if ($allOperational): ?>
                            <div class="preview-banner-success">
                                <div class="d-flex align-items-center gap-2 small fw-semibold" style="color: var(--vl-success) !important;">
                                    <i class="bi bi-check-circle-fill flex-shrink-0"></i>
                                    <span>All machines are online and responding normally. No hardware faults detected.</span>
                                </div>
                            </div>
                        <?php elseif (!empty($machinesOverview)): ?>
                            <div class="preview-banner-warning d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2 small fw-semibold" style="color: var(--vl-danger) !important;">
                                    <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
                                    <span>Attention: <?= max(1, (int)$metrics['offline_machines']) ?> machine(s) currently offline.</span>
                                </div>
                                <a href="<?= BASE_URL ?>/admin/machines/index.php" class="btn btn-sm btn-danger py-0.5 px-2 flex-shrink-0" style="font-size: 0.75rem;">Inspect</a>
                            </div>
                        <?php endif; ?>

                        <?php if (empty($machinesOverview)): ?>
                            <div class="text-center py-5 text-slate-400 my-auto">
                                <i class="bi bi-hdd-rack mb-2 d-block text-slate-500 fs-1"></i>
                                <div class="fw-semibold text-slate-300">No machines registered yet.</div>
                                <a href="<?= BASE_URL ?>/admin/machines/index.php?tab=provisioning" class="btn btn-sm btn-primary mt-2">
                                    <i class="bi bi-plus-circle me-1"></i>Add Machine
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-2.5">
                                <?php foreach ($machinesOverview as $m): ?>
                                    <?php
                                        $mStatus = $m['calculated_status'] ?? $m['status'] ?? 'offline';
                                        $displayKey = !empty($m['product_key']) ? $m['product_key'] : ($m['machine_key'] ?? '');
                                    ?>
                                    <div class="preview-machine-card">
                                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                                            <div class="min-w-0 flex-grow-1">
                                                <div class="d-flex align-items-center flex-wrap gap-2">
                                                    <span class="fw-bold text-white"><?= e($m['name'] ?: 'Machine #' . $m['id']) ?></span>
                                                    <span class="text-slate-400 font-monospace small">&bull; <?= e($m['machine_code'] ?: 'No Code') ?></span>
                                                </div>
                                                <div class="text-slate-400 small mt-1 d-flex flex-wrap align-items-center gap-2">
                                                    <span><?= e($m['location'] ?: 'Main Station') ?></span>
                                                    <span>&bull;</span>
                                                    <span>Owner: <strong style="color: var(--vl-text-primary);"><?= e($m['owner_name'] ?: 'Unassigned') ?></strong></span>
                                                    <?php if (!empty($displayKey)): ?>
                                                        <span>&bull;</span>
                                                        <span class="font-monospace" title="Product Key: <?= e($displayKey) ?>"><?= e(mask_product_key($displayKey)) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <span class="preview-status-pill status-<?= $mStatus ?> flex-shrink-0">
                                                <span class="preview-status-dot"></span>
                                                <?= ucfirst($mStatus) ?>
                                            </span>
                                        </div>

                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 text-slate-400 small pt-2" style="border-top: 1px solid var(--vl-border);">
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                <span class="font-monospace" style="color: var(--vl-text-primary);"><?= e($m['ip_address'] ?: '—') ?></span>
                                                <span>&bull;</span>
                                                <span><?= !empty($m['last_seen']) ? time_ago($m['last_seen']) : 'No Heartbeat' ?></span>
                                            </div>
                                            <a href="<?= BASE_URL ?>/admin/machines/index.php" class="preview-link-arrow">
                                                View Unit <i class="bi bi-arrow-right ms-0.5"></i>
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right Column: Administrator Activity (col-12 col-lg-5) -->
                <div class="col-12 col-lg-5">
                    <div class="admin-card">
                        <div class="admin-card-header mb-3" data-section="Recent Platform Activity">
                            <h5 class="card-title text-white fw-bold mb-0 d-flex align-items-center gap-2 fs-6">
                                <i class="bi bi-clock-history text-info"></i>Recent Activity
                            </h5>
                            <span class="preview-badge-count font-monospace">
                                <?= count($recentActivity) ?> <?= count($recentActivity) === 1 ? 'event' : 'events' ?>
                            </span>
                        </div>

                        <?php if (empty($recentActivity)): ?>
                            <div class="preview-activity-empty my-auto">
                                <i class="bi bi-journal-x mb-2 d-block fs-2" style="color: var(--vl-text-muted);"></i>
                                <div class="fw-semibold small" style="color: var(--vl-text-primary);">No recent activity logged</div>
                                <div class="small mt-1" style="color: var(--vl-text-secondary);">Admin sign-ins, license keys, and system events will appear here.</div>
                            </div>
                        <?php else: ?>
                            <!-- Fixed Header, Internally Scrollable Panel -->
                            <div class="preview-activity-scroll pe-1 d-flex flex-column gap-2">
                                <?php foreach ($recentActivity as $act): ?>
                                    <?php
                                        $actName     = $act['action'] ?? '';
                                        $actTitle    = format_admin_activity_title($act);
                                        $actSubtitle = format_admin_activity_subtitle($act);
                                        $actIcon     = 'bi-journal-text';
                                        $toneClass   = 'activity-tone-info';

                                        if (strpos($actName, 'MACHINE') !== false || strpos($actName, 'HEARTBEAT') !== false) {
                                            $actIcon   = 'bi-broadcast';
                                            $toneClass = 'activity-tone-success';
                                        } elseif (strpos($actName, 'KEY') !== false || strpos($actName, 'LICENSE') !== false) {
                                            $actIcon   = 'bi-key-fill';
                                            $toneClass = 'activity-tone-warning';
                                        } elseif (strpos($actName, 'VERIF') !== false || strpos($actName, 'AUTH') !== false || strpos($actName, 'OTP') !== false) {
                                            $actIcon   = 'bi-shield-check';
                                            $toneClass = 'activity-tone-success';
                                        } elseif (strpos($actName, 'FAIL') !== false || strpos($actName, 'RESET') !== false || strpos($actName, 'ERROR') !== false) {
                                            $actIcon   = 'bi-exclamation-triangle-fill';
                                            $toneClass = 'activity-tone-danger';
                                        } elseif (strpos($actName, 'SERVICE') !== false || strpos($actName, 'CONFIG') !== false) {
                                            $actIcon   = 'bi-gear-wide-connected';
                                            $toneClass = 'activity-tone-warning';
                                        } elseif (strpos($actName, 'CUSTOMER') !== false || strpos($actName, 'USER') !== false) {
                                            $actIcon   = 'bi-person-fill';
                                            $toneClass = 'activity-tone-info';
                                        }

                                        $exactTime = !empty($act['created_at']) ? date('M j, Y g:i A', strtotime($act['created_at'])) : '';
                                    ?>
                                    <div class="preview-activity-item">
                                        <div class="preview-activity-icon <?= $toneClass ?>">
                                            <i class="bi <?= $actIcon ?>"></i>
                                        </div>
                                        <div class="preview-activity-body">
                                            <div class="preview-activity-head">
                                                <div class="preview-activity-title"><?= e($actTitle) ?></div>
                                                <span class="preview-activity-time font-monospace" title="<?= e($exactTime) ?>">
                                                    <?= time_ago($act['created_at']) ?>
                                                </span>
                                            </div>
                                            <div class="preview-activity-subtitle"><?= e($actSubtitle) ?></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="preview-activity-footer">
                                <span>Audit log stream</span>
                                <span class="font-monospace">Latest <?= count($recentActivity) ?> <?= count($recentActivity) === 1 ? 'entry' : 'entries' ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </main>

        <!-- App Footer -->
        <footer class="app-footer">
            <span><?= APP_NAME ?> &copy; <?= date('Y') ?></span>
            <span>Powered by VendoCore IoT Controller</span>
        </footer>
    </div>
</div>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- VendoLink JS -->
<script src="<?= ASSETS_URL ?>/js/app.js?v=<?= e((string) filemtime(ROOT_PATH . '/assets/css/app.css')) ?>"></script>

</body>
</html>
