<?php
/**
 * ============================================================
 * VendoLink — Admin Top Navigation Bar
 * ============================================================
 */

$authUser = current_user();

$pageLabels = [
    'index'     => term('overview'),
    'dashboard' => term('overview'),
    'customers' => term('customers'),
    'machines'  => term('machines'),
    'licenses'  => term('machine_activation'),
    'ota'          => 'Wireless Updates (OTA)',
    'reset'        => 'System Reset',
    'system_reset' => 'System Reset',
    'users'        => term('admin_accounts'),
    'create'    => 'Add Admin Account',
];
$pageIcons = [
    'index'     => 'bi-grid-1x2-fill',
    'dashboard' => 'bi-grid-1x2-fill',
    'customers' => 'bi-person-badge-fill',
    'machines'  => 'bi-cpu-fill',
    'licenses'  => 'bi-key-fill',
    'ota'          => 'bi-cloud-arrow-up-fill',
    'reset'        => 'bi-arrow-counterclockwise',
    'system_reset' => 'bi-arrow-counterclockwise',
    'users'        => 'bi-people-fill',
    'create'    => 'bi-person-plus-fill',
];
if (!isset($currentPage)) {
    $currentPage = basename($_SERVER['PHP_SELF'], '.php');
}
if (!isset($currentDir)) {
    $currentDir = basename(dirname($_SERVER['PHP_SELF']));
}

$pageKey   = ($currentPage === 'index' && isset($pageLabels[$currentDir])) ? $currentDir : $currentPage;
$pageLabel = $pageLabels[$pageKey] ?? ucfirst($currentPage);
$pageIcon  = $pageIcons[$pageKey] ?? 'bi-shield-lock-fill';
?>

<header class="topnav" id="topnav">
    <div class="topnav-left">
        <button class="sidebar-toggle d-lg-none" id="sidebarToggle" aria-label="Toggle Navigation">
            <span class="hamburger-line"></span>
            <span class="hamburger-line"></span>
            <span class="hamburger-line"></span>
        </button>
        <div class="admin-topbar-context">
            <i class="bi <?= e($pageIcon) ?> text-info" aria-hidden="true"></i>
            <span class="admin-topbar-label"><?= e($pageLabel) ?></span>
        </div>
    </div>

    <div class="topnav-right">
        <div class="topnav-icon-btn topnav-live-btn d-none d-sm-flex" role="status" aria-live="polite"
             title="Admin pages refresh automatically every 5 seconds while idle; refresh pauses during edits">
            <span class="live-dot" style="background: #22c55e;"></span>
            <span class="topnav-live-label d-none d-md-inline">Live</span>
            <i class="bi bi-arrow-clockwise live-sync-icon" aria-hidden="true"></i>
        </div>

        <!-- Profile Dropdown -->
        <div class="dropdown topnav-dropdown">
            <button class="topnav-profile-btn" type="button"
                    data-bs-toggle="dropdown" aria-expanded="false">
                <div class="topnav-avatar bg-danger text-white border-0">
                    <?= strtoupper(mb_substr($authUser['full_name'] ?? 'U', 0, 1)) ?>
                </div>
                <div class="topnav-user-info d-none d-md-block">
                    <div class="topnav-user-name"><?= e($authUser['full_name'] ?? 'User') ?></div>
                    <div class="topnav-user-role"><?= ($authUser['role'] === ROLE_SUPPORT) ? 'Support' : 'Admin' ?></div>
                </div>
                <i class="bi bi-chevron-down topnav-chevron d-none d-md-block" aria-hidden="true"></i>
            </button>

            <ul class="dropdown-menu dropdown-menu-end profile-dropdown">
                <li class="profile-dropdown-header">
                    <div class="pd-name"><?= e($authUser['full_name'] ?? '') ?></div>
                    <div class="pd-email"><?= e($authUser['email'] ?? '') ?></div>
                </li>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <a class="dropdown-item text-danger" href="<?= BASE_URL ?>/auth/logout.php" data-bs-toggle="modal" data-bs-target="#logoutConfirmModal" id="adminTopnavLogout">
                        <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Sign Out
                    </a>
                </li>
            </ul>
        </div>
    </div>
</header>

<script defer src="<?= ASSETS_URL ?>/js/admin-auto-refresh.js?v=<?= e((string) filemtime(ROOT_PATH . '/assets/js/admin-auto-refresh.js')) ?>"></script>

<!-- Logout Confirmation Modal (Admin) -->
<div class="modal fade" id="logoutConfirmModal" tabindex="-1" aria-labelledby="adminLogoutModalLabel" aria-hidden="true" style="z-index: 10040;">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 380px; width: 90%; margin: 1.75rem auto;">
        <div class="modal-content text-light text-center p-3" style="background: #0f172a; border: 1px solid var(--vl-border) !important; border-radius: 16px; box-shadow: 0 16px 40px rgba(0,0,0,0.8) !important;">
            <div class="modal-body py-3">
                <div class="p-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex mb-3">
                    <i class="bi bi-box-arrow-right fs-1"></i>
                </div>
                <h5 class="modal-title font-bold text-light mb-2" id="adminLogoutModalLabel">Sign Out Confirmation</h5>
                <p class="text-secondary small mb-4">
                    Are you sure you want to sign out of your VendoLink session?
                </p>
                <div class="d-grid gap-2">
                    <a id="adminLogoutConfirmActionBtn" href="<?= BASE_URL ?>/auth/logout.php" onclick="window.location.href='<?= BASE_URL ?>/auth/logout.php';" class="btn btn-danger font-bold py-2 shadow logout-action-btn">
                        <i class="bi bi-box-arrow-right me-1"></i> Yes, Sign Out
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-secondary py-2" data-bs-dismiss="modal">
                        Cancel
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
