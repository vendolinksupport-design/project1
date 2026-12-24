<?php
/**
 * ============================================================
 * VendoLink — Terms & Conditions and Privacy Policy Modal
 * ============================================================
 *
 * Dark-themed legal agreement modal (Terms & Conditions + RA 10173
 * Data Privacy Policy v1.0) for Customer/Owner registration.
 */
?>
<!-- Legal Agreement Modal (Terms & Conditions + Data Privacy Policy) -->
<div class="modal fade" id="legalAgreementModal" tabindex="-1" aria-labelledby="legalAgreementModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="background-color: var(--vl-surface-1); border: 1px solid var(--vl-border); color: var(--vl-text-primary); border-radius: 14px; box-shadow: 0 25px 60px rgba(0, 0, 0, 0.75);">
            <div class="modal-header border-secondary border-opacity-25 pb-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 rounded-3 bg-info bg-opacity-10 text-info">
                        <i class="bi bi-file-earmark-text fs-5"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-white mb-0" id="legalAgreementModalLabel">VendoLink Legal Agreement</h5>
                        <p class="text-secondary small mb-0" style="font-size: 0.78rem;">Effective Date: December 2026 &bull; Version 1.0</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="px-3 px-sm-4 pt-3 border-bottom border-secondary border-opacity-25">
                <ul class="nav nav-pills gap-2 pb-3" id="legalAgreementTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active btn-sm px-3 py-1.5" id="legal-terms-tab" data-bs-toggle="pill" data-bs-target="#termsTabPane" type="button" role="tab" aria-controls="termsTabPane" aria-selected="true">
                            <i class="bi bi-journal-check me-1"></i>Terms &amp; Conditions
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link btn-sm px-3 py-1.5" id="legal-privacy-tab" data-bs-toggle="pill" data-bs-target="#privacyTabPane" type="button" role="tab" aria-controls="privacyTabPane" aria-selected="false">
                            <i class="bi bi-shield-lock me-1"></i>Data Privacy Policy (RA 10173)
                        </button>
                    </li>
                </ul>
            </div>

            <div class="modal-body p-3 p-sm-4" style="font-size: 0.9rem; line-height: 1.6; color: var(--vl-text-secondary);">
                <div class="tab-content" id="legalAgreementTabContent">
                    <?php $activeLegalTab = 'terms'; require __DIR__ . '/legal_content_sections.php'; ?>
                </div>
            </div>

            <div class="modal-footer border-secondary border-opacity-25 justify-content-between">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-info btn-sm px-3 fw-semibold" id="btnAcceptLegalAgreement">
                    <i class="bi bi-check2-circle me-1"></i>I Agree &amp; Accept
                </button>
            </div>
        </div>
    </div>
</div>
<style>
#legalAgreementModal .nav-pills .nav-link {
    color: var(--vl-text-secondary);
    background: var(--vl-surface-2);
    border: 1px solid var(--vl-border);
}
#legalAgreementModal .nav-pills .nav-link.active {
    color: #ffffff;
    background: var(--vl-primary);
    border-color: var(--vl-primary);
    font-weight: 600;
}
</style>
