<?php
/**
 * ============================================================
 * VendoLink — System Alerts & Notifications Center
 * ============================================================
 *
 * Real-time monitoring hub for hardware telemetry, low tank level floaters,
 * and connection logs.
 *
 * @package VendoLink
 * @version 2.5
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../models/Transaction.php';
require_once __DIR__ . '/../models/Maintenance.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/Setting.php';

// Requires authentication
require_auth();

$transactionModel  = new Transaction();
$maintenanceModel  = new Maintenance();
$notificationModel = new Notification();
$ownerNotificationSettings = new Setting();

$ownerId       = current_owner_id() ?: (int)($_SESSION['user_id'] ?? 1);
$quickPrefs = [
    'inapp_notif_enabled' => $ownerNotificationSettings->getOwnerNotification($ownerId, 'inapp_notif_enabled', '1') === '1',
    'notif_sound_enabled' => $ownerNotificationSettings->getOwnerNotification($ownerId, 'notif_sound_enabled', '1') === '1',
    'notif_sound_critical' => $ownerNotificationSettings->getOwnerNotification($ownerId, 'notif_sound_critical', '1') === '1',
];
$rawFilter     = strtolower(trim((string)($_GET['filter'] ?? 'all')));
$activeFilter = in_array($rawFilter, ['all','unread','alerts','activity'], true) ? $rawFilter : 'all';

// Handle "Mark all as read" action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all_read') {
    $notificationModel->markAllAsRead($ownerId);
    $_SESSION['notifications_read_at'] = time();
    flash('success', 'All notifications marked as read.');
    redirect('dashboard/alerts.php' . ($activeFilter !== 'all' ? '?filter=' . urlencode($activeFilter) : ''));
}

$summaryMetrics = $notificationModel->getSummaryCounts($ownerId);
$notificationMachines = Database::getInstance()->query("SELECT DISTINCT m.id, m.name FROM notifications n JOIN machines m ON m.id=n.machine_id WHERE n.user_id=:uid ORDER BY m.name", [':uid'=>$ownerId])->fetchAll();
$totalAlerts     = $summaryMetrics['total'];
$alertCount      = $summaryMetrics['alerts'];
$eventCount      = $summaryMetrics['events'];
$unreadCount     = $summaryMetrics['unread'] ?? $notificationModel->getUnreadCount($ownerId);
$criticalCount   = $summaryMetrics['critical'];
$hardwareCount   = $summaryMetrics['hardware'];

// Load the first notification batch; older items are fetched with Load more.
$perPage            = 15;
$notificationFilters = ['search' => trim((string)($_GET['search'] ?? '')), 'date' => (string)($_GET['date'] ?? ''), 'machine' => (int)($_GET['machine'] ?? 0)];
$totalFilteredItems = $notificationModel->getTotalCount($ownerId, $activeFilter, $notificationFilters);
$totalPages = max(1, (int)ceil($totalFilteredItems / $perPage));
$notificationPage = min($totalPages, max(1, (int)($_GET['page'] ?? 1)));
$offset = ($notificationPage - 1) * $perPage;

$pagedNotifications = $notificationModel->getForOwner($ownerId, $activeFilter, $perPage, $offset, $notificationFilters);


if (!function_exists('build_alerts_url')) {
    function build_alerts_url(array $overrides = []): string
    {
        global $activeFilter;
        $params = array_merge(['filter' => $activeFilter], $_GET, $overrides);
        if (isset($params['filter']) && $params['filter'] === 'all') {
            unset($params['filter']);
        }
        return 'alerts.php' . (!empty($params) ? '?' . http_build_query($params) : '');
    }
}

$pageTitle   = term('alerts', 'Notifications');
$currentPage = 'alerts';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../views/partials/theme_init.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= APP_NAME ?> — Notifications">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle) ?> — <?= APP_NAME ?></title>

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
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2338bdf8' stroke-width='2'><path d='M13 2L3 14h9l-1 8 10-12h-9l1-8z'/></svg>">
    <link rel="icon" type="image/svg+xml" href="<?= ASSETS_URL ?>/images/favicon.svg?v=<?= e((string) filemtime(ROOT_PATH . '/assets/images/favicon.svg')) ?>">
</head>
<body class="dashboard-body notifications-page">

<div class="app-shell">

    <!-- Sidebar -->
    <?php require_once __DIR__ . '/../views/layouts/sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="main-content" id="mainContent">

        <!-- Top Navigation -->
        <?php require_once __DIR__ . '/../views/layouts/topnav.php'; ?>

        <!-- Page Content -->
        <main class="page-content" id="pageContent">

            <!-- Flash Messages -->
            <?php if ($flashHtml = render_flash()): ?>
                <div class="flash-container mb-3">
                    <?= $flashHtml ?>
                </div>
            <?php endif; ?>

            <!-- Notifications header -->
            <div class="notifications-heading">
                <div>
                    <h1 class="page-title mb-1">Notifications</h1>
                    <p class="page-subtitle mb-0"><span id="notificationUnreadCount"><?= (int)$unreadCount ?></span> unread · <span id="notificationAlertCount"><?= (int)$alertCount ?></span> alerts · <span id="notificationEventCount"><?= (int)$eventCount ?></span> events</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" id="quickSettingsOpen" class="notification-icon-button" aria-label="Open Quick settings" aria-haspopup="dialog" aria-controls="quickSettingsDialog"><i class="bi bi-gear" aria-hidden="true"></i></button>
                    <form method="POST" action="<?= BASE_URL ?>/dashboard/alerts.php<?= $activeFilter !== 'all' ? '?filter=' . e($activeFilter) : '' ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="mark_all_read">
                        <button type="submit" class="notification-mark-all">Mark all as read</button>
                    </form>
                </div>
            </div>

            <div id="quickSettingsBackdrop" class="quick-settings-backdrop" hidden></div>
            <section id="quickSettingsDialog" class="quick-settings-popover" role="dialog" aria-modal="true" aria-labelledby="quickSettingsTitle" aria-hidden="true" hidden data-csrf="<?= e(csrf_token()) ?>" data-endpoint="<?= BASE_URL ?>/api/notification_preferences.php">
                <div class="d-flex justify-content-between align-items-center mb-3"><h2 id="quickSettingsTitle" class="h5 mb-0">Quick settings</h2><button type="button" id="quickSettingsClose" class="notification-icon-button" aria-label="Close Quick settings"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>
                <?php foreach ([['inapp_notif_enabled','Web popups'],['notif_sound_enabled','Sound'],['notif_sound_critical','Critical alert sound']] as [$quickKey,$quickLabel]): ?>
                <div class="quick-setting-row"><span><?= e($quickLabel) ?></span><button class="quick-switch" type="button" role="switch" aria-label="<?= e($quickLabel) ?>" aria-checked="<?= $quickPrefs[$quickKey] ? 'true' : 'false' ?>" data-setting-key="<?= e($quickKey) ?>"><span></span></button></div>
                <?php endforeach; ?>
                <a class="quick-settings-link" href="<?= BASE_URL ?>/settings/index.php#notifForm">All notification settings <span aria-hidden="true">→</span></a>
                <p class="quick-settings-status small text-secondary mb-0" id="quickSettingsStatus" aria-live="polite"></p>
            </section>

            <nav class="notification-filter-chips" aria-label="Filter notifications">
                <?php foreach (['all'=>'All','unread'=>'Unread','alerts'=>'Alerts','activity'=>'Activity'] as $filterKey=>$filterLabel):
                    $count = match($filterKey) { 'all'=>$totalAlerts, 'unread'=>$unreadCount, 'alerts'=>$alertCount, 'activity'=>$eventCount };
                ?>
                    <a class="notification-filter-chip <?= $activeFilter === $filterKey ? 'active' : '' ?>" href="<?= build_alerts_url(['filter'=>$filterKey,'page'=>1]) ?>" <?= $activeFilter === $filterKey ? 'aria-current="page"' : '' ?>><?= e($filterLabel) ?> <span><?= (int)$count ?></span></a>
                <?php endforeach; ?>
            </nav>

            <!-- Filter Tabs & Main Panel -->
            <div class="report-section-card alert-stream-card mb-4">

                <!-- Notifications Stream List -->
                <div class="alert-stream-container">
                    <div class="alert-stream-list" id="alertStreamList" data-last-id="<?= !empty($pagedNotifications) ? (int)$pagedNotifications[0]['id'] : 0 ?>">
                    <?php if (empty($pagedNotifications)): ?>
                        <div class="alert-stream-empty" id="alertStreamEmpty"><i class="bi bi-bell-slash text-muted display-4 d-block mb-3" aria-hidden="true"></i><h5 class="text-light font-semibold mb-1">Nothing here. You are all caught up.</h5></div>
                    <?php else: ?>
                            <?php $lastDayKey = ''; foreach ($pagedNotifications as $n):
                                $timeVal = !empty($n['created_at']) ? $n['created_at'] : date('Y-m-d H:i:s');
                                $dayKey = date('Y-m-d', strtotime($timeVal));
                                $dayLabel = $dayKey === date('Y-m-d') ? 'Today' : ($dayKey === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('F j, Y', strtotime($timeVal)));
                                $isUnread = empty($n['is_read']);
                                if ($dayKey !== $lastDayKey): $lastDayKey = $dayKey;
                            ?>
                                <h2 class="notification-day-label" data-day="<?= e($dayKey) ?>" <?= $dayKey === date('Y-m-d') ? 'id="notificationTodayHeading"' : '' ?>><?= e($dayLabel) ?></h2>
                                <?php endif; ?>
                                <article class="alert-card-item notification-row <?= $isUnread ? 'is-unread' : '' ?>" id="alert-card-<?= (int)$n['id'] ?>" data-title="<?= e(strtolower($n['title'])) ?>" data-message="<?= e(strtolower($n['message'])) ?>" data-machine-id="<?= (int)($n['machine_id'] ?? 0) ?>" data-date="<?= e($dayKey) ?>">
                                    
                                    <!-- Alert Type Icon -->
                                    <div class="notif-icon notif-icon-<?= $n['type'] ?> p-2 rounded-3 flex-shrink-0">
                                        <i class="bi <?= $n['icon'] ?> fs-5"></i>
                                    </div>

                                    <!-- Alert Content -->
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                            <h6 class="font-bold mb-0 text-light me-2">
                                                <?= e($n['title']) ?>
                                                <?php if ($isUnread): ?>
                                                    <span class="notification-unread-dot ms-2" aria-label="Unread"></span>
                                                <?php endif; ?>
                                            </h6>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if ($isUnread): ?>
                                                    <button type="button" class="notification-mark-read" aria-label="Mark <?= e($n['title']) ?> as read" onclick="markAlertRead(<?= (int)$n['id'] ?>, this)">Mark read
                                                    </button>
                                                <?php endif; ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary border-opacity-25">
                                                    <?= e($n['badge']) ?>
                                                </span>
                                                <span class="text-muted small">
                                                    <i class="bi bi-clock me-1"></i><?= date('M j, Y g:i A', strtotime($timeVal)) ?>
                                                </span>
                                            </div>
                                        </div>

                                        <p class="notification-row-message notification-message"><?= e($n['message']) ?></p>
                                        <span class="notification-machine-name"><?= e($n['machine_name'] ?: 'VendoLink') ?></span>
                                    </div>

                                </article>
                            <?php endforeach; ?>
                    <?php endif; ?>
                    </div>
                </div>

                <?php
                $shownCount = count($pagedNotifications);
                $hasMoreNotifications = ($shownCount > 0 && $totalFilteredItems > $shownCount);
                $lastShownId = $shownCount > 0 ? (int)($pagedNotifications[$shownCount - 1]['id'] ?? 0) : 0;
                ?>
                <div class="notification-load-more-footer">
                    <div class="small text-secondary" id="loadMoreCount" aria-live="polite">Showing <?= $shownCount ?> of <?= (int)$totalFilteredItems ?> notifications</div>
                    <?php if ($hasMoreNotifications): ?>
                    <div id="loadMoreWrap">
                        <button type="button"
                                class="notification-mark-all d-inline-flex align-items-center gap-2"
                                id="loadMoreNotifications"
                                data-endpoint="<?= BASE_URL ?>/api/notifications.php"
                                data-before-id="<?= $lastShownId ?>"
                                data-filter="<?= e($activeFilter) ?>"
                                data-search="<?= e($notificationFilters['search'] ?? '') ?>"
                                data-date="<?= e($notificationFilters['date'] ?? '') ?>"
                                data-machine="<?= (int)($notificationFilters['machine'] ?? 0) ?>">
                            <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                            <span class="load-more-label">View More</span>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </main>

        <!-- Page Footer -->
        <footer class="app-footer">
            <span><?= APP_NAME ?> &copy; <?= date('Y') ?></span>
            <span>Powered by VendoCore IoT Controller</span>
        </footer>

    </div><!-- /.main-content -->

</div><!-- /.app-shell -->

<!-- Bootstrap 5 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- VendoLink JS -->
<script src="<?= ASSETS_URL ?>/js/app.js?v=<?= e((string) filemtime(ROOT_PATH . '/assets/js/app.js')) ?>"></script>
<script>
async function markAlertRead(id, btn) {
    if (!id) return;
    if (btn) btn.disabled = true;
    try {
        const res = await fetch('<?= BASE_URL ?>/api/notifications.php', {
            method: 'POST',
            body: new URLSearchParams({ action: 'mark_read', id: String(id), csrf_token: document.getElementById('quickSettingsDialog')?.dataset.csrf || '' })
        });
        const data = await res.json();
        if (data && data.success) {
            const card = document.getElementById('alert-card-' + id);
            if (card) {
                card.classList.remove('is-unread');
                const badge = card.querySelector('.notification-unread-dot');
                if (badge) badge.remove();
            }
            if (btn) btn.remove();
            const unreadLabel = document.getElementById('notificationUnreadCount');
            if (unreadLabel) unreadLabel.textContent = data.unread_count;
            if (window.VendoLink && window.VendoLink.LiveSync && typeof window.VendoLink.LiveSync.updateBellAndDropdown === 'function') {
                window.VendoLink.LiveSync.updateBellAndDropdown({
                    unread_count: data.unread_count,
                    summary: data.summary
                });
            }
        } else if (btn) {
            btn.disabled = false;
        }
    } catch (e) {
        if (btn) btn.disabled = false;
    }
}


(() => {
    const openButton = document.getElementById('quickSettingsOpen');
    const closeButton = document.getElementById('quickSettingsClose');
    const dialog = document.getElementById('quickSettingsDialog');
    const backdrop = document.getElementById('quickSettingsBackdrop');
    const status = document.getElementById('quickSettingsStatus');
    if (!openButton || !dialog || !backdrop) return;
    const close = () => { dialog.hidden = true; backdrop.hidden = true; dialog.setAttribute('aria-hidden','true'); openButton.focus(); };
    const open = () => { const rect=openButton.getBoundingClientRect(); dialog.style.top=Math.min(rect.bottom+8,window.innerHeight-320)+'px'; dialog.style.right=Math.max(16,window.innerWidth-rect.right)+'px'; dialog.hidden = false; backdrop.hidden = false; dialog.setAttribute('aria-hidden','false'); closeButton?.focus(); };
    openButton.addEventListener('click', open); closeButton?.addEventListener('click', close); backdrop.addEventListener('click', close);
    document.addEventListener('keydown', e => { if (dialog.hidden) return; if (e.key === 'Escape') { e.preventDefault(); close(); } if (e.key === 'Tab') { const controls=[...dialog.querySelectorAll('button,a[href]')]; const first=controls[0], last=controls[controls.length-1]; if (e.shiftKey && document.activeElement===first) { e.preventDefault(); last.focus(); } else if (!e.shiftKey && document.activeElement===last) { e.preventDefault(); first.focus(); } } });
    dialog.querySelectorAll('.quick-switch').forEach(button => button.addEventListener('click', async () => {
        const old = button.getAttribute('aria-checked') === 'true'; const next = !old; button.setAttribute('aria-checked', String(next)); button.disabled = true;
        status.textContent = 'Saving…';
        try {
            const body = new URLSearchParams({ action:'save_quick', key:button.dataset.settingKey, value:next?'1':'0', csrf_token:dialog.dataset.csrf });
            const response = await fetch(dialog.dataset.endpoint, { method:'POST', credentials:'same-origin', headers:{'Accept':'application/json'}, body });
            const result = await response.json(); if (!response.ok || !result.success) throw new Error('Could not save');
            status.textContent = 'Saved';
        } catch (error) { button.setAttribute('aria-checked', String(old)); status.textContent = 'Could not save. Please try again.'; }
        finally { button.disabled = false; }
    }));
})();

const loadMoreButton=document.getElementById('loadMoreNotifications');
loadMoreButton?.addEventListener('click', async () => {
    const button = loadMoreButton;
    const spinner = button.querySelector('.spinner-border');
    const label = button.querySelector('.load-more-label');
    button.disabled = true;
    spinner?.classList.remove('d-none');
    label.textContent = 'Loading…';
    try {
        const params = new URLSearchParams({action:'load_more', before_id:button.dataset.beforeId || '0', filter:button.dataset.filter || 'all', search:button.dataset.search || '', date:button.dataset.date || '', machine:button.dataset.machine || ''});
        const response = await fetch(button.dataset.endpoint + '?' + params.toString(), {headers:{'Accept':'application/json'}, credentials:'same-origin', cache:'no-store'});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error('Load more failed');
        appendNotificationPage(result.items || []);
        const shown = document.querySelectorAll('#alertStreamList .notification-row').length;
        const totalPages = Math.max(1, Math.ceil(Number(result.total || 0) / 25));
        const currentPage = Math.min(totalPages, Math.max(1, Math.ceil(shown / 25)));
        if (result.items?.length) button.dataset.beforeId = String(result.items[result.items.length - 1].id);
        const count = document.getElementById('loadMoreCount');
        if (count) count.textContent = `Showing ${shown} of ${result.total} notifications (Page ${currentPage} of ${totalPages})`;
        if (!result.has_more || !result.loaded) document.getElementById('loadMoreWrap')?.remove();
        else { button.disabled = false; label.textContent = 'View More'; spinner?.classList.add('d-none'); }
    } catch (error) {
        button.disabled = false;
        label.textContent = 'Try again';
        spinner?.classList.add('d-none');
    }
});
function appendNotificationPage(items) {
    const list = document.getElementById('alertStreamList');
    if (!list) return;
    document.getElementById('alertStreamEmpty')?.remove();
    items.forEach(item => {
        if (document.getElementById('alert-card-' + item.id)) return;
        const date = (item.created_at || '').slice(0, 10);
        let heading = [...list.querySelectorAll('.notification-day-label')].find(h => h.dataset.day === date);
        if (!heading) {
            heading = document.createElement('h2');
            heading.className = 'notification-day-label';
            heading.dataset.day = date;
            heading.textContent = item.day_label || date;
            list.appendChild(heading);
        }
        const card = document.createElement('article');
        card.className = 'alert-card-item notification-row' + (!item.is_read ? ' is-unread' : '');
        card.id = 'alert-card-' + item.id;
        card.dataset.title = (item.title || '').toLowerCase();
        card.dataset.message = (item.message || '').toLowerCase();
        card.dataset.machineId = String(item.machine_id || 0);
        card.dataset.date = date;
        const readAction = !item.is_read ? `<button type="button" class="notification-mark-read" aria-label="Mark ${escapeHtml(item.title)} as read" onclick="markAlertRead(${Number(item.id)},this)">Mark read</button><span class="notification-unread-dot ms-2" aria-label="Unread"></span>` : '';
        card.innerHTML = `<div class="notif-icon notif-icon-${escapeHtml(item.type)}"><i class="bi ${escapeHtml(item.icon)}" aria-hidden="true"></i></div><div class="flex-grow-1 min-w-0"><div class="d-flex flex-wrap align-items-center justify-content-between gap-2"><h6 class="mb-0 text-light">${escapeHtml(item.title)} ${readAction}</h6><span class="text-muted small">${escapeHtml(item.formatted_time || '')}</span></div><p class="notification-row-message notification-message">${escapeHtml(item.message)}</p><span class="notification-machine-name">${escapeHtml(item.machine_name || 'VendoLink')}${item.gpio_pin ? ` · GPIO ${escapeHtml(item.gpio_pin)}` : ''}</span></div>`;
        let cursor = heading.nextElementSibling;
        while (cursor && cursor.classList.contains('notification-row')) cursor = cursor.nextElementSibling;
        list.insertBefore(card, cursor);
    });
}

</script>
</body>
</html>
