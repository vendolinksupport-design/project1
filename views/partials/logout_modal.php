<?php
/**
 * ============================================================
 * VendoLink — Shared Sign-Out Overlay (Owner & Admin)
 * ============================================================
 */
?>
<div class="modal fade vl-logout-modal" id="logoutConfirmModal" tabindex="-1" aria-labelledby="logoutModalTitle" aria-hidden="true" style="z-index: 10040;">
    <div class="modal-dialog modal-dialog-centered vl-logout-dialog">
        <div class="modal-content vl-logout-sheet">
            <div class="vl-logout-head">
                <div class="vl-logout-icon" aria-hidden="true">
                    <i class="bi bi-box-arrow-right"></i>
                </div>
                <div class="min-w-0">
                    <h5 class="vl-logout-title" id="logoutModalTitle">Sign out?</h5>
                    <p class="vl-logout-desc">You'll need to log in again to use VendoLink.</p>
                </div>
            </div>

            <label class="vl-logout-check-row" for="logoutAllDevicesCheckbox">
                <input type="checkbox" class="vl-logout-checkbox" id="logoutAllDevicesCheckbox">
                <span class="vl-logout-check-text">Also sign out all other devices</span>
                <span class="vl-new-pill">NEW</span>
            </label>

            <div class="vl-logout-actions">
                <button type="button" class="btn vl-logout-cancel" data-bs-dismiss="modal">Cancel</button>
                <a id="logoutConfirmActionBtn"
                   href="<?= BASE_URL ?>/auth/logout.php"
                   data-base-url="<?= BASE_URL ?>/auth/logout.php"
                   class="btn btn-danger vl-logout-submit logout-action-btn">
                    Sign out
                </a>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var modalEl = document.getElementById('logoutConfirmModal');
    var chkEl   = document.getElementById('logoutAllDevicesCheckbox');
    var btnEl   = document.getElementById('logoutConfirmActionBtn');
    if (!modalEl || !chkEl || !btnEl) return;

    function syncLogoutAction() {
        var baseUrl = btnEl.getAttribute('data-base-url') || '<?= BASE_URL ?>/auth/logout.php';
        var targetUrl = chkEl.checked ? (baseUrl + '?all_devices=1') : baseUrl;
        btnEl.textContent = chkEl.checked ? 'Sign out all' : 'Sign out';
        btnEl.setAttribute('href', targetUrl);
        btnEl.dataset.logoutUrl = targetUrl;
    }

    chkEl.addEventListener('change', syncLogoutAction);
    modalEl.addEventListener('show.bs.modal', function () {
        chkEl.checked = false;
        syncLogoutAction();
    });
    btnEl.addEventListener('click', syncLogoutAction);
    syncLogoutAction();
})();
</script>
