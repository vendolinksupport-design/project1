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
    'create'       => 'Add Admin Account',
    'profile'      => 'My Profile',
];
if (!isset($currentPage)) {
    $currentPage = basename($_SERVER['PHP_SELF'], '.php');
}
if (!isset($currentDir)) {
    $currentDir = basename(dirname($_SERVER['PHP_SELF']));
}

$pageKey   = ($currentPage === 'index' && isset($pageLabels[$currentDir])) ? $currentDir : $currentPage;
$pageLabel = $pageLabels[$pageKey] ?? ucfirst(str_replace('_', ' ', $currentPage));
?>

<header class="topnav" id="topnav">
    <div class="topnav-left">
        <button class="sidebar-toggle d-lg-none" id="sidebarToggle" aria-label="Toggle Navigation">
            <span class="hamburger-line"></span>
            <span class="hamburger-line"></span>
            <span class="hamburger-line"></span>
        </button>
        <div class="admin-topbar-context ps-3 border-start border-secondary border-opacity-25">
            <span class="admin-topbar-label"><?= e($pageLabel) ?></span>
        </div>
    </div>

    <div class="topnav-right">
        <button class="topnav-icon-btn" id="vlThemeToggleBtn" type="button"
                aria-label="Toggle Light or Dark mode"
                title="Switch to Light Mode">
            <i class="bi bi-sun" id="vlThemeToggleIcon" aria-hidden="true"></i>
        </button>

        <button class="topnav-icon-btn topnav-live-btn" id="adminLiveRefreshBtn" type="button"
                aria-label="Refresh page"
                onclick="if (window.VendoLink && typeof window.VendoLink.triggerRefresh === 'function') { window.VendoLink.triggerRefresh(); } else { try { sessionStorage.setItem('vl_skip_entry_loader', '1'); sessionStorage.setItem('vl_pull_refreshing', '1'); sessionStorage.setItem('vl_skeleton_pending', '1'); } catch (e) {} location.reload(); }"
                title="Refresh panel data (Admin pages also auto-refresh every 5 seconds while idle)">
            <span class="live-dot" style="background: #22c55e;"></span>
            <span class="topnav-live-label d-none d-md-inline">Live</span>
            <i class="bi bi-arrow-clockwise live-sync-icon" aria-hidden="true"></i>
        </button>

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
                    <a class="dropdown-item" href="<?= BASE_URL ?>/users/profile.php">
                        <i class="bi bi-person-circle me-2" aria-hidden="true"></i>My Profile
                    </a>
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

<?php require __DIR__ . '/../partials/logout_modal.php'; ?>
