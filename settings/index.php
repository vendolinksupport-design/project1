<?php
/**
 * ============================================================
 * VendoLink — Owner & System Settings
 * ============================================================
 *
 * Allows Owners and Administrators to configure business
 * preferences, notification channels, and system defaults.
 *
 * Settings are persisted in the `settings` database table.
 *
 * @package VendoLink
 * @version 1.1
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Setting.php';

// Access guard — Owner and Admin only
require_role([ROLE_ADMIN, ROLE_OWNER]);

$settingModel = new Setting();
$user         = current_user();
$ownerNotifId = (int)($user['id'] ?? 0);

// Define notification keys and defaults
$notificationEvents = [
    'machine_offline' => ['Machine Offline', 'The machine has lost connection.', 'bi-wifi-off', 'alert'],
    'water_low' => ['Water Level Low', 'Refill the water tank soon.', 'bi-droplet', 'alert'],
    'soap_low' => ['Soap Level Low', 'Refill the soap tank soon.', 'bi-bottle', 'alert'],
    'float_sensor_activated' => ['Float Sensor Activated', 'The water float sensor has been triggered.', 'bi-exclamation-triangle', 'alert'],
    'machine_online' => ['Machine Online', 'The machine is back online.', 'bi-wifi', 'activity'],
    'water_refilled' => ['Water Tank Refilled', 'The water level is back to normal.', 'bi-droplet', 'activity'],
    'soap_refilled' => ['Soap Tank Refilled', 'The soap level is back to normal.', 'bi-bottle', 'activity'],
    'coin_received' => ['Coin Received', 'A customer added credit to the machine.', 'bi-coin', 'activity'],
    'wash_completed' => ['Wash Completed', 'A wash cycle finished.', 'bi-washing-machine', 'activity'],
];
$notifDefaults = ['inapp_notif_enabled' => '1', 'email_notif_enabled' => '1', 'notif_sound_enabled' => '1', 'notif_sound_critical' => '1', 'notif_sound_machine' => '1', 'notif_sound_transaction' => '1', 'retention_days' => '90', 'export_before_delete' => '0'];
foreach ($notificationEvents as $eventKey => $_eventCopy) {
    $notifDefaults['notif_' . $eventKey . '_web'] = '1';
    $notifDefaults['notif_' . $eventKey . '_email'] = '1';
}
$notifKeys = array_keys($notifDefaults);

// Define business keys and defaults
$businessDefaults = [
    'business_name'    => 'VendoLink Car Wash',
    'business_email'   => 'vendolink.support@gmail.com',
    'business_phone'   => '+63 917 123 4567',
    'business_address' => '123 VendoLink Way, Metro Manila, Philippines',
];
$businessKeys = array_keys($businessDefaults);

// Handle POST — Save business or notification settings
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();

    $action = isset($_POST['reset_notifications']) ? 'reset_notifications' : ($_POST['action'] ?? 'save_notifications');

    if ($action === 'save_business') {
        $businessName    = trim($_POST['business_name']    ?? '');
        $businessEmail   = trim($_POST['business_email']   ?? '');
        $businessPhone   = trim($_POST['business_phone']   ?? '');
        $businessAddress = trim($_POST['business_address'] ?? '');

        if (empty($businessName) || empty($businessEmail) || empty($businessPhone) || empty($businessAddress)) {
            flash('danger', 'Please fill in all required business fields.');
            redirect('settings/index.php');
        }

        if (!validate_email($businessEmail)) {
            flash('danger', 'Please enter a valid business email address.');
            redirect('settings/index.php');
        }

        $settingModel->saveMany([
            'business_name'    => $businessName,
            'business_email'   => $businessEmail,
            'business_phone'   => $businessPhone,
            'business_address' => $businessAddress,
        ]);

        log_activity('BUSINESS_SETTINGS_UPDATED', 'Updated business preferences.', (int)$user['id']);

        flash('success', 'Business preferences saved successfully!');
        redirect('settings/index.php');
    }

    if ($action === 'save_notifications' || $action === 'reset_notifications') {
        $newSettings = [];
        foreach ($notifDefaults as $key => $default) {
            if ($action === 'reset_notifications') { $newSettings[$key] = $default; continue; }
            if ($key === 'retention_days') {
                $newSettings[$key] = in_array((string)($_POST[$key] ?? ''), ['30','90','365'], true) ? (string)$_POST[$key] : '90';
            } else {
                $newSettings[$key] = isset($_POST[$key]) ? '1' : '0';
            }
        }
        $settingModel->saveOwnerNotifications($ownerNotifId, $newSettings);

        log_activity('SETTINGS_UPDATED', 'Updated notification preferences.', (int)$user['id']);

        flash('success', 'Notification preferences saved successfully!');
        redirect('settings/index.php');
    }
}

// Fetch current persisted settings
$notifSettings = [];
foreach ($notifDefaults as $key => $default) { $notifSettings[$key] = $settingModel->getOwnerNotification($ownerNotifId, $key, $default); }
$businessSettings = $settingModel->getMany($businessKeys, $businessDefaults);

$pageTitle   = 'Settings';
$currentPage = 'settings';
?>
<!DOCTYPE html>
<html lang="en">
<head>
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

            <!-- Flash Messages -->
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
                        Manage business profile preferences, owner notification channels, and system defaults.
                    </p>
                </div>
                <div class="page-header-actions">
                    <a href="<?= BASE_URL ?>/dashboard/index.php" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-speedometer2 me-1"></i>Dashboard
                    </a>
                </div>
            </div>

            <!-- Settings Grid Layout -->
            <div class="row g-4">

                <!-- LEFT / MAIN COLUMN: Business & Notification Settings -->
                <div class="col-12 col-lg-8">

                    <!-- ====================================================
                         1. BUSINESS PREFERENCES SECTION
                         ==================================================== -->
                    <div class="vl-profile-panel mb-4">
                        <div class="vl-profile-panel-heading text-white fw-bold">
                            <i class="bi bi-building-fill me-2" style="color: var(--vl-primary);"></i>Business Preferences
                        </div>

                        <p class="text-slate-300 small mb-4">
                            Configure your establishment details and official business contact information for automated financial reports and audit summaries.
                        </p>

                        <form method="POST" action="<?= BASE_URL ?>/settings/index.php" id="businessForm" data-loading="true" data-confirm-save="true" data-confirm-message="Are you sure you want to save these updated business preferences?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="save_business">

                            <div class="row g-3 mb-3">
                                <!-- Business Name -->
                                <div class="col-12 col-sm-6">
                                    <label for="business_name" class="form-label text-white fw-semibold small">
                                        <i class="bi bi-shop me-1 text-primary"></i>Business / Establishment Name <span class="text-danger">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        id="business_name"
                                        name="business_name"
                                        class="form-control dark-input"
                                        value="<?= e($businessSettings['business_name']) ?>"
                                        placeholder="e.g. VendoLink Car Wash"
                                        required
                                    >
                                </div>

                                <!-- Business Email -->
                                <div class="col-12 col-sm-6">
                                    <label for="business_email" class="form-label text-white fw-semibold small">
                                        <i class="bi bi-envelope-at me-1 text-info"></i>Business Email <span class="text-danger">*</span>
                                    </label>
                                    <input
                                        type="email"
                                        id="business_email"
                                        name="business_email"
                                        class="form-control dark-input"
                                        value="<?= e($businessSettings['business_email']) ?>"
                                        placeholder="business@domain.com"
                                        required
                                    >
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <!-- Contact Number -->
                                <div class="col-12 col-sm-6">
                                    <label for="business_phone" class="form-label text-white fw-semibold small">
                                        <i class="bi bi-telephone me-1 text-success"></i>Contact Number <span class="text-danger">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        id="business_phone"
                                        name="business_phone"
                                        class="form-control dark-input"
                                        value="<?= e($businessSettings['business_phone']) ?>"
                                        placeholder="+63 917 123 4567"
                                        required
                                    >
                                </div>

                                <!-- Business Address -->
                                <div class="col-12 col-sm-6">
                                    <label for="business_address" class="form-label text-white fw-semibold small">
                                        <i class="bi bi-geo-alt me-1 text-warning"></i>Business Address <span class="text-danger">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        id="business_address"
                                        name="business_address"
                                        class="form-control dark-input"
                                        value="<?= e($businessSettings['business_address']) ?>"
                                        placeholder="123 VendoLink Way, Metro Manila"
                                        required
                                    >
                                </div>
                            </div>

                            <div class="pt-3 border-top border-slate-700 text-end">
                                <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                                    <span class="btn-text">
                                        <i class="bi bi-check2-circle me-1"></i><?= term('save_changes') ?>
                                    </span>
                                    <span class="btn-loading d-none">
                                        <span class="spinner-border spinner-border-sm me-1"></span>Saving...
                                    </span>
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Notification Preferences -->
                    <form method="POST" action="<?= BASE_URL ?>/settings/index.php" id="notifForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_notifications">
                        <div class="vl-profile-panel mb-4">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                <div class="vl-profile-panel-heading text-white fw-bold"><i class="bi bi-bell-fill me-2" style="color:var(--vl-primary)"></i>Owner notifications</div>
                                <button class="btn btn-outline-secondary btn-sm" type="submit" name="reset_notifications" value="1">Reset to default</button>
                            </div>
                            <p class="text-slate-300 small mb-3">Choose how VendoLink keeps you informed.</p>
                            <div class="row g-2 mb-4">
                                <?php foreach (['inapp_notif_enabled'=>'Web popups','email_notif_enabled'=>'Email','notif_sound_enabled'=>'Sound','notif_sound_critical'=>'Critical alert sound','notif_sound_machine'=>'Machine status sound','notif_sound_transaction'=>'Transaction sound'] as $key=>$label): ?>
                                <div class="col-12 col-sm-6 col-xl-4"><label class="settings-toggle-card d-flex align-items-center justify-content-between gap-2"><span class="settings-card-title text-white fw-semibold"><?= e($label) ?></span><input class="form-check-input m-0" type="checkbox" name="<?= e($key) ?>" value="1" aria-label="<?= e($label) ?>" <?= ($notifSettings[$key] ?? '1') === '1' ? 'checked' : '' ?>></label></div>
                                <?php endforeach; ?>
                            </div>
                            <h6 class="text-white fw-semibold mb-2">Event preferences</h6>
                            <div class="table-responsive"><table class="table table-dark table-hover align-middle mb-4"><thead><tr><th>Event</th><th class="text-center">Web popup</th><th class="text-center">Email</th></tr></thead><tbody>
                            <?php foreach ($notificationEvents as $eventKey=>$eventCopy): $color = $eventCopy[3] === 'alert' ? '#fca5a5' : (in_array($eventKey,['coin_received','wash_completed'],true) ? '#93c5fd' : '#86efac'); ?>
                            <tr><td><div class="d-flex align-items-start gap-2"><span aria-hidden="true" style="width:9px;height:9px;border-radius:50%;background:<?= e($color) ?>;margin-top:6px;flex:0 0 auto"></span><div><strong><?= e($eventCopy[0]) ?></strong><div class="small text-secondary"><?= e($eventCopy[1]) ?></div></div></div></td>
                            <?php foreach (['web','email'] as $channel): $key='notif_'.$eventKey.'_'.$channel; ?>
                            <td class="text-center"><input class="form-check-input" type="checkbox" aria-label="<?= e($eventCopy[0] . ' ' . $channel) ?>" name="<?= e($key) ?>" value="1" <?= ($notifSettings[$key] ?? '1') === '1' ? 'checked' : '' ?>></td>
                            <?php endforeach; ?></tr><?php endforeach; ?>
                            </tbody></table></div>
                            <section class="border-top border-secondary border-opacity-25 pt-3 mb-3" aria-labelledby="notificationRetentionTitle">
                                <h6 id="notificationRetentionTitle" class="text-white fw-semibold">Retention</h6>
                                <label for="retention_days" class="form-label small text-slate-300">Show in Notifications for:</label>
                                <select class="form-select form-select-sm mb-2" id="retention_days" name="retention_days" style="max-width:280px"><option value="30" <?= $notifSettings['retention_days']==='30'?'selected':'' ?>>30 days</option><option value="90" <?= $notifSettings['retention_days']==='90'?'selected':'' ?>>90 days (default)</option><option value="365" <?= $notifSettings['retention_days']==='365'?'selected':'' ?>>1 year</option></select>
                                <p class="small text-secondary mb-2">Older notifications move to History. History keeps 12 months, then they are deleted.</p>
                                <label class="d-flex align-items-center gap-2 small text-slate-300"><input class="form-check-input" type="checkbox" name="export_before_delete" value="1" <?= ($notifSettings['export_before_delete'] ?? '0')==='1'?'checked':'' ?>>Export to CSV before deleting</label>
                            </section>
                            <div class="d-flex gap-2 flex-wrap"><button type="button" id="testNotifButton" class="btn btn-outline-info btn-sm" data-endpoint="<?= BASE_URL ?>/api/notifications.php" data-csrf="<?= e(csrf_token()) ?>"><i class="bi bi-bell me-1"></i><span>Test notification</span></button><button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save changes</button></div>
                        </div>
                    </form>
                    <script>document.getElementById('testNotifButton')?.addEventListener('click',async(e)=>{const b=e.currentTarget,s=b.querySelector('span');b.disabled=true;s.textContent='Creating…';try{const r=await fetch(b.dataset.endpoint,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json'},body:new URLSearchParams({action:'test_notification',csrf_token:b.dataset.csrf})});const d=await r.json();if(!r.ok||!d.success)throw new Error(d.error||'Could not create test notification');window.VendoLink?.toast('Test notification saved to your notification history.','info',5000);if(window.VendoLink?.LiveSync?.playAlertChime)window.VendoLink.LiveSync.playAlertChime(false);s.textContent='Test notification';}catch(err){window.VendoLink?.toast(err.message||'Could not create test notification.','danger',5000);s.textContent='Try again';}finally{b.disabled=false;}});</script>

                <!-- RIGHT COLUMN: Support & Assistance -->
                <div class="col-12 col-lg-4">
                    <!-- Quick Support Panel -->
                    <div class="vl-profile-panel">
                        <div class="vl-profile-panel-heading text-white fw-bold">
                            <i class="bi bi-headset me-2" style="color: var(--vl-primary);"></i><?= term('customer_support') ?>
                        </div>
                        <p class="text-slate-300 small mb-3">
                            For system configurations, hardware ESP32 integration, or custom notification setups, reach out to customer support.
                        </p>
                        <button type="button" class="btn btn-outline-info btn-sm w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#contactSupportModal">
                            <i class="bi bi-envelope-fill me-1"></i><?= term('customer_support') ?>
                        </button>
                    </div>
                </div>

            </div>

        </main>
        
        <!-- Page Footer -->
        <footer class="app-footer">
            <span><?= APP_NAME ?> v<?= APP_VERSION ?> &copy; <?= date('Y') ?></span>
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

                    <!-- Support Email Box -->
                    <div class="p-3 bg-slate-800 border border-slate-700 rounded-3 d-flex align-items-center justify-content-between gap-2 mt-3">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <i class="bi bi-envelope-at-fill text-info flex-shrink-0"></i>
                            <span class="font-monospace text-info fw-bold text-truncate" id="supportEmailText" style="font-size: .92rem;">vendolink.support@gmail.com</span>
                        </div>
                        <button type="button" class="btn btn-sm btn-primary fw-semibold text-nowrap" id="copySupportEmailBtn">
                            <i class="bi bi-clipboard me-1"></i><span id="copyBtnText">Copy Email</span>
                        </button>
                    </div>

                    <!-- Support Phone Box -->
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

                <!-- Webmail Quick Compose Options -->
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
<script src="<?= ASSETS_URL ?>/js/app.js?v=<?= e((string) filemtime(ROOT_PATH . '/assets/css/app.css')) ?>"></script>

<script>
(function(){
    'use strict';
    // Auto-save notification switches on toggle
    var notifForm = document.getElementById('notifForm');
    if (notifForm) {
        var autoToggles = notifForm.querySelectorAll('.auto-save-toggle');
        autoToggles.forEach(function(toggle) {
            toggle.addEventListener('change', function() {
                if (typeof notifForm.requestSubmit === 'function') {
                    notifForm.requestSubmit();
                } else {
                    notifForm.submit();
                }
            });
        });
    }

    // Copy Email Action
    var copyBtn  = document.getElementById('copySupportEmailBtn');
    var copyText = document.getElementById('copyBtnText');
    if (copyBtn) {
        copyBtn.addEventListener('click', function() {
            var email = 'vendolink.support@gmail.com';
            copyToClipboard(email, copyBtn, copyText, 'Copy Email');
        });
    }

    // Copy Phone Action
    var copyPhoneBtn  = document.getElementById('copySupportPhoneBtn');
    var copyPhoneText = document.getElementById('copyPhoneBtnText');
    if (copyPhoneBtn) {
        copyPhoneBtn.addEventListener('click', function() {
            var phone = '09625256463';
            copyToClipboard(phone, copyPhoneBtn, copyPhoneText, 'Copy Phone');
        });
    }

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
                doFallback(text, doFeedback);
            });
        } else {
            doFallback(text, doFeedback);
        }
    }

    function doFallback(text, callback) {
        var tempInput = document.createElement('textarea');
        tempInput.value = text;
        document.body.appendChild(tempInput);
        tempInput.select();
        document.execCommand('copy');
        document.body.removeChild(tempInput);
        callback();
    }
})();
</script>

</body>
</html>
