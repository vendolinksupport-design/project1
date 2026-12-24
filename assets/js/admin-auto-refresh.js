(() => {
    'use strict';

    const intervalMs = 5000;
    const idleMs = 1200;
    const scrollKey = 'vl_admin_scroll_' + window.location.pathname + window.location.search;
    const stateKey = 'vl_admin_ui_state_' + window.location.pathname + window.location.search;
    let lastActivity = Date.now();
    let dirtyForm = false;
    let submitting = false;

    let savedState = null;
    try {
        savedState = JSON.parse(sessionStorage.getItem(stateKey) || 'null');
    } catch (error) {
        savedState = null;
    }
    if (savedState && typeof savedState === 'object') {
        try { sessionStorage.removeItem(stateKey); } catch (error) {}
        if (Array.isArray(savedState.collapses)) {
            savedState.collapses.forEach((id) => {
                const panel = id ? document.getElementById(id) : null;
                if (!panel || !panel.classList.contains('collapse')) return;
                panel.classList.add('show');
                document.querySelectorAll('[data-bs-target="#' + id + '"], [href="#' + id + '"]').forEach((trigger) => {
                    trigger.classList.remove('collapsed');
                    trigger.setAttribute('aria-expanded', 'true');
                });
            });
        }
        if (savedState.inputs && typeof savedState.inputs === 'object') {
            Object.keys(savedState.inputs).forEach((id) => {
                const inputEl = document.getElementById(id);
                if (!inputEl) return;
                inputEl.value = savedState.inputs[id];
                if (id === 'machineSearchInput' && typeof window.filterMachinesTable === 'function') {
                    window.filterMachinesTable(inputEl.value);
                }
            });
        }
    }

    let savedScroll = null;
    try {
        savedScroll = sessionStorage.getItem(scrollKey);
    } catch (error) {
        savedScroll = null;
    }
    if (savedScroll !== null) {
        try { sessionStorage.removeItem(scrollKey); } catch (error) {}
        window.requestAnimationFrame(() => window.scrollTo({ top: Number(savedScroll) || 0, behavior: 'instant' }));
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
            sessionStorage.setItem('vl_skip_entry_loader', '1');
            sessionStorage.removeItem('vl_pull_refreshing');
            sessionStorage.removeItem('vl_skeleton_pending');
            sessionStorage.setItem(scrollKey, String(window.scrollY));
            const openCollapses = Array.prototype.slice
                .call(document.querySelectorAll('main .collapse.show[id]'))
                .map((el) => el.id)
                .filter(Boolean);
            const savedInputs = {};
            const searchEl = document.getElementById('machineSearchInput');
            if (searchEl && searchEl.value) {
                savedInputs.machineSearchInput = searchEl.value;
            }
            if (openCollapses.length > 0 || Object.keys(savedInputs).length > 0) {
                sessionStorage.setItem(stateKey, JSON.stringify({ collapses: openCollapses, inputs: savedInputs }));
            }
        } catch (error) {
            // Session storage may be disabled; refresh still works without restoring scroll/state.
        }
        window.location.reload();
    }, intervalMs);
})();
