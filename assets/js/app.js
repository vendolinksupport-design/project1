/**
 * ============================================================
 * VendoLink — app.js
 * ============================================================
 *
 * Provides: Sidebar toggle, clock, CSRF auto-injection,
 * session timeout warning, toast notifications, logout confirm,
 * and Bootstrap tooltip initialization.
 *
 * @package VendoLink
 * @version 1.0
 */

'use strict';

// ============================================================
// DOMContentLoaded & Boot — Boot all features
// ============================================================
function bootVendoLink() {
    initThemeToggle();
    initEntryLoader();
    initSkeletonLoader();
    initPullToRefresh();
    initSidebar();
    initClock();
    initTooltips();
    initLogoutConfirm();
    initPasswordToggle();
    initFormLoadingState();
    initAutoHideAlerts();
    initInactivityTimer();
    initNotificationPoller();
    initLucideIcons();
    initUrlTabSync();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootVendoLink);
} else {
    bootVendoLink();
}

// ============================================================
// 1. Sidebar Toggle (mobile & desktop collapse)
// ============================================================
function initSidebar() {
    const sidebar        = document.getElementById('sidebar');
    const sidebarToggle  = document.getElementById('sidebarToggle');
    const sidebarClose   = document.getElementById('sidebarClose');
    const sidebarOverlay = document.getElementById('sidebarOverlay');

    if (!sidebar) return;

    /**
     * Open the sidebar (mobile).
     */
    function openSidebar() {
        sidebar.classList.add('sidebar-open');
        if (sidebarOverlay) sidebarOverlay.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    /**
     * Close the sidebar (mobile).
     */
    function closeSidebar() {
        sidebar.classList.remove('sidebar-open');
        if (sidebarOverlay) sidebarOverlay.classList.remove('active');
        document.body.style.overflow = '';
    }

    // Toggle button (hamburger in topnav)
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            sidebar.classList.contains('sidebar-open') ? closeSidebar() : openSidebar();
        });
    }

    // Close button inside sidebar (mobile)
    if (sidebarClose) {
        sidebarClose.addEventListener('click', closeSidebar);
    }

    // Overlay click
    if (sidebarOverlay) {
        sidebarOverlay.addEventListener('click', closeSidebar);
    }

    // Close sidebar on resize to desktop
    window.addEventListener('resize', function () {
        if (window.innerWidth >= 992) {
            closeSidebar();
        }
    });

    // Submenu collapse sync
    const submenuParents = document.querySelectorAll('.nav-link-parent[data-bs-toggle="collapse"]');
    submenuParents.forEach(function (parentLink) {
        const targetId = parentLink.getAttribute('href') || parentLink.getAttribute('data-bs-target');
        const targetCollapse = targetId ? document.querySelector(targetId) : null;
        if (targetCollapse) {
            targetCollapse.addEventListener('show.bs.collapse', function () {
                parentLink.setAttribute('aria-expanded', 'true');
                const parentItem = parentLink.closest('.nav-item-has-submenu');
                if (parentItem) parentItem.classList.add('open');
            });
            targetCollapse.addEventListener('hide.bs.collapse', function () {
                parentLink.setAttribute('aria-expanded', 'false');
                const parentItem = parentLink.closest('.nav-item-has-submenu');
                if (parentItem) parentItem.classList.remove('open');
            });
        }
    });
}

// ============================================================
// Lucide Icons Engine & Auto-Renderer
// ============================================================
const LUCIDE_PATHS = {
    'layers': '<polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline>',
    'search': '<circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>',
    'filter': '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>',
    'trending-up': '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline>',
    'trending-down': '<polyline points="23 18 13.5 8.5 8.5 13.5 1 6"></polyline><polyline points="17 18 23 18 23 12"></polyline>',
    'dollar-sign': '<line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>',
    'wallet': '<path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"></path><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"></path><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"></path>',
    'history': '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path><path d="M12 7v5l4 2"></path>',
    'gauge': '<path d="m12 14 4-4"></path><path d="M3.34 19a10 10 0 1 1 17.32 0"></path>',
    'layout-dashboard': '<rect width="7" height="9" x="3" y="3" rx="1"></rect><rect width="7" height="5" x="14" y="3" rx="1"></rect><rect width="7" height="9" x="14" y="12" rx="1"></rect><rect width="7" height="5" x="3" y="16" rx="1"></rect>',
    'server': '<rect width="20" height="8" x="2" y="2" rx="2" ry="2"></rect><rect width="20" height="8" x="2" y="14" rx="2" ry="2"></rect><line x1="6" x2="6.01" y1="6" y2="6"></line><line x1="6" x2="6.01" y1="18" y2="18"></line>',
    'hard-drive': '<line x1="22" x2="2" y1="12" y2="12"></line><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"></path><line x1="6" x2="6.01" y1="16" y2="16"></line><line x1="10" x2="10.01" y1="16" y2="16"></line>',
    'bell': '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"></path><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"></path>',
    'bell-ring': '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"></path><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"></path><path d="M4 2C2.8 3.7 2 5.7 2 8"></path><path d="M22 8c0-2.3-.8-4.3-2-6"></path>',
    'bell-off': '<path d="M8.7 3A6 6 0 0 1 18 8a21.3 21.3 0 0 0 .6 5"></path><path d="M17 17H3s3-2 3-9a4.67 4.67 0 0 1 .3-1.7"></path><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"></path><line x1="1" x2="23" y1="1" y2="23"></line>',
    'wrench': '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>',
    'users': '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
    'user': '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>',
    'user-check': '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><polyline points="16 11 18 13 22 9"></polyline>',
    'settings': '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"></path><circle cx="12" cy="12" r="3"></circle>',
    'log-out': '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" x2="9" y1="12" y2="12"></line>',
    'log-in': '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path><polyline points="10 17 15 12 10 7"></polyline><line x1="15" x2="3" y1="12" y2="12"></line>',
    'rotate-cw': '<path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"></path><path d="M21 3v5h-5"></path>',
    'rotate-ccw': '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path>',
    'refresh-cw': '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"></path><path d="M21 3v5h-5"></path><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"></path><path d="M8 16H3v5"></path>',
    'chevron-down': '<polyline points="6 9 12 15 18 9"></polyline>',
    'chevron-up': '<polyline points="18 15 12 9 6 15"></polyline>',
    'chevron-right': '<polyline points="9 18 15 12 9 6"></polyline>',
    'chevron-left': '<polyline points="15 18 9 12 15 6"></polyline>',
    'file-spreadsheet': '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"></path><path d="M14 2v4a2 2 0 0 0 2 2h4"></path><path d="M8 13h2"></path><path d="M14 13h2"></path><path d="M8 17h2"></path><path d="M14 17h2"></path>',
    'download': '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line>',
    'plus': '<line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line>',
    'plus-circle': '<circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line>',
    'minus': '<line x1="5" y1="12" x2="19" y2="12"></line>',
    'minus-circle': '<circle cx="12" cy="12" r="10"></circle><line x1="8" x2="16" y1="12" y2="12"></line>',
    'arrow-right': '<line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline>',
    'arrow-right-circle': '<circle cx="12" cy="12" r="10"></circle><polyline points="12 16 16 12 12 8"></polyline><line x1="8" x2="16" y1="12" y2="12"></line>',
    'arrow-up-right': '<line x1="7" y1="17" x2="17" y2="7"></line><polyline points="7 7 17 7 17 17"></polyline>',
    'arrow-down-right': '<line x1="7" y1="7" x2="17" y2="17"></line><polyline points="17 7 17 17 7 17"></polyline>',
    'check': '<polyline points="20 6 9 17 4 12"></polyline>',
    'check-circle': '<circle cx="12" cy="12" r="10"></circle><polyline points="9 12 12 15 16 10"></polyline>',
    'check-circle-2': '<circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path>',
    'check-check': '<path d="M18 6 7 17l-5-5"></path><path d="m22 10-7.5 7.5L13 16"></path>',
    'circle': '<circle cx="12" cy="12" r="10"></circle>',
    'calendar': '<rect width="18" height="18" x="3" y="4" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y1="10"></line>',
    'droplet': '<path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z"></path>',
    'droplets': '<path d="M7 16.3c2.2 0 4-1.83 4-4.05 0-1.16-.57-2.26-1.71-3.19S7.29 6.75 7 5.3c-.29 1.45-1.14 2.84-2.29 3.76S3 11.1 3 12.25c0 2.22 1.8 4.05 4 4.05z"></path><path d="M12.56 6.6A10.97 10.97 0 0 0 14 3.02c.5 2.5 2 4.9 4 6.5s3 3.5 3 5.5a6.98 6.98 0 0 1-11.91 4.97"></path>',
    'sparkles': '<path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"></path>',
    'sliders': '<line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line>',
    'receipt': '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"></path><path d="M16 8H8"></path><path d="M16 12H8"></path><path d="M13 16H8"></path>',
    'clock': '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
    'x': '<line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line>',
    'x-circle': '<circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line>',
    'info': '<circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path>',
    'help-circle': '<circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" x2="12.01" y1="17" y2="17"></line>',
    'alert-triangle': '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line>',
    'shield-check': '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="m9 12 2 2 4-4"></path>',
    'shield': '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>',
    'shield-alert': '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><line x1="12" x2="12" y1="8" y2="12"></line><line x1="12" x2="12.01" y1="16" y2="16"></line>',
    'cpu': '<rect width="16" height="16" x="4" y="4" rx="2"></rect><rect width="6" height="6" x="9" y="9" rx="1"></rect><path d="M15 2v2"></path><path d="M15 20v2"></path><path d="M2 15h2"></path><path d="M2 9h2"></path><path d="M20 15h2"></path><path d="M20 9h2"></path><path d="M9 2v2"></path><path d="M9 20v2"></path>',
    'bar-chart-2': '<line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line>',
    'pie-chart': '<path d="M21.21 15.89A10 10 0 1 1 8 2.83"></path><path d="M22 12A10 10 0 0 0 12 2v10z"></path>',
    'activity': '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>',
    'key': '<path d="m21 2-2 2m-1.5 1.5L14 9l-1.5-1.5L11 9l-1.5-1.5L8 9l-2-2a4 4 0 1 0-4 4l9.5 9.5a2.12 2.12 0 0 0 3 0l6.5-6.5a2.12 2.12 0 0 0 0-3L21 2Z"></path><circle cx="5.5" cy="5.5" r="1.5"></circle>',
    'lock': '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path>',
    'mail': '<rect width="20" height="16" x="2" y="4" rx="2"></rect><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>',
    'eye': '<path d="2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle>',
    'eye-off': '<path d="9.88 9.88a3 3 0 1 0 4.24 4.24"></path><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"></path><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"></path><line x1="2" x2="22" y1="2" y2="22"></line>',
    'edit': '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4Z"></path>',
    'trash-2': '<path d="M3 6h18"></path><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path><line x1="10" x2="10" y1="11" y2="17"></line><line x1="14" x2="14" y1="11" y2="17"></line>',
    'wifi': '<path d="M12 20h.01"></path><path d="M2 8.82a15 15 0 0 1 20 0"></path><path d="M5 12.86a10 10 0 0 1 14 0"></path><path d="M8.5 16.43a5 5 0 0 1 7 0"></path>',
    'radio': '<path d="M4.9 19.1C1 15.2 1 8.8 4.9 4.9"></path><path d="M7.8 16.2c-2.3-2.3-2.3-6.1 0-8.5"></path><circle cx="12" cy="12" r="2"></circle><path d="M16.2 7.8c2.3 2.3 2.3 6.1 0 8.5"></path><path d="M19.1 4.9C23 8.8 23 15.1 19.1 19"></path>',
    'display': '<rect width="20" height="14" x="2" y="3" rx="2"></rect><line x1="8" x2="16" y1="21" y2="21"></line><line x1="12" x2="12" y1="17" y2="21"></line>',
    'bot': '<path d="M12 8V4H8"></path><rect width="16" height="12" x="4" y="8" rx="2"></rect><path d="M2 14h2"></path><path d="M20 14h2"></path><path d="M15 13v2"></path><path d="M9 13v2"></path>',
    'power': '<path d="M12 2v10"></path><path d="M18.4 6.6a9 9 0 1 1-12.77.04"></path>',
    'send': '<line x1="22" x2="11" y1="2" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>'
};

const LUCIDE_ALIASES = {
    'speedometer': 'gauge',
    'speedometer2': 'gauge',
    'dashboard': 'gauge',
    'hdd-stack': 'server',
    'hdd': 'server',
    'hdd-network': 'server',
    'hdd-network-fill': 'server',
    'bell-fill': 'bell',
    'bell-ring': 'bell-ring',
    'bell-ring-fill': 'bell-ring',
    'wrench-adjustable': 'wrench',
    'wrench-adjustable-circle': 'wrench',
    'people': 'users',
    'people-fill': 'users',
    'person-badge': 'users',
    'person-badge-fill': 'users',
    'gear': 'settings',
    'gear-fill': 'settings',
    'gear-wide': 'settings',
    'gear-wide-connected': 'settings',
    'cog': 'settings',
    'cogs': 'settings',
    'box-arrow-right': 'log-out',
    'box-arrow-left': 'log-in',
    'sign-out': 'log-out',
    'logout': 'log-out',
    'arrow-clockwise': 'rotate-cw',
    'arrow-counterclockwise': 'rotate-ccw',
    'arrow-repeat': 'refresh-cw',
    'check2-all': 'check-check',
    'check-all': 'check-check',
    'check2-circle': 'check-circle',
    'check-circle-fill': 'check-circle',
    'circle-fill': 'circle',
    'droplet-fill': 'droplet',
    'droplets-fill': 'droplets',
    'stars': 'sparkles',
    'sparkles-fill': 'sparkles',
    'clock-history': 'clock',
    'clock-fill': 'clock',
    'cash-coin': 'dollar-sign',
    'currency-dollar': 'dollar-sign',
    'shield-lock': 'shield-check',
    'shield-lock-fill': 'shield-check',
    'key-fill': 'key',
    'person': 'user',
    'person-fill': 'user',
    'person-circle': 'user',
    'graph-up': 'trending-up',
    'graph-up-arrow': 'trending-up',
    'robot': 'bot',
    'cpu-fill': 'cpu',
    'x-lg': 'x',
    'exclamation-triangle': 'alert-triangle',
    'exclamation-triangle-fill': 'alert-triangle',
    'info-circle': 'info',
    'info-circle-fill': 'info',
    'question-circle': 'help-circle',
    'send-check': 'send',
    'send-check-fill': 'send',
    'sliders2': 'sliders',
    'dash-lg': 'minus',
    'plus-lg': 'plus'
};

function renderLucideElement(el) {
    if (!el || el.tagName.toLowerCase() === 'svg') return;
    const rawName = (el.getAttribute('data-lucide') || '').trim().toLowerCase();
    if (!rawName) return;
    const cleanName = rawName.replace(/^bi[-_ ]+/, '');
    const iconName = LUCIDE_ALIASES[cleanName] || LUCIDE_ALIASES[rawName] || cleanName;
    const pathHtml = LUCIDE_PATHS[iconName];
    if (!pathHtml) return;

    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
    svg.setAttribute('width', el.getAttribute('width') || '18');
    svg.setAttribute('height', el.getAttribute('height') || '18');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', el.getAttribute('stroke-width') || '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('data-lucide', iconName);

    const existingClasses = (el.className || '').trim();
    const lucideClasses = `lucide lucide-${iconName}` + (existingClasses ? ' ' + existingClasses : '');
    svg.setAttribute('class', lucideClasses);

    if (el.getAttribute('style')) {
        svg.setAttribute('style', el.getAttribute('style'));
    }

    svg.innerHTML = pathHtml;
    if (el.parentNode) {
        el.parentNode.replaceChild(svg, el);
    }
}

function initLucideIcons(rootNode) {
    const scope = (rootNode instanceof Element || rootNode instanceof Document) ? rootNode : document;
    if (typeof window.lucide !== 'undefined' && typeof window.lucide.createIcons === 'function' && window.lucide.createIcons !== initLucideIconsInternal) {
        try {
            window.lucide.createIcons({ root: scope });
        } catch (e) {
            // fallback
        }
    }
    const elements = scope.querySelectorAll('[data-lucide]');
    elements.forEach(renderLucideElement);
}

function initLucideIconsInternal(options) {
    initLucideIcons(options && options.root ? options.root : document);
}

// Expose on window.lucide and window.VendoLink
window.lucide = window.lucide || {};
if (typeof window.lucide.createIcons !== 'function') {
    window.lucide.createIcons = initLucideIconsInternal;
}
window.VendoLink = window.VendoLink || {};
window.VendoLink.renderIcons = initLucideIcons;

// Bootstrap lifecycle event listeners for modals, tabs, and collapse
if (typeof document !== 'undefined') {
    document.addEventListener('shown.bs.modal', function(e) {
        initLucideIcons(e.target);
    });
    document.addEventListener('shown.bs.tab', function(e) {
        initLucideIcons(e.target);
    });
    document.addEventListener('shown.bs.collapse', function(e) {
        initLucideIcons(e.target);
    });
}

// ============================================================
// 2. Live Clock
// ============================================================
function initClock() {
    const clockDisplays = document.querySelectorAll('#clockDisplay, #adminClockDisplay, .clock-display');
    if (!clockDisplays.length) return;

    function updateClock() {
        const now = new Date();
        let h = now.getHours();
        const m = String(now.getMinutes()).padStart(2, '0');
        const s = String(now.getSeconds()).padStart(2, '0');
        const ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        const timeStr = `${String(h).padStart(2, '0')}:${m} ${ampm}`;
        clockDisplays.forEach(el => { el.textContent = timeStr; });
    }

    updateClock();
    setInterval(updateClock, 1000);
}

// ============================================================
// 3. Bootstrap Tooltips
// ============================================================
function initTooltips() {
    if (typeof bootstrap === 'undefined') return;
    const tooltipEls = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    tooltipEls.forEach(el => new bootstrap.Tooltip(el, { trigger: 'hover' }));
}

// ============================================================
// 4. Logout & Save Confirmation Modals
// ============================================================
function initLogoutConfirm() {
    // Explicitly handle "Yes, Sign Out" action buttons inside confirmation modals
    document.querySelectorAll('#logoutConfirmActionBtn, #adminLogoutConfirmActionBtn, .logout-action-btn').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const baseUrl = this.getAttribute('data-base-url')
                || this.dataset.logoutUrl
                || this.getAttribute('href')
                || (typeof BASE_URL !== 'undefined' ? `${BASE_URL}/auth/logout.php` : '/vendolink_claude_v1/auth/logout.php');
            const chk = document.getElementById('logoutAllDevicesCheckbox');
            const targetUrl = (this.id === 'logoutConfirmActionBtn' && chk)
                ? (chk.checked ? `${baseUrl.split('?')[0]}?all_devices=1` : baseUrl.split('?')[0])
                : (this.dataset.logoutUrl || baseUrl);
            window.location.href = targetUrl;
        });
    });

    initSaveConfirm();
}

// Prevent browser Back button from displaying cached protected pages after logout
window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
        window.location.reload();
    }
});

function initSaveConfirm() {
    document.querySelectorAll('form[data-confirm-save="true"]').forEach(form => {
        // Skip service-config-card forms because machine-config.js handles their change tracking and confirmation
        if (form.classList.contains('service-config-card')) return;

        form.addEventListener('submit', function (e) {
            if (form.dataset.confirmed === 'true') return;

            e.preventDefault();
            const customMessage = form.dataset.confirmMessage || 'Are you sure you want to save these updated configurations?';
            
            const modalEl = document.getElementById('saveConfirmModal');
            const msgEl = document.getElementById('saveModalMessage');
            const actionBtn = document.getElementById('saveConfirmActionBtn');
            
            if (msgEl) msgEl.textContent = customMessage;
            
            if (modalEl && typeof bootstrap !== 'undefined') {
                const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
                bsModal.show();

                if (actionBtn) {
                    actionBtn.onclick = function () {
                        form.dataset.confirmed = 'true';
                        bsModal.hide();
                        form.submit();
                    };
                }
            } else {
                if (confirm(customMessage)) {
                    form.dataset.confirmed = 'true';
                    form.submit();
                }
            }
        });
    });
}

// ============================================================
// 5. Password Toggle (generic — for any .password-toggle button)
//    This is the SOLE authoritative handler for password toggle buttons.
//    Uses event delegation on document so static inputs, modals,
//    and dynamically rendered password fields are all supported
//    without duplicate listeners or event conflicts.
// ============================================================
function initPasswordToggle() {
    if (window._vendoLinkPasswordToggleInitialized) return;
    window._vendoLinkPasswordToggleInitialized = true;

    // 1. Universal Eyeball Click Delegation
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.password-toggle, .toggle-password-btn');
        if (!btn) return;

        e.preventDefault();
        const wrapper = btn.closest('.input-password-wrapper, .input-group, .position-relative') || btn.parentElement;
        if (!wrapper) return;

        const input = wrapper.querySelector('input[type="password"], input[type="text"]');
        const icon  = btn.querySelector('i');
        if (!input) return;

        if (input.type === 'password') {
            input.type = 'text';
            btn.setAttribute('aria-label', 'Hide password');
            if (icon) {
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            }
        } else {
            input.type = 'password';
            btn.setAttribute('aria-label', 'Show password');
            if (icon) {
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        }
    });

    // 2. Delegated Input Handler for Dynamic Confirm Password & Live Match/Alphanumeric Feedback
    document.addEventListener('input', function (e) {
        const input = e.target;
        if (!input) return;

        // Dynamic reveal of confirm password field in edit modals & live alphanumeric rule check
        if (input.classList.contains('edit-admin-password') || input.dataset.targetConfirm || input.dataset.targetRules) {
            const targetConfirmSelector = input.dataset.targetConfirm;
            const confirmGroup = targetConfirmSelector ? document.querySelector(targetConfirmSelector) : null;
            const val = input.value.trim();
            const rulesEl = input.dataset.targetRules ? document.querySelector(input.dataset.targetRules) : null;

            if (confirmGroup) {
                const confirmInput = confirmGroup.querySelector('input');
                if (val.length > 0) {
                    confirmGroup.classList.remove('d-none');
                    if (confirmInput) confirmInput.required = true;
                } else {
                    confirmGroup.classList.add('d-none');
                    if (confirmInput) {
                        confirmInput.required = false;
                        confirmInput.value = '';
                    }
                    const matchEl = input.dataset.targetMatch ? document.querySelector(input.dataset.targetMatch) : null;
                    if (matchEl) matchEl.innerHTML = '';
                    if (rulesEl) {
                        rulesEl.innerHTML = rulesEl.dataset.defaultText || 'Leave blank unless you wish to change the password.';
                    }
                    return;
                }
            }

            // Alphanumeric and length live rule check
            if (rulesEl && val.length > 0) {
                const isLenOk = val.length >= 8;
                const isAlphaNum = /[A-Za-z]/.test(val) && /[0-9]/.test(val);
                if (isLenOk && isAlphaNum) {
                    rulesEl.innerHTML = '<span class="text-success small fw-medium"><i class="bi bi-check-circle-fill me-1"></i>8+ characters with letters and numbers</span>';
                } else if (!isLenOk) {
                    rulesEl.innerHTML = '<span class="text-danger small fw-medium"><i class="bi bi-x-circle me-1"></i>Must be at least 8 characters long</span>';
                } else {
                    rulesEl.innerHTML = '<span class="text-danger small fw-medium"><i class="bi bi-x-circle me-1"></i>Must contain both letters and numbers</span>';
                }
            } else if (rulesEl && val.length === 0) {
                rulesEl.innerHTML = rulesEl.dataset.defaultText || (confirmGroup ? 'Leave blank unless you wish to change the password.' : 'Must be at least 8 characters with letters and numbers.');
            }
        }

        // Live Match check for confirm password inputs
        if (input.dataset.targetMatch || input.classList.contains('edit-admin-confirm') || input.id === 'addAdminConfirmPassword' || input.id === 'addAdminPassword') {
            let pwVal = '';
            let confirmVal = '';
            let matchEl = null;

            if (input.id === 'addAdminPassword' || input.id === 'addAdminConfirmPassword') {
                const pwInput = document.getElementById('addAdminPassword');
                const confirmInput = document.getElementById('addAdminConfirmPassword');
                matchEl = document.getElementById('addAdminPwMatch');
                const rulesEl = document.getElementById('addAdminPwRules');
                pwVal = pwInput ? pwInput.value : '';
                confirmVal = confirmInput ? confirmInput.value : '';

                if (rulesEl && pwVal.length > 0) {
                    const isLenOk = pwVal.length >= 8;
                    const isAlphaNum = /[A-Za-z]/.test(pwVal) && /[0-9]/.test(pwVal);
                    if (isLenOk && isAlphaNum) {
                        rulesEl.innerHTML = '<span class="text-success small fw-medium"><i class="bi bi-check-circle-fill me-1"></i>8+ characters with letters and numbers</span>';
                    } else if (!isLenOk) {
                        rulesEl.innerHTML = '<span class="text-danger small fw-medium"><i class="bi bi-x-circle me-1"></i>Must be at least 8 characters long</span>';
                    } else {
                        rulesEl.innerHTML = '<span class="text-danger small fw-medium"><i class="bi bi-x-circle me-1"></i>Must contain both letters and numbers</span>';
                    }
                } else if (rulesEl && pwVal.length === 0) {
                    rulesEl.innerHTML = 'Must be at least 8 characters with letters and numbers.';
                }
            } else {
                const modal = input.closest('.modal, form');
                if (modal) {
                    const pwInput = modal.querySelector('.edit-admin-password, input[name="password"], input[name="new_password"]');
                    const confirmInput = modal.querySelector('.edit-admin-confirm, input[name="confirm_password"]');
                    pwVal = pwInput ? pwInput.value : '';
                    confirmVal = confirmInput ? confirmInput.value : '';
                    const matchSelector = (confirmInput && confirmInput.dataset.targetMatch) || (pwInput && pwInput.dataset.targetMatch);
                    if (matchSelector) {
                        matchEl = document.querySelector(matchSelector);
                    }
                }
            }

            if (matchEl) {
                if (confirmVal.length === 0) {
                    matchEl.innerHTML = '';
                } else if (pwVal === confirmVal) {
                    matchEl.innerHTML = '<span class="text-success small fw-medium"><i class="bi bi-check-circle-fill me-1"></i>Passwords match</span>';
                } else {
                    matchEl.innerHTML = '<span class="text-danger small fw-medium"><i class="bi bi-x-circle-fill me-1"></i>Passwords do not match</span>';
                }
            }
        }
    });
}

// ============================================================
// 6. Form Loading State
//    Automatically disables submit buttons and shows a spinner
//    when any form tagged with data-loading="true" is submitted.
// ============================================================
function initFormLoadingState() {
    document.querySelectorAll('form[data-loading]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) {
                return;
            }
            const btn     = form.querySelector('button[type="submit"]');
            const btnText = btn?.querySelector('.btn-text');
            const btnLoad = btn?.querySelector('.btn-loading');

            if (btn) {
                btn.classList.add('is-submitting');
                btn.disabled = true;
            }
            if (btnText) btnText.classList.add('d-none');
            if (btnLoad) btnLoad.classList.remove('d-none');
        });
    });
}

// ============================================================
// 7. Auto-hide Alerts after 6 seconds
// ============================================================
function initAutoHideAlerts() {
    document.querySelectorAll('.alert.alert-dismissible').forEach(function (alert) {
        setTimeout(function () {
            // Use Bootstrap's dismiss method if available
            if (typeof bootstrap !== 'undefined') {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                bsAlert?.close();
            } else {
                alert.style.opacity = '0';
                alert.style.transition = 'opacity 0.5s ease';
                setTimeout(() => alert.remove(), 500);
            }
        }, 6000);
    });
}

// ============================================================
// 8. Toast Notification API
//    Usage from PHP-driven pages (call via inline script):
//
//    VendoLink.toast('Machine #3 went offline', 'danger');
//    VendoLink.toast('Sales target reached!', 'success');
// ============================================================
window.VendoLink = window.VendoLink || {};

window.VendoLink.toast = function (message, type = 'info', duration = 4000) {
    type = type === 'error' ? 'danger' : type;

    const icons = {
        success: 'bi-check-circle-fill',
        danger:  'bi-x-circle-fill',
        warning: 'bi-exclamation-triangle-fill',
        info:    'bi-info-circle-fill',
    };

    const colors = {
        success: '#22c55e',
        danger:  '#ef4444',
        warning: '#f59e0b',
        info:    '#38bdf8',
    };

    // Create container if not exists
    let container = document.getElementById('vl-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'vl-toast-container';
        Object.assign(container.style, {
            position:   'fixed',
            bottom:     '1.5rem',
            right:      '1.5rem',
            zIndex:     '9999',
            display:    'flex',
            flexDirection: 'column',
            gap:        '.5rem',
        });
        document.body.appendChild(container);
    }

    // Build toast element
    const toast = document.createElement('div');
    toast.innerHTML = `
        <i class="bi ${icons[type] || icons.info}" style="color:${colors[type] || colors.info};font-size:1rem;flex-shrink:0"></i>
        <span style="flex:1;font-size:.85rem;color:#f1f5f9">${escapeHtml(message)}</span>
        <button onclick="this.parentElement.remove()" style="background:none;border:none;color:#64748b;cursor:pointer;font-size:.85rem;padding:0;line-height:1">&#x2715;</button>
    `;
    Object.assign(toast.style, {
        display:      'flex',
        alignItems:   'center',
        gap:          '.75rem',
        background:   '#1e293b',
        border:       '1px solid #334155',
        borderLeft:   `4px solid ${colors[type] || colors.info}`,
        borderRadius: '10px',
        padding:      '.75rem 1rem',
        boxShadow:    '0 10px 30px rgba(0,0,0,.4)',
        minWidth:     '260px',
        maxWidth:     '360px',
        opacity:      '0',
        transform:    'translateX(20px)',
        transition:   'opacity .25s ease, transform .25s ease',
    });

    container.appendChild(toast);

    // Animate in
    requestAnimationFrame(() => {
        toast.style.opacity   = '1';
        toast.style.transform = 'translateX(0)';
    });

    // Auto-dismiss
    setTimeout(() => {
        toast.style.opacity   = '0';
        toast.style.transform = 'translateX(20px)';
        setTimeout(() => toast.remove(), 300);
    }, duration);
};

// ============================================================
// 9. Session Timeout Warning (Aligned with 4-hour server session)
//    Shows a warning 5 minutes before absolute timeout.
// ============================================================
(function initSessionTimeout() {
    const SESSION_LIFETIME_MS = (3 * 60 + 55) * 60 * 1000; // warn at 3h 55m

    setTimeout(function () {
        if (window.VendoLink && typeof window.VendoLink.toast === 'function') {
            window.VendoLink.toast(
                'Your session will expire in 5 minutes. Save your work.',
                'warning',
                10000
            );
        }
    }, SESSION_LIFETIME_MS);
})();

// ============================================================
// 10. CSRF Auto-Sync & Session Keepalive Engine
//     Keeps the session alive silently and keeps form tokens
//     synchronized so users never experience a 403 or token mismatch.
// ============================================================
(function initCsrfAndKeepalive() {
    window.VendoLink = window.VendoLink || {};

    function getBaseUrl() {
        if (typeof BASE_URL !== 'undefined') return BASE_URL;
        if (typeof window.BASE_URL !== 'undefined') return window.BASE_URL;
        return window.location.pathname.startsWith('/vendolink_claude_v1') ? '/vendolink_claude_v1' : '';
    }

    // Synchronize all CSRF inputs and headers on page
    window.VendoLink.syncCsrfToken = function (token) {
        if (!token) return;
        window.VendoLink.csrfToken = token;

        // Update all form inputs
        document.querySelectorAll('input[name="csrf_token"]').forEach(function (input) {
            input.value = token;
        });

        // Update meta tags if present
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', token);
    };

    let sessionEndedRedirecting = false;
    window.VendoLink.handleSessionEnded = function () {
        if (sessionEndedRedirecting) return;
        if (/(?:^|\/)auth\//.test(window.location.pathname || '')) return;
        sessionEndedRedirecting = true;
        if (window.__vlLiveSyncTimer) {
            clearInterval(window.__vlLiveSyncTimer);
            window.__vlLiveSyncTimer = null;
        }
        window.location.replace(`${getBaseUrl()}/auth/login.php?reason=signed_out`);
    };

    // Ping keepalive endpoint to extend session & fetch latest token
    window.VendoLink.refreshSessionAndCsrf = async function () {
        try {
            const url = `${getBaseUrl()}/api/csrf_keepalive.php`;
            const res = await fetch(url, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            if (res.status === 401) {
                window.VendoLink.handleSessionEnded();
                return;
            }
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.reason === 'signed_out') {
                window.VendoLink.handleSessionEnded();
                return;
            }
            if (data && data.success && data.csrf_token) {
                window.VendoLink.syncCsrfToken(data.csrf_token);
            }
        } catch (e) {
            // Non-critical background ping; fail silently
        }
    };

    // 1. Initial keepalive after page load
    setTimeout(window.VendoLink.refreshSessionAndCsrf, 5000);

    // 2. Periodic background ping every 4 minutes (prevents inactivity timeout)
    setInterval(window.VendoLink.refreshSessionAndCsrf, 4 * 60 * 1000);

    // 3. Auto-refresh when returning to tab from background or sleep
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            window.VendoLink.refreshSessionAndCsrf();
        }
    });
    window.addEventListener('focus', function () {
        window.VendoLink.refreshSessionAndCsrf();
    });

    // 4. Ensure any form being submitted has the latest valid token
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || !form.querySelector) return;
        const input = form.querySelector('input[name="csrf_token"]');
        if (input && window.VendoLink && window.VendoLink.csrfToken) {
            input.value = window.VendoLink.csrfToken;
        }
    }, true);

    // 5. CSRF fetch helper
    window.VendoLink.fetchWithCSRF = function (url, options = {}) {
        const csrfInput = document.querySelector('input[name="csrf_token"]');
        const csrfToken = (window.VendoLink && window.VendoLink.csrfToken) || (csrfInput ? csrfInput.value : '');

        options.headers = {
            'X-CSRF-Token': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers || {}),
        };

        return fetch(url, options);
    };
})();

// ============================================================
// 11. Progressive Web App (PWA) & Background Service Worker
// ============================================================
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        const swUrl = (typeof window.BASE_URL !== 'undefined') ? `${window.BASE_URL}/sw.js` : (window.location.pathname.startsWith('/vendolink_claude_v1') ? '/vendolink_claude_v1/sw.js' : '/sw.js');
        navigator.serviceWorker.register(swUrl)
            .then(function (reg) {
                console.log('VendoLink Service Worker registered successfully:', reg.scope);
            })
            .catch(function (err) {
                console.warn('VendoLink Service Worker registration failed:', err);
            });
    });
}

/**
 * Trigger a real background system notification via Service Worker (PWA / Lockscreen).
 */
window.VendoLink.sendBackgroundNotification = function (title, body, url = null) {
    if (!url) {
        const baseUrl = (typeof window.BASE_URL !== 'undefined') ? window.BASE_URL : (window.location.pathname.startsWith('/vendolink_claude_v1') ? '/vendolink_claude_v1' : '');
        url = `${baseUrl}/dashboard/alerts.php`;
    }
    if (!('Notification' in window)) {
        alert('This browser does not support desktop/mobile push notifications.');
        return;
    }

    Notification.requestPermission().then(function (permission) {
        if (permission === 'granted') {
            if ('serviceWorker' in navigator && navigator.serviceWorker.controller) {
                navigator.serviceWorker.ready.then(function (reg) {
                    reg.showNotification(title, {
                        body: body,
                        icon: 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" rx="20" fill="%230eac5e"/><polygon points="55,15 25,55 50,55 45,85 75,45 50,45" fill="white"/></svg>',
                        vibrate: [200, 100, 200],
                        data: { url: url }
                    });
                });
            } else {
                new Notification(title, { body: body });
            }
        } else {
            console.warn('Notification permission denied by user.');
        }
    });
};

// ============================================================
// 12. Session Inactivity Auto-Logout Engine (Aligned with 4-Hour Session)
// ============================================================
function initInactivityTimer() {
    // Only activate if user is authenticated (sidebar or topnav present)
    if (!document.getElementById('sidebar') && !document.querySelector('.topnav')) return;

    const INACTIVITY_TIMEOUT = (3 * 60 + 55) * 60 * 1000; // 3 hours 55 minutes (aligned with 4h server timeout)
    const COUNTDOWN_SECONDS  = 60;                        // 60 seconds warning modal countdown
    
    let inactivityTimer = null;
    let countdownInterval = null;
    let secondsRemaining = COUNTDOWN_SECONDS;
    let isWarningShown = false;

    function startInactivityTimer() {
        if (isWarningShown) return;
        clearTimeout(inactivityTimer);
        inactivityTimer = setTimeout(showInactivityWarning, INACTIVITY_TIMEOUT);
    }

    function showInactivityWarning() {
        isWarningShown = true;
        secondsRemaining = COUNTDOWN_SECONDS;

        const modalEl = document.getElementById('inactivityWarningModal');
        const timerCountEl = document.getElementById('inactivityTimerCount');
        
        if (modalEl && typeof bootstrap !== 'undefined') {
            const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
            bsModal.show();
        }

        if (timerCountEl) {
            timerCountEl.textContent = '00:59';
        }

        clearInterval(countdownInterval);
        countdownInterval = setInterval(function () {
            secondsRemaining--;
            if (timerCountEl) {
                const secs = String(secondsRemaining).padStart(2, '0');
                timerCountEl.textContent = `00:${secs}`;
            }

            if (secondsRemaining <= 0) {
                clearInterval(countdownInterval);
                const baseUrl = (typeof BASE_URL !== 'undefined') ? BASE_URL : '/vendolink_claude_v1';
                window.location.href = `${baseUrl}/auth/logout.php?reason=inactivity`;
            }
        }, 1000);
    }

    window.resetInactivityTimer = function () {
        const modalEl = document.getElementById('inactivityWarningModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            const bsModal = bootstrap.Modal.getInstance(modalEl);
            if (bsModal) bsModal.hide();
        }

        clearInterval(countdownInterval);
        isWarningShown = false;
        startInactivityTimer();
    };

    // Listen for user interactions across page
    const activityEvents = ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll'];
    activityEvents.forEach(function (evt) {
        window.addEventListener(evt, function () {
            if (!isWarningShown) {
                startInactivityTimer();
            }
        }, { passive: true });
    });

    startInactivityTimer();
}

// ============================================================
// 13. Global Real-Time Live Sync (Notifications, Coins & Telemetry)
// ============================================================
function initNotificationPoller() {
    const topnav = document.querySelector('.topnav');
    if (!topnav) return;

    const baseUrl = (typeof window.BASE_URL !== 'undefined') ? window.BASE_URL : (typeof BASE_URL !== 'undefined' ? BASE_URL : '');
    const storagePrefix = 'vl_live_' + (baseUrl || 'root') + '_';
    const streamList = document.getElementById('alertStreamList');

    let cursorsInitialized = (sessionStorage.getItem(storagePrefix + 'inited') === '1');
    let lastNotifId = Math.max(
        parseInt(sessionStorage.getItem(storagePrefix + 'notif_id') || '0', 10) || 0,
        streamList && streamList.dataset.lastId ? (parseInt(streamList.dataset.lastId, 10) || 0) : 0
    );
    let lastTxId = parseInt(sessionStorage.getItem(storagePrefix + 'tx_id') || '0', 10) || 0;
    let lastCoinSeq = parseInt(sessionStorage.getItem(storagePrefix + 'coin_seq') || '0', 10) || 0;
    let isSyncing = false;
    let timerId = null;

    function detectScope() {
        const path = (window.location.pathname || '').toLowerCase();
        if (path.endsWith('/dashboard/') || path.endsWith('/dashboard/index.php')) return 'dashboard';
        if (path.endsWith('/dashboard/sales.php')) return 'sales';
        if (path.endsWith('/dashboard/machines.php')) return 'machines';
        if (path.endsWith('/dashboard/maintenance.php')) return 'maintenance';
        if (path.endsWith('/dashboard/alerts.php')) return 'alerts';
        return 'global';
    }

    function saveCursor(key, val) {
        try {
            sessionStorage.setItem(storagePrefix + key, String(val));
        } catch (e) {}
    }

    function setSyncIndicator(syncing, healthy = true) {
        const syncBtn = document.getElementById('topnavLiveSyncBtn');
        const dot = document.getElementById('topnavLiveDot');
        const label = document.getElementById('topnavLiveLabel');
        if (syncBtn) syncBtn.classList.toggle('is-syncing', syncing);
        if (dot) {
            dot.style.background = healthy ? 'var(--vl-online, #22c55e)' : '#f59e0b';
        }
        if (label) {
            label.textContent = syncing ? 'Sync' : (healthy ? 'Live' : 'Retry');
            label.style.color = healthy ? 'var(--vl-online, #22c55e)' : '#f59e0b';
        }
    }

    const baseDocTitle = document.title.replace(/^\(\d+\)\s+/, '');
    let liveSoundPreference = true;

    function isSoundAlertEnabled() { return liveSoundPreference; }

    function playAlertChime(isCritical) {
        if (!isSoundAlertEnabled()) return;
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;
            const notes = isCritical ? [880, 660, 880] : [740, 987];
            notes.forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = isCritical ? 'triangle' : 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.12);
                gain.gain.setValueAtTime(0.001, now + idx * 0.12);
                gain.gain.exponentialRampToValueAtTime(0.12, now + idx * 0.12 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.12 + 0.11);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + idx * 0.12);
                osc.stop(now + idx * 0.12 + 0.12);
            });
            setTimeout(() => { try { ctx.close(); } catch (e) {} }, 600);
        } catch (e) {}
    }

    function updateBellAndDropdown(notif) {
        if (!notif) return;

        const unreadCnt = parseInt(notif.unread_count || 0, 10) || 0;
        document.title = unreadCnt > 0 ? `(${unreadCnt}) ${baseDocTitle}` : baseDocTitle;

        const badge = document.getElementById('topnavNotifBadge');
        if (badge) {
            if (unreadCnt > 0) {
                badge.textContent = unreadCnt;
                badge.classList.remove('d-none');
            } else {
                badge.classList.add('d-none');
            }
        }

        const countLabel = document.getElementById('topnavNotifCount');
        if (countLabel) {
            countLabel.textContent = `${unreadCnt} unread`;
        }

        const notifList = document.getElementById('topnavNotifList');
        if (notifList && Array.isArray(notif.dropdown_items)) {
            let html = '';
            notif.dropdown_items.forEach(item => {
                const itemId = parseInt(item.id || 0, 10) || 0;
                html += `
                    <div class="notif-item ${item.unread ? 'notif-unread' : ''}" data-notif-id="${itemId}" style="cursor:pointer;">
                        <div class="notif-icon notif-icon-${escapeHtml(item.type || 'info')}">
                            <i class="bi ${escapeHtml(item.icon || 'bi-bell')}"></i>
                        </div>
                        <div class="notif-body">
                            <div class="notif-text">${escapeHtml(item.text || '')}</div>
                            <div class="notif-time"><i class="bi bi-clock me-1"></i>${escapeHtml(item.time || '')}</div>
                        </div>
                    </div>`;
            });
            notifList.innerHTML = html;
            notifList.querySelectorAll('.notif-item[data-notif-id]').forEach(el => {
                el.addEventListener('click', function () {
                    const nid = parseInt(this.dataset.notifId || '0', 10);
                    if (nid > 0 && this.classList.contains('notif-unread')) {
                        this.classList.remove('notif-unread');
                        const fd = new URLSearchParams({ action: 'mark_read', id: String(nid) });
                        fetch(`${baseUrl}/api/notifications.php`, {
                            method: 'POST',
                            body: fd,
                            keepalive: true
                        }).then(r => r.json()).then(d => {
                            if (d && d.success) updateBellAndDropdown({ unread_count: d.unread_count, summary: d.summary });
                        }).catch(() => {});
                    }
                });
            });
        }

        if (notif.summary) {
            const headerUnread = document.getElementById('notificationUnreadCount');
            const headerAlerts = document.getElementById('notificationAlertCount');
            const headerEvents = document.getElementById('notificationEventCount');
            if (headerUnread) headerUnread.textContent = notif.summary.unread ?? 0;
            if (headerAlerts) headerAlerts.textContent = notif.summary.alerts ?? notif.summary.critical ?? 0;
            if (headerEvents) headerEvents.textContent = notif.summary.events ?? 0;
            const kpiTotal = document.getElementById('kpiTotalAlerts');
            const kpiCrit  = document.getElementById('kpiCriticalCount');
            const kpiHw    = document.getElementById('kpiHardwareCount');
            if (kpiTotal) kpiTotal.textContent = notif.summary.total;
            if (kpiCrit)  kpiCrit.textContent  = notif.summary.critical;
            if (kpiHw)    kpiHw.textContent    = notif.summary.unread;

            const filterAll    = document.getElementById('filterAllCount');
            const filterUnread = document.getElementById('filterUnreadCount');
            const filterCrit   = document.getElementById('filterCriticalCount');
            const filterHw     = document.getElementById('filterHardwareCount');
            if (filterAll)    filterAll.textContent    = notif.summary.total;
            if (filterUnread && typeof notif.summary.unread === 'number') filterUnread.textContent = notif.summary.unread;
            if (filterCrit)   filterCrit.textContent   = notif.summary.critical;
            if (filterHw)     filterHw.textContent     = notif.summary.hardware;
        }
    }

    function updateSwitcherStatuses(switcher, activeMachine) {
        if (Array.isArray(switcher)) {
            switcher.forEach(m => {
                const st = m.status || 'offline';
                const dotCls = st === 'online' ? 'status-online' : (st === 'stale' ? 'status-warning' : 'status-offline');
                const badgeCls = st === 'online' ? 'bg-success text-success' : (st === 'stale' ? 'bg-warning text-warning' : 'bg-secondary text-secondary');
                const dotEl = document.querySelector(`[data-switcher-dot="${m.id}"]`);
                if (dotEl) dotEl.className = `status-dot ${dotCls}`;
                const badgeEl = document.querySelector(`[data-switcher-badge="${m.id}"]`);
                if (badgeEl) {
                    badgeEl.className = `badge ${badgeCls} bg-opacity-10 border border-opacity-25 rounded-pill px-2 py-0.5`;
                    badgeEl.textContent = st.charAt(0).toUpperCase() + st.slice(1);
                }
            });
        }
        const selectedDot = document.getElementById('topnavSelectedDot');
        if (selectedDot && activeMachine && activeMachine.status) {
            const st = activeMachine.status;
            selectedDot.className = 'status-dot ' + (st === 'online' ? 'status-online' : (st === 'stale' ? 'status-warning' : 'status-offline'));
        }
    }

    function appendAlertsToStream(newItems) {
        const streamContainer = document.getElementById('alertStreamList');
        const emptyState = document.getElementById('alertStreamEmpty');
        if (!streamContainer || !Array.isArray(newItems) || !newItems.length) return;
        if (emptyState) emptyState.remove();
        let todayHeading = document.getElementById('notificationTodayHeading');
        if (!todayHeading) {
            todayHeading = document.createElement('h2'); todayHeading.id = 'notificationTodayHeading';
            todayHeading.className = 'notification-day-label'; todayHeading.dataset.day = new Date().toLocaleDateString('sv-SE'); todayHeading.textContent = 'Today';
            streamContainer.insertBefore(todayHeading, streamContainer.firstChild);
        }
        let cursor = todayHeading.nextElementSibling;
        newItems.forEach(alert => {
            if (document.getElementById(`alert-card-${alert.id}`)) return;
            const card = document.createElement('article');
            card.className = `alert-card-item notification-row is-unread`;
            card.id = `alert-card-${alert.id}`;
            card.dataset.title = String(alert.title || '').toLowerCase();
            card.dataset.message = String(alert.message || '').toLowerCase();
            card.dataset.machineId = String(alert.machine_id || '0');
            card.dataset.date = new Date().toLocaleDateString('sv-SE');
            card.innerHTML = `<div class="notif-icon notif-icon-${escapeHtml(alert.type)}"><i class="bi ${escapeHtml(alert.icon)}" aria-hidden="true"></i></div><div class="flex-grow-1 min-w-0"><div class="d-flex flex-wrap align-items-center justify-content-between gap-2"><h6 class="mb-0 text-light">${escapeHtml(alert.title)} <span class="notification-unread-dot ms-2" aria-label="Unread"></span></h6><div class="d-flex align-items-center gap-2"><button type="button" class="notification-mark-read" aria-label="Mark ${escapeHtml(alert.title)} as read" onclick="markAlertRead(${Number(alert.id)}, this)">Mark read</button><span class="text-muted small">${escapeHtml(alert.formatted_time || 'Just now')}</span></div></div><p class="notification-row-message notification-message">${escapeHtml(alert.message)}</p><span class="notification-machine-name">${escapeHtml(alert.machine_name || 'VendoLink')}${alert.gpio_pin ? ` · GPIO ${escapeHtml(alert.gpio_pin)}` : ''}</span></div>`;
            streamContainer.insertBefore(card, cursor);
            cursor = card.nextElementSibling;
        });
    }

    async function syncNow(isManual = false) {
        if (isSyncing) return;
        if (!isManual && document.visibilityState === 'hidden') return;
        isSyncing = true;
        if (isManual) setSyncIndicator(true, true);

        const isFirstPoll = !cursorsInitialized;
        const scope = detectScope();
        const params = new URLSearchParams({
            scope: scope,
            since_notif_id: String(lastNotifId),
            since_tx_id: String(lastTxId),
            since_coin_seq: String(lastCoinSeq)
        });
        if (isFirstPoll) {
            params.set('init', '1');
        }
        if (scope === 'sales') {
            const q = new URLSearchParams(window.location.search);
            ['period', 'machine', 'service'].forEach(k => {
                if (q.has(k)) params.set(k, q.get(k));
            });
        }

        try {
            const res = await fetch(`${baseUrl}/api/live_sync.php?${params.toString()}`, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            if (res.status === 401) {
                if (timerId) {
                    clearInterval(timerId);
                    timerId = null;
                }
                if (window.VendoLink && typeof window.VendoLink.handleSessionEnded === 'function') {
                    window.VendoLink.handleSessionEnded();
                } else {
                    window.location.replace(`${baseUrl}/auth/login.php?reason=signed_out`);
                }
                return;
            }
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (!data || !data.success) throw new Error('Sync returned unsuccessful payload');
            if (data.events && typeof data.events.sound_enabled === 'boolean') liveSoundPreference = data.events.sound_enabled;

            setSyncIndicator(false, true);

            // 1. Notifications & Header Bell
            if (data.notif) {
                updateBellAndDropdown(data.notif);
                if (Array.isArray(data.notif.new_items) && data.notif.new_items.length > 0) {
                    appendAlertsToStream(data.notif.new_items);
                    const hasCrit = data.notif.new_items.some(a => a.is_critical || a.type === 'danger');
                    const hasTransaction = data.notif.new_items.some(a => ['coin_received','wash_completed'].includes(a.event_key));
                    const soundAllowed = data.events && data.events.sound_enabled && (hasCrit ? data.events.sound_critical : (hasTransaction ? data.events.sound_transaction : data.events.sound_machine));
                    const quietActive = !!(data.events && data.events.quiet_hours_active);
                    if (soundAllowed && (!quietActive || hasCrit)) playAlertChime(hasCrit);
                    if (data.events && data.events.web_notif_enabled && window.VendoLink) {
                        // Surface every recovery notice even when several alerts
                        // arrive in one poll; otherwise the three-item cap can
                        // advance the cursor past a restoration without showing it.
                        const allowedAlerts = data.notif.new_items.filter(alert => {
                            if (quietActive && !alert.is_critical && alert.type !== 'danger') return false;
                            const key = alert.event_key || 'activity';
                            const prefs = data.notif.event_preferences || {};
                            return key === 'water_low' ? (prefs.water_low !== false || prefs.float_sensor_activated !== false) : prefs[key] !== false;
                        });
                        const recoveries = allowedAlerts.filter(alert => alert.type === 'success');
                        const otherAlerts = allowedAlerts.filter(alert => alert.type !== 'success').slice(0, 3);
                        [...recoveries, ...otherAlerts].forEach(alert => {
                            if (typeof window.VendoLink.toast === 'function') {
                                const toastType = ['danger','success','warning','info'].includes(alert.type) ? alert.type : 'info';
                                window.VendoLink.toast(`${alert.title}: ${alert.message}`, toastType, 6000);
                            }
                            if (typeof window.VendoLink.sendBackgroundNotification === 'function') {
                                window.VendoLink.sendBackgroundNotification(alert.title, alert.message, alert.action_link || `${baseUrl}/dashboard/alerts.php`);
                            }
                        });
                    }
                }
                if (typeof data.notif.latest_id === 'number' && data.notif.latest_id >= lastNotifId) {
                    lastNotifId = data.notif.latest_id;
                    saveCursor('notif_id', lastNotifId);
                }
            }

            // 2. Coin Insertion & Transaction Toasts
            if (data.events) {

                if (typeof data.events.latest_tx_id === 'number' && data.events.latest_tx_id >= lastTxId) {
                    lastTxId = data.events.latest_tx_id;
                    saveCursor('tx_id', lastTxId);
                }
                if (typeof data.events.latest_coin_seq === 'number' && data.events.latest_coin_seq >= lastCoinSeq) {
                    lastCoinSeq = data.events.latest_coin_seq;
                    saveCursor('coin_seq', lastCoinSeq);
                }
            }
            if (isFirstPoll) {
                cursorsInitialized = true;
                saveCursor('inited', '1');
                if (data.notif && data.notif.unread_count > 0 && Array.isArray(data.notif.dropdown_items) && data.events && data.events.web_notif_enabled) {
                    const unreadCrit = data.notif.dropdown_items.find(it => it.unread && (it.type === 'danger' || it.type === 'warning'));
                    if (unreadCrit && window.VendoLink && typeof window.VendoLink.toast === 'function') {
                        window.VendoLink.toast(`${unreadCrit.text} (${data.notif.unread_count} unread)`, unreadCrit.type === 'danger' ? 'danger' : 'warning', 6000);
                        playAlertChime(unreadCrit.type === 'danger');
                    }
                }
            }

            // 3. Machine Switcher & Active Unit Header
            updateSwitcherStatuses(data.switcher, data.active_machine);

            // 4. Notify Current Page Subscribers
            document.dispatchEvent(new CustomEvent('vendolink:live-sync', { detail: data }));

            if (isManual && window.VendoLink && typeof window.VendoLink.toast === 'function') {
                window.VendoLink.toast('Live data synchronized.', 'success', 2000);
            }
        } catch (err) {
            setSyncIndicator(false, false);
            console.debug('[VendoLink] LiveSync retry notice:', err);
        } finally {
            isSyncing = false;
        }
    }

    function scheduleLoop() {
        if (timerId) clearInterval(timerId);
        timerId = setInterval(function () {
            syncNow(false);
        }, 1500);
        window.__vlLiveSyncTimer = timerId;
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            syncNow(false);
        }
    });
    window.addEventListener('focus', function () {
        syncNow(false);
    });

    window.VendoLink = window.VendoLink || {};
    window.VendoLink.LiveSync = {
        syncNow: function () { return syncNow(true); },
        getScope: detectScope,
        updateBellAndDropdown: updateBellAndDropdown,
        playAlertChime: playAlertChime
    };

    // Initial baseline sync right after page boot + background loop
    setTimeout(function () { syncNow(false); }, 600);
    scheduleLoop();
}

// ============================================================
// Helpers & Theme Switcher
// ============================================================
function initThemeToggle() {
    const isAuthRoute = /(?:^|\/)auth\//.test(window.location.pathname || '');

    function getTheme() {
        return document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
    }

    function syncThemeControls(theme) {
        document.querySelectorAll('#vlThemeToggleBtn').forEach(function (btn) {
            const icon = btn.querySelector('i');
            const label = (theme === 'light') ? 'Switch to Dark Mode' : 'Switch to Light Mode';
            btn.setAttribute('title', label);
            btn.setAttribute('aria-label', label);
            btn.setAttribute('aria-pressed', theme === 'light' ? 'true' : 'false');
            if (icon) {
                icon.className = (theme === 'light') ? 'bi bi-moon-stars' : 'bi bi-sun';
            }
        });

        document.querySelectorAll('input[data-theme-choice]').forEach(function (input) {
            input.checked = (input.value === theme);
            const card = input.closest('[data-theme-card]');
            if (card) {
                card.classList.toggle('is-selected', input.value === theme);
            }
        });

        const statusBadge = document.getElementById('settingsThemeBadge');
        if (statusBadge) {
            statusBadge.textContent = theme === 'light' ? 'Light Mode' : 'Dark Mode';
        }
    }

    function applyTheme(next, persist) {
        const theme = isAuthRoute ? 'dark' : ((next === 'light') ? 'light' : 'dark');
        document.documentElement.setAttribute('data-theme', theme);
        document.documentElement.style.colorScheme = theme;
        if (persist && !isAuthRoute) {
            try { localStorage.setItem('vl_theme', theme); } catch (e) {}
        }
        syncThemeControls(theme);
        document.dispatchEvent(new CustomEvent('vl:themechange', { detail: { theme: theme } }));
    }

    window.VendoLink = window.VendoLink || {};
    window.VendoLink.getTheme = getTheme;
    window.VendoLink.setTheme = function (next) {
        applyTheme(next, true);
    };

    document.querySelectorAll('#vlThemeToggleBtn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            applyTheme(getTheme() === 'light' ? 'dark' : 'light', true);
        });
    });

    document.querySelectorAll('input[data-theme-choice]').forEach(function (input) {
        input.addEventListener('change', function () {
            if (!input.checked) return;
            applyTheme(input.value, true);
        });
    });

    applyTheme(getTheme(), false);
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

// ============================================================
// Cross-Page URL-Synced Bootstrap Tabs
// ============================================================
function initUrlTabSync() {
    const tabLists = document.querySelectorAll('[data-url-tab-param]');
    if (!tabLists.length) return;

    function syncUrlParam(paramName, tabKey, clearHashKeys) {
        if (!paramName || !tabKey || !window.history || !window.history.replaceState) return;
        try {
            const url = new URL(window.location.href);
            url.searchParams.set(paramName, tabKey);
            if (url.hash && Array.isArray(clearHashKeys)) {
                const hashVal = url.hash.replace(/^#/, '').toLowerCase();
                if (clearHashKeys.indexOf(hashVal) !== -1) {
                    url.hash = '';
                }
            }
            window.history.replaceState(null, '', url.pathname + url.search + url.hash);
        } catch (e) {}
    }

    tabLists.forEach(function (listEl) {
        const paramName = listEl.getAttribute('data-url-tab-param') || 'tab';
        const triggers = Array.prototype.slice.call(listEl.querySelectorAll('[data-tab-key]'));
        if (!triggers.length) return;

        const clearHashKeys = [];
        triggers.forEach(function (btn) {
            const k = (btn.getAttribute('data-tab-key') || '').toLowerCase();
            if (k) clearHashKeys.push(k);
            const tgt = (btn.getAttribute('data-bs-target') || '').replace(/^#/, '').toLowerCase();
            if (tgt) clearHashKeys.push(tgt);
            btn.addEventListener('shown.bs.tab', function () {
                const activeKey = btn.getAttribute('data-tab-key');
                if (activeKey) {
                    syncUrlParam(paramName, activeKey, clearHashKeys.concat(['all']));
                }
            });
        });

        // Respect explicit deep-link hashes (e.g. #provisioning) when no URL param overrides
        try {
            const url = new URL(window.location.href);
            const hashVal = (window.location.hash || '').replace(/^#/, '').toLowerCase();
            if (hashVal && !url.searchParams.has(paramName)) {
                const match = triggers.find(function (btn) {
                    const k = (btn.getAttribute('data-tab-key') || '').toLowerCase();
                    const tgt = (btn.getAttribute('data-bs-target') || '').replace(/^#/, '').toLowerCase();
                    return hashVal === k || hashVal === tgt || (hashVal === 'all' && k === 'machines');
                });
                if (match && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
                    bootstrap.Tab.getOrCreateInstance(match).show();
                    const activeKey = match.getAttribute('data-tab-key');
                    if (activeKey) syncUrlParam(paramName, activeKey, clearHashKeys.concat(['all']));
                }
            }
        } catch (e) {}
    });
}

// ============================================================
// Fast Site Entry Loader (Current Logo -> VL -> VendoLink)
// ============================================================
function initEntryLoader() {
    const root = document.documentElement;

    if (root.getAttribute('data-vl-loading') !== '1') {
        try {
            if (!/(?:^|\/)auth\//.test(window.location.pathname || '')) {
                sessionStorage.removeItem('vl_entry_pending');
            }
            sessionStorage.setItem('vl_site_entered', '1');
        } catch (e) {}
        return;
    }

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const clearLoading = function () {
        root.removeAttribute('data-vl-loading');
        try {
            sessionStorage.setItem('vl_site_entered', '1');
            sessionStorage.removeItem('vl_entry_pending');
        } catch (e) {}
    };

    if (reduceMotion) {
        clearLoading();
        return;
    }

    let loader = document.getElementById('vlEntryLoader');
    if (!loader && document.body) {
        loader = document.createElement('div');
        loader.id = 'vlEntryLoader';
        loader.className = 'vl-entry-loader';
        loader.setAttribute('role', 'status');
        loader.setAttribute('aria-live', 'polite');
        loader.setAttribute('aria-label', 'Loading VendoLink');
        loader.innerHTML = ''
            + '<div class="vl-morph-center">'
            + '  <div class="vl-entry-logo" aria-hidden="true">'
            + '    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">'
            + '      <rect width="512" height="512" rx="116" fill="#050e28"/>'
            + '      <path d="M74 148 C70 139 75 134 85 134 L132 134 C140 134 145 138 148 145 L188 238 L244 145 C248 138 254 134 262 134 L306 134 C315 134 319 140 314 149 L222 296 C217 304 210 308 200 308 L166 308 C156 308 150 304 145 295 Z" fill="#FFFFFF"/>'
            + '      <path d="M336 144 C339 137 345 134 353 134 L398 134 C406 134 411 140 407 148 L360 250 L438 250 C447 250 452 256 448 265 L433 297 C429 304 423 308 414 308 L264 308 C254 308 250 301 255 292 Z" fill="#0AB8FF"/>'
            + '      <path d="M48 380 C102 322 184 314 266 346 C334 373 398 368 460 330 C414 388 334 402 256 372 C178 342 106 346 48 380 Z" fill="#0AB8FF"/>'
            + '      <path d="M72 396 C122 362 174 364 226 386 C246 395 266 402 282 406 C246 416 212 408 176 394 C138 379 102 380 72 396 Z" fill="#FFFFFF"/>'
            + '    </svg>'
            + '  </div>'
            + '  <div class="vl-morph-wordmark" aria-hidden="true">'
            + '    <span class="vl-morph-lead-v">V</span><span class="vl-morph-expand vl-morph-lead-v"><span>endo</span></span><span class="vl-morph-lead-l">L</span><span class="vl-morph-expand vl-morph-lead-l"><span>ink</span></span>'
            + '  </div>'
            + '</div>';
        document.body.appendChild(loader);
    }

    if (!loader) {
        clearLoading();
        return;
    }

    try {
        sessionStorage.setItem('vl_site_entered', '1');
        sessionStorage.removeItem('vl_entry_pending');
    } catch (e) {}

    const startedAt = typeof window.__vlLoaderStart === 'number' ? window.__vlLoaderStart : Date.now();
    const elapsed = Math.max(0, Date.now() - startedAt);
    const vlDelay   = Math.max(120, 450 - elapsed);
    const fullDelay = Math.max(240, 680 - elapsed);
    const exitDelay = Math.max(480, 1350 - elapsed);

    let finished = false;
    const finishLoader = function () {
        if (finished) return;
        finished = true;
        root.removeAttribute('data-vl-loading');
        loader.classList.add('is-hidden');
        let cleaned = false;
        const cleanup = function () {
            if (cleaned) return;
            cleaned = true;
            if (loader && loader.parentNode) loader.parentNode.removeChild(loader);
            document.dispatchEvent(new CustomEvent('vl:entryready'));
        };
        loader.addEventListener('transitionend', cleanup, { once: true });
        window.setTimeout(cleanup, 460);
    };

    window.requestAnimationFrame(function () {
        loader.classList.add('is-logo-in');
    });
    window.setTimeout(function () {
        loader.classList.add('is-text-vl');
    }, vlDelay);
    window.setTimeout(function () {
        loader.classList.add('is-text-full');
    }, fullDelay);

    let minDone = false;
    let loadDone = (document.readyState === 'complete');
    const tryFinish = function () {
        if (minDone && loadDone) finishLoader();
    };

    window.setTimeout(function () {
        minDone = true;
        tryFinish();
    }, exitDelay);

    if (!loadDone) {
        window.addEventListener('load', function () {
            loadDone = true;
            tryFinish();
        }, { once: true });
    }

    // Hard failsafe cap so slow third-party resources never trap entry
    window.setTimeout(finishLoader, Math.max(900, 2200 - elapsed));
}

// ============================================================
// YouTube-Style Panel Skeleton & Slow Wi-Fi Entry / Nav Shell
// ============================================================
function initSkeletonLoader() {
    const root = document.documentElement;
    const isAuthRoute = /(?:^|\/)auth\//.test(window.location.pathname || '');

    // If redirected back to login/auth with an error alert, clear any pending entry/skeleton flags
    if (isAuthRoute && document.querySelector('.alert-danger')) {
        try {
            sessionStorage.removeItem('vl_entry_pending');
            sessionStorage.removeItem('vl_skeleton_pending');
            sessionStorage.removeItem('vl_pull_refreshing');
        } catch (e) {}
    }

    let statusEl = document.getElementById('vlSkeletonStatus');
    if (!statusEl && document.body) {
        statusEl = document.createElement('p');
        statusEl.id = 'vlSkeletonStatus';
        statusEl.className = 'vl-visually-hidden-status';
        statusEl.setAttribute('role', 'status');
        document.body.appendChild(statusEl);
    }

    let lastStatusMessage = '';
    let statusTimer = null;
    function announceStatus(message) {
        if (!statusEl) return;
        window.clearTimeout(statusTimer);
        if (!message) {
            statusEl.textContent = '';
            return;
        }
        statusTimer = window.setTimeout(function () {
            let text = message;
            if (text === lastStatusMessage) {
                text += '\u00A0';
            }
            lastStatusMessage = text;
            statusEl.textContent = text;
        }, 90);
    }

    function getMainHost() {
        return document.querySelector('main.page-content, main.content-wrapper');
    }

    function setPageSkeleton(busy, message) {
        const host = getMainHost();
        if (!host) return;
        if (busy) {
            host.setAttribute('aria-busy', 'true');
            host.inert = true;
            root.setAttribute('data-vl-skeleton', '1');
            announceStatus(message || 'Loading dashboard panels');
        } else {
            host.removeAttribute('aria-busy');
            host.inert = false;
            root.removeAttribute('data-vl-skeleton');
            root.removeAttribute('data-vl-skeleton-min');
            announceStatus('');
        }
    }

    window.VendoLink = window.VendoLink || {};
    window.VendoLink.showSkeleton = function (message) {
        setPageSkeleton(true, message || 'Refreshing panels');
    };
    window.VendoLink.hideSkeleton = function () {
        setPageSkeleton(false);
    };

    // Initial / Slow Load / Account Entry / Pull-Refresh Skeleton Lifecycle
    if (root.getAttribute('data-vl-skeleton') === '1') {
        try {
            sessionStorage.removeItem('vl_skeleton_pending');
            sessionStorage.removeItem('vl_pull_refreshing');
        } catch (e) {}

        const minBeat = Number(root.getAttribute('data-vl-skeleton-min') || 0) || 0;
        const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const effectiveMinBeat = reduceMotion ? 0 : minBeat;

        setPageSkeleton(true, 'Loading content');

        let revealClockStart = (root.getAttribute('data-vl-loading') === '1')
            ? null
            : (typeof window.__vlSkeletonStart === 'number' ? window.__vlSkeletonStart : Date.now());
        let loadDone = (document.readyState === 'complete');
        let fontsDone = !(document.fonts && document.fonts.ready);
        let settled = false;

        if (!fontsDone) {
            Promise.race([
                document.fonts.ready,
                new Promise(function (resolve) { window.setTimeout(resolve, 1400); })
            ]).then(function () {
                fontsDone = true;
                maybeFinishSkeleton();
            });
        }

        function maybeFinishSkeleton() {
            if (settled || !loadDone || !fontsDone) return;
            if (root.getAttribute('data-vl-loading') === '1' && revealClockStart === null) return;
            const clockBase = revealClockStart !== null ? revealClockStart : Date.now();
            const remaining = Math.max(0, effectiveMinBeat - (Date.now() - clockBase));
            if (remaining > 0) {
                window.setTimeout(completeSkeleton, remaining);
            } else {
                completeSkeleton();
            }
        }

        function completeSkeleton() {
            if (settled) return;
            settled = true;
            setPageSkeleton(false);
        }

        if (!loadDone) {
            window.addEventListener('load', function () {
                loadDone = true;
                maybeFinishSkeleton();
            }, { once: true });
        }

        if (revealClockStart === null) {
            document.addEventListener('vl:entryready', function () {
                revealClockStart = Date.now();
                maybeFinishSkeleton();
            }, { once: true });
        }

        maybeFinishSkeleton();

        // Failsafe: never allow skeleton lock beyond 3.3 seconds
        window.setTimeout(completeSkeleton, 3300);
    }

    // Slow Wi-Fi Account Login & Internal Navigation Shell Preview
    let slowNavTimer = null;
    function hideNavShell() {
        window.clearTimeout(slowNavTimer);
        slowNavTimer = null;
        const existing = document.getElementById('vlNavSkeleton');
        if (existing && existing.parentNode) {
            existing.parentNode.removeChild(existing);
        }
    }

    function showNavShell(mode) {
        if (!document.body) return;
        let overlay = document.getElementById('vlNavSkeleton');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'vlNavSkeleton';
            overlay.className = 'vl-nav-skeleton';
            overlay.setAttribute('data-mode', mode === 'auth' ? 'auth' : 'content');
            overlay.setAttribute('aria-hidden', 'true');
            overlay.innerHTML = ''
                + '<div class="vl-nav-skel-sidebar">'
                + '  <div class="vl-nav-skel-bar" style="height:36px;width:72%;border-radius:8px;margin-bottom:8px;"></div>'
                + '  <div class="vl-nav-skel-bar" style="height:14px;width:45%;opacity:0.65;"></div>'
                + '  <div class="vl-nav-skel-bar" style="height:34px;width:100%;border-radius:8px;"></div>'
                + '  <div class="vl-nav-skel-bar" style="height:34px;width:88%;border-radius:8px;"></div>'
                + '  <div class="vl-nav-skel-bar" style="height:34px;width:92%;border-radius:8px;"></div>'
                + '  <div class="vl-nav-skel-bar" style="height:34px;width:80%;border-radius:8px;"></div>'
                + '</div>'
                + '<div class="vl-nav-skel-main">'
                + '  <div class="vl-nav-skel-topbar">'
                + '    <div class="vl-nav-skel-bar" style="height:28px;width:140px;border-radius:8px;"></div>'
                + '    <div style="display:flex;gap:8px;align-items:center;">'
                + '      <div class="vl-nav-skel-bar" style="height:32px;width:32px;border-radius:8px;"></div>'
                + '      <div class="vl-nav-skel-bar" style="height:32px;width:96px;border-radius:8px;"></div>'
                + '    </div>'
                + '  </div>'
                + '  <div class="vl-nav-skel-body">'
                + '    <div style="display:flex;flex-direction:column;gap:8px;">'
                + '      <div class="vl-nav-skel-bar" style="height:24px;width:210px;max-width:65%;"></div>'
                + '      <div class="vl-nav-skel-bar" style="height:14px;width:310px;max-width:85%;"></div>'
                + '    </div>'
                + '    <div class="vl-nav-skel-kpis">'
                + '      <div class="vl-nav-skel-card"><div class="vl-nav-skel-bar" style="height:12px;width:62%;"></div><div class="vl-nav-skel-bar" style="height:24px;width:78%;"></div><div class="vl-nav-skel-bar" style="height:11px;width:48%;"></div></div>'
                + '      <div class="vl-nav-skel-card"><div class="vl-nav-skel-bar" style="height:12px;width:58%;"></div><div class="vl-nav-skel-bar" style="height:24px;width:52%;"></div><div class="vl-nav-skel-bar" style="height:11px;width:70%;"></div></div>'
                + '      <div class="vl-nav-skel-card"><div class="vl-nav-skel-bar" style="height:12px;width:52%;"></div><div class="vl-nav-skel-bar" style="height:24px;width:68%;"></div><div class="vl-nav-skel-bar" style="height:11px;width:45%;"></div></div>'
                + '      <div class="vl-nav-skel-card"><div class="vl-nav-skel-bar" style="height:12px;width:56%;"></div><div class="vl-nav-skel-bar" style="height:24px;width:60%;"></div><div class="vl-nav-skel-bar" style="height:11px;width:54%;"></div></div>'
                + '    </div>'
                + '    <div class="vl-nav-skel-panels">'
                + '      <div class="vl-nav-skel-card"><div class="vl-nav-skel-bar" style="height:16px;width:180px;max-width:60%;"></div><div class="vl-nav-skel-bar" style="height:180px;width:100%;border-radius:10px;"></div></div>'
                + '      <div class="vl-nav-skel-card"><div class="vl-nav-skel-bar" style="height:16px;width:130px;max-width:60%;"></div><div class="vl-nav-skel-bar" style="height:36px;width:100%;border-radius:8px;"></div><div class="vl-nav-skel-bar" style="height:36px;width:100%;border-radius:8px;"></div><div class="vl-nav-skel-bar" style="height:36px;width:100%;border-radius:8px;"></div></div>'
                + '    </div>'
                + '  </div>'
                + '</div>';
            document.body.appendChild(overlay);
        }
        window.requestAnimationFrame(function () {
            overlay.classList.add('is-visible');
        });
    }

    function scheduleNavShell(mode, delayMs) {
        window.clearTimeout(slowNavTimer);
        slowNavTimer = window.setTimeout(function () {
            showNavShell(mode);
            announceStatus('Loading account panels');
        }, typeof delayMs === 'number' ? delayMs : 140);
    }

    // Account login form slow-network handoff
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            const idEl = document.getElementById('identifier');
            const pwEl = document.getElementById('password');
            if (idEl && pwEl && (!idEl.value.trim() || !pwEl.value)) {
                return;
            }
            try {
                sessionStorage.setItem('vl_skeleton_pending', '1');
            } catch (err) {}
            scheduleNavShell('auth', 140);
        });
    }

    // 1-Click Local Dev login handoff
    document.querySelectorAll('a[href*="auth/dev_login.php"]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            try {
                sessionStorage.setItem('vl_skeleton_pending', '1');
            } catch (err) {}
            scheduleNavShell('auth', 140);
        });
    });

    // Internal dashboard/admin navigation links slow-Wi-Fi panel skeleton
    if (document.body && document.body.classList.contains('dashboard-body')) {
        document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            const link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
            if (!link) return;
            const href = link.getAttribute('href') || '';
            if (!href || href.startsWith('#') || link.hasAttribute('download')) return;
            if (link.target && link.target !== '_self') return;
            if (link.hasAttribute('data-bs-toggle') || link.classList.contains('vl-no-nav-skeleton')) return;
            if (href.indexOf('auth/logout.php') !== -1 || href.indexOf('javascript:') === 0) return;

            let targetUrl;
            try {
                targetUrl = new URL(link.href, window.location.href);
            } catch (err) {
                return;
            }
            if (targetUrl.origin !== window.location.origin) return;
            if (targetUrl.pathname === window.location.pathname && targetUrl.search === window.location.search && targetUrl.hash) {
                return;
            }

            try { sessionStorage.setItem('vl_skeleton_pending', '1'); } catch (err) {}
            scheduleNavShell('content', 140);
        });
    }

    // Ensure overlays clear cleanly on bfcache back/forward or unload abort
    window.addEventListener('pageshow', hideNavShell);
    window.addEventListener('pagehide', function () {
        window.clearTimeout(slowNavTimer);
    });
}

// ============================================================
// Minimal Surface-Tension Water-Drop Pull-to-Refresh
// ============================================================
function initPullToRefresh() {
    if (!document.body || !document.body.classList.contains('dashboard-body')) return;

    const mainContent = document.getElementById('mainContent');
    const mainEl = document.querySelector('main.page-content, main.content-wrapper');
    if (!mainContent || !mainEl) return;

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const maxPull = 62;
    const threshold = 42;

    const wrap = document.createElement('div');
    wrap.id = 'vlPullRefresh';
    wrap.className = 'vl-pull-refresh';
    wrap.setAttribute('aria-hidden', 'true');
    wrap.innerHTML = ''
        + '<svg class="vl-pull-svg-wrap" viewBox="0 0 120 74" preserveAspectRatio="xMidYMid meet">'
        + '  <defs>'
        + '    <linearGradient id="vlLiveWaterGrad" x1="0" y1="0" x2="0" y2="1">'
        + '      <stop id="vlPullStop1" offset="0%" stop-color="#2F81F7"/>'
        + '      <stop id="vlPullStop2" offset="60%" stop-color="#58A6FF"/>'
        + '      <stop id="vlPullStop3" offset="100%" stop-color="#79C0FF"/>'
        + '    </linearGradient>'
        + '  </defs>'
        + '  <path id="vlWaterMenuBody" d="" fill="url(#vlLiveWaterGrad)" opacity="0.92"></path>'
        + '  <path id="vlWaterGlint" d="" fill="none" stroke="rgba(255,255,255,0.65)" stroke-width="1.15" stroke-linecap="round" opacity="0"></path>'
        + '  <path id="vlFreeDropPath" d="" fill="url(#vlLiveWaterGrad)" opacity="0"></path>'
        + '</svg>'
        + '<div class="vl-pull-ripple">'
        + '  <span class="vl-pull-ripple-ring"></span>'
        + '  <span class="vl-pull-ripple-dot"></span>'
        + '</div>';
    mainContent.insertBefore(wrap, mainEl);

    const stop1 = document.getElementById('vlPullStop1');
    const stop2 = document.getElementById('vlPullStop2');
    const stop3 = document.getElementById('vlPullStop3');
    const waterBody = document.getElementById('vlWaterMenuBody');
    const waterGlint = document.getElementById('vlWaterGlint');
    const freeDrop = document.getElementById('vlFreeDropPath');

    function syncWaterColors() {
        const isLight = document.documentElement.getAttribute('data-theme') === 'light';
        if (stop1 && stop2 && stop3) {
            stop1.setAttribute('stop-color', isLight ? '#334155' : '#2F81F7');
            stop2.setAttribute('stop-color', isLight ? '#0969DA' : '#58A6FF');
            stop3.setAttribute('stop-color', isLight ? '#38BDF8' : '#79C0FF');
        }
    }
    syncWaterColors();
    document.addEventListener('vl:themechange', syncWaterColors);

    function buildHangingDropPath(pullPx) {
        const cx = 60;
        const u = Math.max(0, Math.min(pullPx / threshold, 1.35));
        const spread = 34 - 11 * Math.min(1, u);
        const dropY = 5 + pullPx * 0.72;
        const neckY = dropY * 0.45;
        const neckHalf = Math.max(1.05, 11.5 * Math.pow(1 - Math.min(u, 0.99) * 0.90, 2.2));
        const bellyRx = 5.0 + 1.8 * Math.min(1, u) - 0.6 * Math.max(0, u - 0.9);
        const bellyRyDown = 4.6 + 2.6 * Math.min(1, u);

        const d = [
            'M ' + (cx - spread).toFixed(1) + ' 0',
            'C ' + (cx - spread * 0.46).toFixed(1) + ' 0, ' + (cx - neckHalf * 1.45).toFixed(1) + ' ' + (neckY * 0.36).toFixed(1) + ', ' + (cx - neckHalf).toFixed(1) + ' ' + neckY.toFixed(1),
            'C ' + (cx - neckHalf * 0.7).toFixed(1) + ' ' + (neckY + (dropY - neckY) * 0.46).toFixed(1) + ', ' + (cx - bellyRx).toFixed(1) + ' ' + (dropY - bellyRyDown * 0.3).toFixed(1) + ', ' + (cx - bellyRx).toFixed(1) + ' ' + dropY.toFixed(1),
            'C ' + (cx - bellyRx).toFixed(1) + ' ' + (dropY + bellyRyDown * 0.65).toFixed(1) + ', ' + (cx - bellyRx * 0.52).toFixed(1) + ' ' + (dropY + bellyRyDown).toFixed(1) + ', ' + cx + ' ' + (dropY + bellyRyDown).toFixed(1),
            'C ' + (cx + bellyRx * 0.52).toFixed(1) + ' ' + (dropY + bellyRyDown).toFixed(1) + ', ' + (cx + bellyRx).toFixed(1) + ' ' + (dropY + bellyRyDown * 0.65).toFixed(1) + ', ' + (cx + bellyRx).toFixed(1) + ' ' + dropY.toFixed(1),
            'C ' + (cx + bellyRx).toFixed(1) + ' ' + (dropY - bellyRyDown * 0.3).toFixed(1) + ', ' + (cx + neckHalf * 0.7).toFixed(1) + ' ' + (neckY + (dropY - neckY) * 0.46).toFixed(1) + ', ' + (cx + neckHalf).toFixed(1) + ' ' + neckY.toFixed(1),
            'C ' + (cx + neckHalf * 1.45).toFixed(1) + ' ' + (neckY * 0.36).toFixed(1) + ', ' + (cx + spread * 0.46).toFixed(1) + ' 0, ' + (cx + spread).toFixed(1) + ' 0',
            'Z'
        ].join(' ');

        const glint = 'M ' + (cx - bellyRx * 0.58).toFixed(1) + ' ' + (dropY - bellyRyDown * 0.05).toFixed(1)
            + ' Q ' + (cx - bellyRx * 0.65).toFixed(1) + ' ' + (dropY + bellyRyDown * 0.44).toFixed(1)
            + ', ' + (cx - bellyRx * 0.22).toFixed(1) + ' ' + (dropY + bellyRyDown * 0.6).toFixed(1);

        return { d: d, glint: glint, dropY: dropY, u: u };
    }

    function buildRecoilPath(depth, spread) {
        const cx = 60;
        return 'M ' + (cx - spread).toFixed(1) + ' 0 C ' + (cx - spread * 0.44).toFixed(1) + ' 0, ' + (cx - 7.5).toFixed(1) + ' ' + depth.toFixed(1) + ', ' + cx + ' ' + depth.toFixed(1) + ' C ' + (cx + 7.5).toFixed(1) + ' ' + depth.toFixed(1) + ', ' + (cx + spread * 0.44).toFixed(1) + ' 0, ' + (cx + spread).toFixed(1) + ' 0 Z';
    }

    function buildFreeTeardrop(y, stretch) {
        const cx = 60;
        const rx = 4.5 - stretch * 0.8;
        const ryTop = 4.8 + stretch * 2.8;
        const ryBot = 4.6;
        return [
            'M ' + cx + ' ' + (y - ryTop).toFixed(1),
            'C ' + (cx + rx * 0.65).toFixed(1) + ' ' + (y - ryTop * 0.42).toFixed(1) + ', ' + (cx + rx).toFixed(1) + ' ' + (y - 0.6).toFixed(1) + ', ' + (cx + rx).toFixed(1) + ' ' + (y + 0.6).toFixed(1),
            'C ' + (cx + rx).toFixed(1) + ' ' + (y + ryBot * 0.68).toFixed(1) + ', ' + (cx + rx * 0.55).toFixed(1) + ' ' + (y + ryBot).toFixed(1) + ', ' + cx + ' ' + (y + ryBot).toFixed(1),
            'C ' + (cx - rx * 0.55).toFixed(1) + ' ' + (y + ryBot).toFixed(1) + ', ' + (cx - rx).toFixed(1) + ' ' + (y + ryBot * 0.68).toFixed(1) + ', ' + (cx - rx).toFixed(1) + ' ' + (y + 0.6).toFixed(1),
            'C ' + (cx - rx).toFixed(1) + ' ' + (y - 0.6).toFixed(1) + ', ' + (cx - rx * 0.65).toFixed(1) + ' ' + (y - ryTop * 0.42).toFixed(1) + ', ' + cx + ' ' + (y - ryTop).toFixed(1),
            'Z'
        ].join(' ');
    }

    function renderDrop(pullPx) {
        const p = Math.max(0, Math.min(pullPx, maxPull));
        freeDrop.setAttribute('opacity', '0');
        if (p <= 1.2) {
            waterBody.setAttribute('d', '');
            waterGlint.setAttribute('opacity', '0');
            return;
        }
        const shape = buildHangingDropPath(p);
        waterBody.setAttribute('d', shape.d);
        waterGlint.setAttribute('d', shape.glint);
        waterGlint.setAttribute('opacity', Math.min(0.75, shape.u * 0.75).toFixed(2));
        mainEl.classList.remove('vl-pull-rebound');
        mainEl.style.transform = 'translate3d(0, ' + Math.round(p * 0.45) + 'px, 0)';
    }

    function resetRest() {
        mainEl.classList.add('vl-pull-rebound');
        mainEl.style.transform = '';
        waterBody.setAttribute('d', '');
        waterGlint.setAttribute('opacity', '0');
        freeDrop.setAttribute('opacity', '0');
        window.setTimeout(function () {
            if (!isPulling && !isRefreshing) {
                mainEl.classList.remove('vl-pull-rebound');
            }
        }, 300);
    }

    let isRefreshing = false;
    function triggerWaterDropRefresh(releasePull) {
        if (isRefreshing) return;
        isRefreshing = true;

        const finishRefreshReload = function () {
            try {
                sessionStorage.setItem('vl_skip_entry_loader', '1');
                sessionStorage.setItem('vl_pull_refreshing', '1');
                sessionStorage.setItem('vl_skeleton_pending', '1');
            } catch (err) {}
            window.location.reload();
        };

        if (reduceMotion) {
            wrap.classList.add('is-refreshing');
            if (window.VendoLink && typeof window.VendoLink.showSkeleton === 'function') {
                window.VendoLink.showSkeleton('Refreshing panels');
            }
            window.setTimeout(finishRefreshReload, 160);
            return;
        }

        const startPull = releasePull || 48;
        const startShape = buildHangingDropPath(startPull);
        const fallStartY = startShape.dropY;
        const fallTargetY = 21;

        mainEl.classList.add('vl-pull-rebound');
        mainEl.style.transform = 'translate3d(0, 26px, 0)';
        waterGlint.setAttribute('opacity', '0');

        const t0 = performance.now();
        const pinDuration = 180;

        function animatePinchOff(now) {
            const t = Math.min(1, (now - t0) / pinDuration);
            const recoilAmp = 9.5 * Math.exp(-4.6 * t) * Math.cos(12 * t);
            if (Math.abs(recoilAmp) > 0.25 && t < 0.94) {
                waterBody.setAttribute('d', buildRecoilPath(Math.max(0, recoilAmp), 26));
            } else {
                waterBody.setAttribute('d', '');
            }

            const grav = t * t;
            const curY = fallStartY + (fallTargetY - fallStartY) * grav;
            const stretch = Math.max(0, 1 - t * 0.85);
            freeDrop.setAttribute('d', buildFreeTeardrop(curY, stretch));
            freeDrop.setAttribute('opacity', (1 - Math.max(0, t - 0.85) * 6).toFixed(2));

            if (t < 1) {
                window.requestAnimationFrame(animatePinchOff);
            } else {
                freeDrop.setAttribute('opacity', '0');
                waterBody.setAttribute('d', '');
                wrap.classList.add('is-refreshing');
                if (window.VendoLink && typeof window.VendoLink.showSkeleton === 'function') {
                    window.VendoLink.showSkeleton('Refreshing panels');
                }
                window.setTimeout(finishRefreshReload, 280);
            }
        }

        window.requestAnimationFrame(animatePinchOff);
    }

    window.VendoLink = window.VendoLink || {};
    window.VendoLink.triggerRefresh = triggerWaterDropRefresh;

    // Clear pull transforms on browser back/forward bfcache restore
    window.addEventListener('pageshow', function () {
        isRefreshing = false;
        isPulling = false;
        wrap.classList.remove('is-refreshing');
        mainEl.style.transform = '';
    });

    function hasScrolledAncestor(target) {
        let el = target && target.nodeType === 1 ? target : null;
        while (el && el !== mainEl && el !== document.body) {
            const st = window.getComputedStyle(el);
            if ((st.overflowY === 'auto' || st.overflowY === 'scroll') && el.scrollTop > 1) {
                return true;
            }
            if ((st.overflowX === 'auto' || st.overflowX === 'scroll') && el.scrollWidth > el.clientWidth + 4) {
                return true;
            }
            el = el.parentElement;
        }
        return false;
    }

    let tracking = false;
    let isPulling = false;
    let activePointerId = null;
    let startX = 0;
    let startY = 0;
    let currentPull = 0;
    let activeType = 'touch';

    mainContent.addEventListener('pointerdown', function (e) {
        if (isRefreshing || tracking) return;
        if (e.pointerType === 'mouse' && e.button !== 0) return;
        if ((window.scrollY || document.documentElement.scrollTop || 0) > 2) return;
        if (document.querySelector('.modal.show, .offcanvas.show, .dropdown-menu.show, .sidebar.sidebar-open')) return;
        const target = e.target;
        if (!target || !target.closest) return;
        if (target.closest('#topnav, #sidebar, .modal, .offcanvas, .dropdown-menu, input, textarea, select, option, label, button, a, canvas, code, pre, [contenteditable="true"], [data-no-pull]')) {
            return;
        }
        if (hasScrolledAncestor(target)) return;

        tracking = true;
        isPulling = false;
        activePointerId = e.pointerId;
        activeType = e.pointerType || 'touch';
        startX = e.clientX;
        startY = e.clientY;
        currentPull = 0;
    }, { passive: true });

    window.addEventListener('pointermove', function (e) {
        if (!tracking || e.pointerId !== activePointerId) return;
        const dx = e.clientX - startX;
        const dy = e.clientY - startY;

        if (!isPulling) {
            const slop = activeType === 'mouse' ? 16 : 10;
            const ratioReq = activeType === 'mouse' ? 1.8 : 1.35;
            if (dy < -6 || Math.abs(dx) > Math.max(10, dy / ratioReq)) {
                tracking = false;
                activePointerId = null;
                return;
            }
            if (dy < slop) return;
            if ((window.scrollY || document.documentElement.scrollTop || 0) > 2) {
                tracking = false;
                activePointerId = null;
                return;
            }
            isPulling = true;
            if (activeType === 'mouse' && window.getSelection) {
                try { window.getSelection().removeAllRanges(); } catch (err) {}
            }
        }

        if (isPulling) {
            const slop = activeType === 'mouse' ? 16 : 10;
            currentPull = Math.min(maxPull, Math.max(0, (dy - slop) * 0.42));
            renderDrop(currentPull);
        }
    }, { passive: true });

    window.addEventListener('touchmove', function (e) {
        if (isPulling && e.cancelable) {
            e.preventDefault();
        }
    }, { passive: false });

    function handlePointerEnd(e) {
        if (!tracking || (e && e.pointerId !== activePointerId)) return;
        const wasPulling = isPulling;
        const finalPull = currentPull;
        tracking = false;
        isPulling = false;
        activePointerId = null;
        currentPull = 0;

        if (!wasPulling) return;
        if (finalPull >= threshold) {
            triggerWaterDropRefresh(finalPull);
        } else {
            resetRest();
        }
    }

    window.addEventListener('pointerup', handlePointerEnd);
    window.addEventListener('pointercancel', handlePointerEnd);
}
