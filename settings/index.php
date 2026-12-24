<?php
/**
 * ============================================================
 * VendoLink — Owner & System Settings
 * ============================================================
 *
 * Allows Owners and Administrators to configure notification
 * channels, quiet hours, daily summary, business profile,
 * retention, and support preferences.
 *
 * Settings are persisted in the `settings` database table.
 *
 * @package VendoLink
 * @version 1.2
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Setting.php';

// Access guard — all authenticated users (Notification/Business panels restricted to Owner & Admin)
require_auth();
$canManageOwnerSettings = has_role([ROLE_ADMIN, ROLE_OWNER]);

$settingModel = new Setting();
$user         = current_user();
$ownerNotifId = (int)($user['id'] ?? 0);

// Grouped notification events
$notificationGroups = [
    'Critical alerts' => [
        'machine_offline'        => ['Machine offline', 'Connection lost'],
        'water_low'              => ['Water level low', 'Refill the water tank soon'],
        'soap_low'               => ['Soap level low', 'Refill the soap tank soon'],
        'float_sensor_activated' => ['Float sensor activated', 'Water float sensor triggered'],
    ],
    'Back to normal' => [
        'machine_online' => ['Machine online', ''],
        'water_refilled' => ['Water tank refilled', ''],
        'soap_refilled'  => ['Soap tank refilled', ''],
    ],
    'Sales activity' => [
        'coin_received'  => ['Coin received', ''],
        'wash_completed' => ['Wash completed', ''],
    ],
];

$notifDefaults = [
    'inapp_notif_enabled'     => '1',
    'email_notif_enabled'     => '1',
    'notif_sound_enabled'     => '1',
    'notif_sound_critical'    => '1',
    'notif_sound_machine'     => '1',
    'notif_sound_transaction' => '1',
    'quiet_hours_enabled'     => '0',
    'quiet_hours_from'        => '22:00',
    'quiet_hours_to'          => '06:00',
    'daily_summary_enabled'   => '1',
    'retention_days'          => '30',
    'export_before_delete'    => '0',
];
foreach ($notificationGroups as $groupEvents) {
    foreach ($groupEvents as $eventKey => $_eventCopy) {
        $notifDefaults['notif_' . $eventKey . '_web']   = '1';
        $notifDefaults['notif_' . $eventKey . '_email'] = in_array($eventKey, ['coin_received', 'wash_completed'], true) ? '0' : '1';
    }
}

// Business profile keys and defaults (empty so users see placeholder guides instead of sample data)
$businessDefaults = [
    'business_name'    => '',
    'business_email'   => '',
    'business_phone'   => '',
    'business_address' => '',
];
$businessKeys = array_keys($businessDefaults);

// Active UI section (preserved across refreshes & POST redirects)
$allowedSections = $canManageOwnerSettings
    ? ['notifications', 'appearance', 'business', 'data', 'support']
    : ['appearance', 'support'];
$defaultSection = $canManageOwnerSettings ? 'notifications' : 'appearance';
$requestedSection = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
    ? (string)($_POST['section'] ?? $_GET['section'] ?? $defaultSection)
    : (string)($_GET['section'] ?? $defaultSection);
$activeSection = in_array($requestedSection, $allowedSections, true) ? $requestedSection : $defaultSection;
$settingsRedirectUrl = 'settings/index.php' . ($activeSection !== $defaultSection ? '?section=' . urlencode($activeSection) : '');

// Handle POST — Unified save_all, legacy save_business / save_notifications / reset_notifications
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    if (!$canManageOwnerSettings) {
        flash('danger', 'Permission denied.');
        redirect($settingsRedirectUrl);
    }

    $action = isset($_POST['reset_notifications'])
        ? 'reset_notifications'
        : ($_POST['action'] ?? 'save_all');

    if ($action === 'save_all' || $action === 'save_business') {
        $businessName    = trim($_POST['business_name']    ?? '');
        $businessEmail   = trim($_POST['business_email']   ?? '');
        $businessPhone   = trim($_POST['business_phone']   ?? '');
        $businessAddress = trim($_POST['business_address'] ?? '');

        $hasAnyBusiness = ($businessName !== '' || $businessEmail !== '' || $businessPhone !== '' || $businessAddress !== '');
        if ($action === 'save_business' || $hasAnyBusiness) {
            if (empty($businessName) || empty($businessEmail) || empty($businessPhone) || empty($businessAddress)) {
                flash('danger', 'Please fill in all required business profile fields.');
                redirect($settingsRedirectUrl);
            }
            if (!validate_email($businessEmail)) {
                flash('danger', 'Please enter a valid business email address.');
                redirect($settingsRedirectUrl);
            }

            $settingModel->saveMany([
                'business_name'    => $businessName,
                'business_email'   => $businessEmail,
                'business_phone'   => $businessPhone,
                'business_address' => $businessAddress,
            ]);
        } elseif ($action === 'save_all') {
            $settingModel->saveMany([
                'business_name'    => '',
                'business_email'   => '',
                'business_phone'   => '',
                'business_address' => '',
            ]);
        }

        if ($action === 'save_business') {
            log_activity('BUSINESS_SETTINGS_UPDATED', 'Updated business preferences.', (int)$user['id']);
            flash('success', 'Business preferences saved successfully!');
            redirect($settingsRedirectUrl);
        }
    }

    if ($action === 'save_all' || $action === 'save_notifications' || $action === 'reset_notifications') {
        $newSettings = [];
        foreach ($notifDefaults as $key => $default) {
            if ($action === 'reset_notifications') {
                $newSettings[$key] = $default;
                continue;
            }
            if ($key === 'retention_days') {
                $postedRet = (string)($_POST[$key] ?? '');
                $newSettings[$key] = in_array($postedRet, ['7', '30', '90', '365'], true) ? $postedRet : '30';
            } elseif ($key === 'quiet_hours_from' || $key === 'quiet_hours_to') {
                $postedTime = trim((string)($_POST[$key] ?? $default));
                $newSettings[$key] = preg_match('/^\d{2}:\d{2}$/', $postedTime) ? $postedTime : $default;
            } else {
                $newSettings[$key] = isset($_POST[$key]) ? '1' : '0';
            }
        }
        $settingModel->saveOwnerNotifications($ownerNotifId, $newSettings);

        log_activity('SETTINGS_UPDATED', 'Updated system and notification preferences.', (int)$user['id']);
        flash('success', 'Settings saved successfully!');
        redirect($settingsRedirectUrl);
    }
}

// Fetch persisted settings
$notifSettings = [];
$businessSettings = [];
if ($canManageOwnerSettings) {
    foreach ($notifDefaults as $key => $default) {
        $notifSettings[$key] = $settingModel->getOwnerNotification($ownerNotifId, $key, $default);
    }
    $businessSettings = $settingModel->getMany($businessKeys, $businessDefaults);
}

$pageTitle   = 'Settings';
$currentPage = 'settings';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../views/partials/theme_init.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= APP_NAME ?> Owner &amp; System Settings">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle) ?> &mdash; <?= APP_NAME ?></title>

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
    <link rel="icon" type="image/svg+xml" href="<?= ASSETS_URL ?>/images/favicon.svg?v=<?= e((string) filemtime(ROOT_PATH . '/assets/images/favicon.svg')) ?>">
</head>
<body class="dashboard-body">

<div class="app-shell">

    <!-- Sidebar Layout -->
    <?php require_once __DIR__ . '/../views/layouts/sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="main-content" id="mainContent">

        <!-- Top Navigation -->
        <?php require_once __DIR__ . '/../views/layouts/topnav.php'; ?>

        <!-- Page Content -->
        <main class="page-content" id="pageContent">

            <?php if ($flashHtml = render_flash()): ?>
            <div class="flash-container mb-3"><?= $flashHtml ?></div>
            <?php endif; ?>

            <!-- Page Header -->
            <div class="page-header mb-4">
                <div>
                    <h1 class="page-title text-white">
                        <i class="bi bi-gear-fill me-2" style="color: var(--vl-primary);"></i>Settings
                    </h1>
                    <p class="page-subtitle text-slate-300">
                        Your business, alerts and data in one place.
                    </p>
                </div>
            </div>

            <!-- 4-Section Settings Layout -->
            <div class="settings-layout">

                <!-- Left Section Menu -->
                <nav class="settings-nav" aria-label="Settings sections">
                    <?php if ($canManageOwnerSettings): ?>
                    <button type="button" class="settings-nav-btn <?= $activeSection === 'notifications' ? 'active' : '' ?>" data-section="notifications" <?= $activeSection === 'notifications' ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-bell"></i>Notifications
                    </button>
                    <?php endif; ?>
                    <button type="button" class="settings-nav-btn <?= $activeSection === 'appearance' ? 'active' : '' ?>" data-section="appearance" <?= $activeSection === 'appearance' ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-circle-half"></i>Appearance
                    </button>
                    <?php if ($canManageOwnerSettings): ?>
                    <button type="button" class="settings-nav-btn <?= $activeSection === 'business' ? 'active' : '' ?>" data-section="business" <?= $activeSection === 'business' ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-building"></i>Business profile
                    </button>
                    <button type="button" class="settings-nav-btn <?= $activeSection === 'data' ? 'active' : '' ?>" data-section="data" <?= $activeSection === 'data' ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-database"></i>Data and history
                    </button>
                    <?php endif; ?>
                    <button type="button" class="settings-nav-btn <?= $activeSection === 'support' ? 'active' : '' ?>" data-section="support" <?= $activeSection === 'support' ? 'aria-current="page"' : '' ?>>
                        <i class="bi bi-headset"></i>Support
                    </button>
                </nav>

                <!-- Unified Settings Form -->
                <form method="POST" action="<?= BASE_URL ?>/settings/index.php<?= $activeSection !== $defaultSection ? '?section=' . e($activeSection) : '' ?>" id="notifForm" class="settings-main-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_all">
                    <input type="hidden" name="section" id="settingsSectionInput" value="<?= e($activeSection) ?>">

                    <?php if ($canManageOwnerSettings): ?>
                    <!-- SECTION 1: NOTIFICATIONS (Default for Owners) -->
                    <div class="settings-section-pane <?= $activeSection === 'notifications' ? 'd-flex' : 'd-none' ?> flex-column gap-3" data-pane="notifications">

                        <!-- How to reach you -->
                        <section class="vl-profile-panel settings-card">
                            <div class="vl-profile-panel-heading text-white fw-bold mb-2">
                                How to reach you
                            </div>

                            <label class="settings-row-item">
                                <span class="text-white small fw-semibold">Web popups</span>
                                <span class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" name="inapp_notif_enabled" value="1" <?= ($notifSettings['inapp_notif_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <label class="settings-row-item border-top border-secondary border-opacity-25">
                                <span class="text-white small fw-semibold">Email</span>
                                <span class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" name="email_notif_enabled" value="1" <?= ($notifSettings['email_notif_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <label class="settings-row-item border-top border-secondary border-opacity-25">
                                <span class="text-white small fw-semibold">Sound</span>
                                <span class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="soundMasterToggle" name="notif_sound_enabled" value="1" <?= ($notifSettings['notif_sound_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <div id="soundSubOptions" class="d-flex flex-wrap gap-3 ps-3 pt-2 <?= ($notifSettings['notif_sound_enabled'] ?? '1') === '1' ? '' : 'd-none' ?>">
                                <label class="d-flex align-items-center gap-2 small text-slate-300" style="min-height: 36px; cursor: pointer;">
                                    <input class="form-check-input m-0" type="checkbox" name="notif_sound_critical" value="1" <?= ($notifSettings['notif_sound_critical'] ?? '1') === '1' ? 'checked' : '' ?>>
                                    Critical alerts
                                </label>
                                <label class="d-flex align-items-center gap-2 small text-slate-300" style="min-height: 36px; cursor: pointer;">
                                    <input class="form-check-input m-0" type="checkbox" name="notif_sound_machine" value="1" <?= ($notifSettings['notif_sound_machine'] ?? '1') === '1' ? 'checked' : '' ?>>
                                    Machine status
                                </label>
                                <label class="d-flex align-items-center gap-2 small text-slate-300" style="min-height: 36px; cursor: pointer;">
                                    <input class="form-check-input m-0" type="checkbox" name="notif_sound_transaction" value="1" <?= ($notifSettings['notif_sound_transaction'] ?? '1') === '1' ? 'checked' : '' ?>>
                                    Transactions
                                </label>
                            </div>
                        </section>

                        <!-- Quiet hours + Daily summary -->
                        <section class="vl-profile-panel settings-card">
                            <div class="d-flex justify-content-between align-items-center gap-3 mb-2">
                                <div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="vl-profile-panel-heading text-white fw-bold mb-0">Quiet hours</span>
                                        <span class="badge bg-success-subtle text-success border border-success border-opacity-25 rounded-pill" style="font-size: 0.68rem;">NEW</span>
                                    </div>
                                    <p class="small text-secondary mb-0 mt-1">Pause sounds and popups at night. Critical alerts still come through.</p>
                                </div>
                                <span class="form-check form-switch m-0 flex-shrink-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="quietHoursToggle" aria-label="Quiet hours" name="quiet_hours_enabled" value="1" <?= ($notifSettings['quiet_hours_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
                                </span>
                            </div>

                            <div id="quietHoursRange" class="row g-3 mt-1 mb-3 <?= ($notifSettings['quiet_hours_enabled'] ?? '0') === '1' ? '' : 'd-none' ?>">
                                <div class="col-12 col-sm-6">
                                    <label for="quiet_hours_from" class="form-label text-slate-300 small fw-semibold">From</label>
                                    <input type="time" id="quiet_hours_from" name="quiet_hours_from" class="form-control dark-input" value="<?= e($notifSettings['quiet_hours_from'] ?? '22:00') ?>" style="color-scheme: dark;">
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="quiet_hours_to" class="form-label text-slate-300 small fw-semibold">To</label>
                                    <input type="time" id="quiet_hours_to" name="quiet_hours_to" class="form-control dark-input" value="<?= e($notifSettings['quiet_hours_to'] ?? '06:00') ?>" style="color-scheme: dark;">
                                </div>
                            </div>

                            <div class="border-top border-secondary border-opacity-25 pt-3 mt-2">
                                <label class="settings-row-item">
                                    <div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="text-white fw-bold small">Daily summary email</span>
                                            <span class="badge bg-success-subtle text-success border border-success border-opacity-25 rounded-pill" style="font-size: 0.68rem;">NEW</span>
                                        </div>
                                        <div class="small text-secondary mt-1">One email at 8:00 PM with coins received and completed washes.</div>
                                    </div>
                                    <span class="form-check form-switch m-0 flex-shrink-0">
                                        <input class="form-check-input" type="checkbox" role="switch" name="daily_summary_enabled" value="1" <?= ($notifSettings['daily_summary_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                    </span>
                                </label>
                            </div>
                        </section>

                        <!-- What to notify -->
                        <section class="vl-profile-panel settings-card">
                            <div class="vl-profile-panel-heading text-white fw-bold mb-3">What to notify</div>

                            <?php foreach ($notificationGroups as $groupTitle => $groupEvents): ?>
                                <div class="table-responsive mb-3">
                                    <table class="table table-dark table-hover align-middle mb-0 settings-table">
                                        <thead>
                                            <tr>
                                                <th scope="col" style="width: 68%;"><?= e($groupTitle) ?></th>
                                                <th scope="col" class="text-center" style="width: 16%;">Popup</th>
                                                <th scope="col" class="text-center" style="width: 16%;">Email</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($groupEvents as $eventKey => $eventCopy): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-semibold text-white small"><?= e($eventCopy[0]) ?></div>
                                                    <?php if ($eventCopy[1] !== ''): ?>
                                                        <div class="small text-secondary"><?= e($eventCopy[1]) ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <?php foreach (['web', 'email'] as $channel):
                                                    $key = 'notif_' . $eventKey . '_' . $channel;
                                                ?>
                                                <td class="text-center">
                                                    <span class="form-check form-switch d-inline-flex justify-content-center m-0">
                                                        <input class="form-check-input" type="checkbox" role="switch" aria-label="<?= e($eventCopy[0] . ' ' . $channel) ?>" name="<?= e($key) ?>" value="1" <?= ($notifSettings[$key] ?? '1') === '1' ? 'checked' : '' ?>>
                                                    </span>
                                                </td>
                                                <?php endforeach; ?>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endforeach; ?>

                        </section>
                    </div>
                    <?php endif; ?>

                    <!-- SECTION 2: APPEARANCE (All Authenticated Users) -->
                    <div class="settings-section-pane <?= $activeSection === 'appearance' ? 'd-flex' : 'd-none' ?> flex-column gap-3" data-pane="appearance">
                        <section class="vl-profile-panel settings-card">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <div class="vl-profile-panel-heading text-white fw-bold mb-0">
                                    <i class="bi bi-circle-half me-2" style="color: var(--vl-primary);"></i>Appearance
                                </div>
                                <span class="badge bg-primary-subtle text-info border border-info border-opacity-25 rounded-pill px-2 py-1" id="settingsThemeBadge" style="font-size: 0.72rem;">Dark Mode</span>
                            </div>
                            <p class="text-slate-300 small mb-3">
                                Choose your preferred color mode across your VendoLink dashboard, machines, notifications, and profile views. Applies immediately.
                            </p>

                            <div class="vl-theme-choice-grid" role="radiogroup" aria-label="Color theme mode">
                                <label class="vl-theme-choice-card" data-theme-card="dark">
                                    <input type="radio" name="vl_theme_choice" value="dark" class="visually-hidden" data-theme-choice id="vlThemeChoiceDark">
                                    <div class="vl-theme-choice-head">
                                        <span class="vl-theme-choice-title">
                                            <i class="bi bi-moon-stars me-1.5" aria-hidden="true"></i>Dark Mode
                                        </span>
                                        <span class="vl-theme-choice-check" aria-hidden="true">
                                            <i class="bi bi-check-lg"></i>
                                        </span>
                                    </div>
                                    <div class="vl-theme-swatch vl-theme-swatch-dark" aria-hidden="true">
                                        <span class="vl-theme-swatch-bar"></span>
                                        <span class="vl-theme-swatch-card">
                                            <span class="vl-theme-swatch-accent"></span>
                                        </span>
                                    </div>
                                    <div class="vl-theme-choice-desc">Carbon neutral low-glare canvas</div>
                                </label>

                                <label class="vl-theme-choice-card" data-theme-card="light">
                                    <input type="radio" name="vl_theme_choice" value="light" class="visually-hidden" data-theme-choice id="vlThemeChoiceLight">
                                    <div class="vl-theme-choice-head">
                                        <span class="vl-theme-choice-title">
                                            <i class="bi bi-sun me-1.5" aria-hidden="true"></i>Light Mode
                                        </span>
                                        <span class="vl-theme-choice-check" aria-hidden="true">
                                            <i class="bi bi-check-lg"></i>
                                        </span>
                                    </div>
                                    <div class="vl-theme-swatch vl-theme-swatch-light" aria-hidden="true">
                                        <span class="vl-theme-swatch-bar"></span>
                                        <span class="vl-theme-swatch-card">
                                            <span class="vl-theme-swatch-accent"></span>
                                        </span>
                                    </div>
                                    <div class="vl-theme-choice-desc">Dirty white daytime surface</div>
                                </label>
                            </div>
                        </section>
                    </div>

                    <?php if ($canManageOwnerSettings): ?>
                    <!-- SECTION 3: BUSINESS PROFILE -->
                    <div class="settings-section-pane <?= $activeSection === 'business' ? 'd-flex' : 'd-none' ?> flex-column gap-3" data-pane="business">
                        <section class="vl-profile-panel settings-card">
                            <div class="vl-profile-panel-heading text-white fw-bold mb-2">
                                <i class="bi bi-building-fill me-2" style="color: var(--vl-primary);"></i>Business profile
                            </div>
                            <p class="text-slate-300 small mb-4">
                                Shown on financial reports and audit summaries. Optional unless filled in; all 4 fields are required together.
                            </p>

                            <div class="row g-3">
                                <div class="col-12 col-sm-6">
                                    <label for="business_name" class="form-label text-white fw-semibold small">
                                        Business name
                                    </label>
                                    <input type="text" id="business_name" name="business_name" class="form-control dark-input" value="<?= e($businessSettings['business_name']) ?>" placeholder="e.g. Sparkle Car Wash">
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="business_email" class="form-label text-white fw-semibold small">
                                        Business email
                                    </label>
                                    <input type="email" id="business_email" name="business_email" class="form-control dark-input" value="<?= e($businessSettings['business_email']) ?>" placeholder="e.g. owner@yourcarwash.com">
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="business_phone" class="form-label text-white fw-semibold small">
                                        Contact number
                                    </label>
                                    <input type="text" id="business_phone" name="business_phone" class="form-control dark-input" value="<?= e($businessSettings['business_phone']) ?>" placeholder="e.g. +63 917 123 4567">
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="business_address" class="form-label text-white fw-semibold small">
                                        Business address
                                    </label>
                                    <input type="text" id="business_address" name="business_address" class="form-control dark-input" value="<?= e($businessSettings['business_address']) ?>" placeholder="e.g. 123 Rizal St, Malolos, Bulacan">
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- SECTION 3: DATA AND HISTORY -->
                    <div class="settings-section-pane <?= $activeSection === 'data' ? 'd-flex' : 'd-none' ?> flex-column gap-3" data-pane="data">
                        <section class="vl-profile-panel settings-card">
                            <div class="vl-profile-panel-heading text-white fw-bold mb-3">
                                Data and history
                            </div>

                            <div class="mb-3" style="max-width: 300px;">
                                <label for="retention_days" class="form-label small text-slate-300 fw-semibold">Show in Notifications for</label>
                                <select class="form-select dark-input" id="retention_days" name="retention_days">
                                    <option value="7" <?= ($notifSettings['retention_days'] ?? '30') === '7' ? 'selected' : '' ?>>7 days</option>
                                    <option value="30" <?= ($notifSettings['retention_days'] ?? '30') === '30' ? 'selected' : '' ?>>30 days</option>
                                    <option value="90" <?= ($notifSettings['retention_days'] ?? '30') === '90' ? 'selected' : '' ?>>90 days</option>
                                </select>
                            </div>

                            <p class="small text-secondary mb-3">
                                Older notifications move to History. History keeps 12 months, then they are deleted.
                            </p>

                            <label class="settings-row-item border-top border-secondary border-opacity-25 pt-2">
                                <span class="small text-slate-300 fw-semibold">Export to CSV before deleting</span>
                                <span class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" name="export_before_delete" value="1" <?= ($notifSettings['export_before_delete'] ?? '0') === '1' ? 'checked' : '' ?>>
                                </span>
                            </label>
                        </section>
                    </div>
                    <?php endif; ?>

                    <!-- SECTION 5: SUPPORT -->
                    <div class="settings-section-pane <?= $activeSection === 'support' ? 'd-flex' : 'd-none' ?> flex-column gap-3" data-pane="support">
                        <section class="vl-profile-panel settings-card">
                            <div class="vl-profile-panel-heading text-white fw-bold mb-2">
                                <i class="bi bi-headset me-2" style="color: var(--vl-primary);"></i><?= term('customer_support') ?>
                            </div>
                            <p class="text-slate-300 small mb-3">
                                Help with system setup, ESP32 hardware integration, or custom notifications.
                            </p>
                            <div>
                                <button type="button" class="btn btn-action fw-semibold settings-support-btn" data-bs-toggle="modal" data-bs-target="#contactSupportModal">
                                    <i class="bi bi-headset"></i>
                                    <span><?= term('customer_support') ?></span>
                                </button>
                            </div>
                            <div class="settings-support-divider d-flex flex-wrap align-items-center gap-3 small">
                                <a href="<?= BASE_URL ?>/terms.php" class="text-info text-decoration-none settings-legal-inline-link">
                                    <i class="bi bi-journal-check me-1"></i>Terms &amp; Conditions
                                </a>
                                <a href="<?= BASE_URL ?>/privacy.php" class="text-info text-decoration-none settings-legal-inline-link">
                                    <i class="bi bi-shield-lock me-1"></i>Privacy Policy (RA 10173)
                                </a>
                            </div>
                        </section>
                    </div>

                    <!-- STICKY BOTTOM SAVE BAR (Only shown when dirty) -->
                    <div id="settingsStickyBar" class="settings-sticky-bar d-none">
                        <span class="small fw-semibold text-white">You have unsaved changes</span>
                        <div class="d-flex align-items-center gap-2">
                            <button type="reset" class="btn btn-outline-secondary btn-sm">Discard</button>
                            <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
                                <i class="bi bi-check2 me-1"></i>Save changes
                            </button>
                        </div>
                    </div>

                </form>

            </div>

        </main>

        <!-- Page Footer -->
        <footer class="app-footer">
            <span><?= APP_NAME ?> &copy; <?= date('Y') ?></span>
            <span>Powered by VendoCore IoT Controller</span>
        </footer>
    </div>
</div>

<!-- Contact Support Modal -->
<div class="modal fade" id="contactSupportModal" tabindex="-1" aria-labelledby="contactSupportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-slate-900 border-slate-700 text-white shadow-lg">
            <div class="modal-header border-slate-800">
                <h5 class="modal-title fw-bold text-white" id="contactSupportModalLabel">
                    <i class="bi bi-headset me-2 text-primary"></i>VendoLink <?= term('customer_support') ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-4">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center bg-primary-subtle text-primary rounded-circle mb-3" style="width: 60px; height: 60px; font-size: 1.6rem;">
                        <i class="bi bi-headset"></i>
                    </div>
                    <h6 class="fw-bold text-white mb-1">Official Support Contacts</h6>
                    <p class="text-slate-300 small mb-2">Direct assistance for hardware, software, and accounting.</p>

                    <div class="p-3 bg-slate-800 border border-slate-700 rounded-3 d-flex align-items-center justify-content-between gap-2 mt-3">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <i class="bi bi-envelope-at-fill text-info flex-shrink-0"></i>
                            <span class="font-monospace text-info fw-bold text-truncate" id="supportEmailText" style="font-size: .92rem;">vendolink.support@gmail.com</span>
                        </div>
                        <button type="button" class="btn btn-sm btn-primary fw-semibold text-nowrap" id="copySupportEmailBtn">
                            <i class="bi bi-clipboard me-1"></i><span id="copyBtnText">Copy Email</span>
                        </button>
                    </div>

                    <div class="p-3 bg-slate-800 border border-slate-700 rounded-3 d-flex align-items-center justify-content-between gap-2 mt-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-telephone-fill text-success flex-shrink-0"></i>
                            <span class="font-monospace text-white fw-bold" id="supportPhoneText" style="font-size: .95rem;">0962 525 6463</span>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="tel:09625256463" class="btn btn-sm btn-outline-success fw-semibold">
                                <i class="bi bi-telephone-out me-1"></i>Call
                            </a>
                            <button type="button" class="btn btn-sm btn-secondary fw-semibold text-nowrap" id="copySupportPhoneBtn">
                                <i class="bi bi-clipboard me-1"></i><span id="copyPhoneBtnText">Copy Phone</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="border-top border-slate-800 pt-3 mb-3">
                    <div class="text-white fw-bold small mb-2"><i class="bi bi-box-arrow-up-right me-1 text-info"></i>Open Directly in Webmail</div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="https://mail.google.com/mail/?view=cm&fs=1&to=vendolink.support@gmail.com&su=VendoLink%20Support%20Request" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-danger flex-fill fw-semibold">
                            <i class="bi bi-google me-1"></i>Open Gmail
                        </a>
                        <a href="https://outlook.live.com/mail/0/deeplink/compose?to=vendolink.support@gmail.com&subject=VendoLink%20Support%20Request" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary flex-fill fw-semibold">
                            <i class="bi bi-microsoft me-1"></i>Open Outlook
                        </a>
                        <a href="https://compose.mail.yahoo.com/?to=vendolink.support@gmail.com&subject=VendoLink%20Support%20Request" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-warning flex-fill fw-semibold">
                            <i class="bi bi-envelope-paper me-1"></i>Open Yahoo
                        </a>
                    </div>
                </div>

                <div class="border-top border-slate-800 pt-3">
                    <div class="row g-3 text-start small">
                        <div class="col-6">
                            <div class="text-white fw-bold mb-1"><i class="bi bi-cpu me-1 text-warning"></i>Hardware &amp; ESP32</div>
                            <div class="text-slate-400">Sensor calibration, relay wiring, and coin acceptor support.</div>
                        </div>
                        <div class="col-6">
                            <div class="text-white fw-bold mb-1"><i class="bi bi-clock-history me-1 text-success"></i>Support Hours</div>
                            <div class="text-slate-400">Mon - Sat, 8:00 AM - 6:00 PM</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- VendoLink JS -->
<script src="<?= ASSETS_URL ?>/js/app.js?v=<?= e((string) filemtime(ROOT_PATH . '/assets/js/app.js')) ?>"></script>

<script>
(function(){
    'use strict';

    // 1. Section Tab Switching
    // 1. Section Switcher + URL Sync (survives F5 refresh & POST saves)
    var navBtns = document.querySelectorAll('.settings-nav-btn');
    var panes   = document.querySelectorAll('.settings-section-pane');
    var formEl  = document.getElementById('notifForm');
    var secIn   = document.getElementById('settingsSectionInput');
    var validSections = <?= json_encode($allowedSections) ?>;
    var defaultSection = <?= json_encode($defaultSection) ?>;

    function activateSettingsSection(target, syncUrl) {
        if (validSections.indexOf(target) === -1) target = defaultSection;
        navBtns.forEach(function(b) {
            var isMatch = (b.dataset.section === target);
            b.classList.toggle('active', isMatch);
            if (isMatch) {
                b.setAttribute('aria-current', 'page');
            } else {
                b.removeAttribute('aria-current');
            }
        });
        panes.forEach(function(p) {
            var match = (p.dataset.pane === target);
            p.classList.toggle('d-none', !match);
            p.classList.toggle('d-flex', match);
        });
        if (secIn) secIn.value = target;
        if (formEl) {
            var baseAction = <?= json_encode(BASE_URL . '/settings/index.php') ?>;
            formEl.setAttribute('action', target === defaultSection ? baseAction : (baseAction + '?section=' + encodeURIComponent(target)));
        }
        if (syncUrl !== false && window.history && window.history.replaceState) {
            try {
                var u = new URL(window.location.href);
                u.searchParams.set('section', target);
                var h = (u.hash || '').replace(/^#/, '').toLowerCase();
                if (validSections.indexOf(h) !== -1) {
                    u.hash = '';
                }
                window.history.replaceState(null, '', u.pathname + u.search + u.hash);
            } catch (e) {}
        }
    }

    navBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            activateSettingsSection(btn.dataset.section || 'notifications', true);
        });
    });

    try {
        var initUrl = new URL(window.location.href);
        var initHash = (window.location.hash || '').replace(/^#/, '').toLowerCase();
        if (!initUrl.searchParams.has('section') && validSections.indexOf(initHash) !== -1) {
            activateSettingsSection(initHash, true);
        }
    } catch (e) {}

    // 2. Sound & Quiet Hours Conditional Controls
    var soundToggle = document.getElementById('soundMasterToggle');
    var soundSubs   = document.getElementById('soundSubOptions');
    var quietToggle = document.getElementById('quietHoursToggle');
    var quietRange  = document.getElementById('quietHoursRange');

    function syncConditionalPanes() {
        if (soundToggle && soundSubs) soundSubs.classList.toggle('d-none', !soundToggle.checked);
        if (quietToggle && quietRange) quietRange.classList.toggle('d-none', !quietToggle.checked);
    }
    soundToggle?.addEventListener('change', syncConditionalPanes);
    quietToggle?.addEventListener('change', syncConditionalPanes);

    // 3. Unsaved Changes Sticky Bar
    var stickyBar = document.getElementById('settingsStickyBar');
    if (formEl && stickyBar) {
        var markDirty = function(e) {
            if (e && e.target && e.target.hasAttribute && e.target.hasAttribute('data-theme-choice')) return;
            stickyBar.classList.remove('d-none');
        };
        formEl.addEventListener('input', markDirty);
        formEl.addEventListener('change', markDirty);
        formEl.addEventListener('reset', function() {
            setTimeout(function() {
                stickyBar.classList.add('d-none');
                syncConditionalPanes();
                var activeNav = document.querySelector('.settings-nav-btn.active');
                if (activeNav && secIn) {
                    secIn.value = activeNav.dataset.section || 'notifications';
                }
            }, 0);
        });
    }



    // 5. Support Copy Actions
    function copyToClipboard(text, btnEl, textEl, defaultLabel) {
        var doFeedback = function() {
            if (!textEl) return;
            textEl.textContent = 'Copied!';
            btnEl.classList.remove('btn-primary', 'btn-secondary');
            btnEl.classList.add('btn-success');
            setTimeout(function() {
                textEl.textContent = defaultLabel;
                btnEl.classList.remove('btn-success');
                btnEl.classList.add('btn-primary');
            }, 2500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(doFeedback).catch(function() {
                var tmp = document.createElement('textarea');
                tmp.value = text;
                document.body.appendChild(tmp);
                tmp.select();
                document.execCommand('copy');
                document.body.removeChild(tmp);
                doFeedback();
            });
        }
    }
    document.getElementById('copySupportEmailBtn')?.addEventListener('click', function() {
        copyToClipboard('vendolink.support@gmail.com', this, document.getElementById('copyBtnText'), 'Copy Email');
    });
    document.getElementById('copySupportPhoneBtn')?.addEventListener('click', function() {
        copyToClipboard('09625256463', this, document.getElementById('copyPhoneBtnText'), 'Copy Phone');
    });
})();
</script>

</body>
</html>
