<?php
/**
 * ============================================================
 * VendoLink — Public Legal Disclosures Page
 * ============================================================
 *
 * Standalone, unauthenticated public view for Terms & Conditions
 * and Data Privacy Policy (RA 10173).
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_start();
}

$requestedTab   = $_GET['tab'] ?? ($legalDefaultTab ?? 'terms');
$activeLegalTab = ($requestedTab === 'privacy') ? 'privacy' : 'terms';
$pageTitle      = ($activeLegalTab === 'privacy') ? 'Privacy Policy (RA 10173)' : 'Terms & Conditions';

$backHref  = BASE_URL . '/auth/login.php';
$backLabel = 'Back to Sign In';
if (is_logged_in()) {
    $backHref  = has_role([ROLE_ADMIN, ROLE_SUPPORT])
        ? BASE_URL . '/admin/dashboard/index.php'
        : BASE_URL . '/dashboard/index.php';
    $backLabel = 'Back to Dashboard';
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-wrapper auth-wrapper-centered py-4 px-3" style="min-height: 100vh; align-items: flex-start; padding-right: 4rem !important;">
    <div class="container" style="max-width: 880px;">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <a href="<?= e($backHref) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i><?= e($backLabel) ?>
            </a>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-outline-info btn-sm" onclick="window.print()">
                    <i class="bi bi-printer me-1"></i>Print
                </button>
            </div>
        </div>

        <div class="card border-secondary border-opacity-25 shadow-lg" style="background-color: var(--vl-surface-1); color: var(--vl-text-primary); border-radius: 14px;">
            <div class="card-header border-secondary border-opacity-25 p-3 p-sm-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="p-2 rounded-3 bg-info bg-opacity-10 text-info">
                        <i class="bi bi-file-earmark-text fs-4"></i>
                    </div>
                    <div>
                        <h1 class="h4 fw-bold text-white mb-0">VendoLink Legal Agreement</h1>
                        <p class="text-secondary small mb-0">Effective Date: December 2026 &bull; Version 1.0</p>
                    </div>
                </div>

                <ul class="nav nav-pills gap-2" id="publicLegalTabs" role="tablist" data-url-tab-param="tab">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= $activeLegalTab === 'terms' ? 'active' : '' ?> btn-sm px-3 py-1.5"
                                id="legal-terms-tab" data-tab-key="terms" data-bs-toggle="pill" data-bs-target="#termsTabPane"
                                type="button" role="tab" aria-controls="termsTabPane"
                                aria-selected="<?= $activeLegalTab === 'terms' ? 'true' : 'false' ?>">
                            <i class="bi bi-journal-check me-1"></i>Terms &amp; Conditions
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= $activeLegalTab === 'privacy' ? 'active' : '' ?> btn-sm px-3 py-1.5"
                                id="legal-privacy-tab" data-tab-key="privacy" data-bs-toggle="pill" data-bs-target="#privacyTabPane"
                                type="button" role="tab" aria-controls="privacyTabPane"
                                aria-selected="<?= $activeLegalTab === 'privacy' ? 'true' : 'false' ?>">
                            <i class="bi bi-shield-lock me-1"></i>Data Privacy Policy (RA 10173)
                        </button>
                    </li>
                </ul>
            </div>

            <div class="card-body p-3 p-sm-4" style="font-size: 0.92rem; line-height: 1.65; color: var(--vl-text-secondary);">
                <div class="tab-content" id="publicLegalTabContent">
                    <?php require __DIR__ . '/views/partials/legal_content_sections.php'; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
#publicLegalTabs .nav-link {
    color: var(--vl-text-secondary);
    background: var(--vl-surface-2);
    border: 1px solid var(--vl-border);
}
#publicLegalTabs .nav-link.active {
    color: #ffffff;
    background: var(--vl-primary);
    border-color: var(--vl-primary);
    font-weight: 600;
}
</style>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
