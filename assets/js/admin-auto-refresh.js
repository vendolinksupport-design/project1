(() => {
    'use strict';

    const intervalMs = 5000;
    const idleMs = 1200;
    const scrollKey = 'vl_admin_scroll_' + window.location.pathname + window.location.search;
    let lastActivity = Date.now();
    let dirtyForm = false;
    let submitting = false;

    let savedScroll = null;
    try {
        savedScroll = sessionStorage.getItem(scrollKey);
    } catch (error) {
        savedScroll = null;
    }
    if (savedScroll !== null) {
        try { sessionStorage.removeItem(scrollKey); } catch (error) {}
        window.requestAnimationFrame(() => window.scrollTo(0, Number(savedScroll) || 0));
    }

    const markActivity = () => {
        lastActivity = Date.now();
    };

    ['pointerdown', 'keydown', 'scroll', 'touchstart'].forEach((eventName) => {
        window.addEventListener(eventName, markActivity, { passive: true });
    });

    document.addEventListener('input', (event) => {
        markActivity();
        if (event.target && event.target.closest('form')) dirtyForm = true;
    }, true);

    document.addEventListener('change', (event) => {
        markActivity();
        if (event.target && event.target.closest('form')) dirtyForm = true;
    }, true);

    document.addEventListener('submit', () => {
        dirtyForm = false;
        submitting = true;
        window.setTimeout(() => { submitting = false; }, 10000);
    }, true);

    document.addEventListener('reset', () => { dirtyForm = false; }, true);

    const isEditing = () => {
        const active = document.activeElement;
        const focusedEditor = active && active.matches('input:not([type="hidden"]), textarea, select, [contenteditable="true"]');
        return Boolean(
            dirtyForm ||
            submitting ||
            focusedEditor ||
            document.querySelector('.modal.show, .offcanvas.show, .dropdown-menu.show')
        );
    };

    window.setInterval(() => {
        if (document.visibilityState !== 'visible') return;
        if (Date.now() - lastActivity < idleMs || isEditing()) return;

        try {
            sessionStorage.setItem(scrollKey, String(window.scrollY));
        } catch (error) {
            // Session storage may be disabled; refresh still works without restoring scroll.
        }
        window.location.reload();
    }, intervalMs);
})();
