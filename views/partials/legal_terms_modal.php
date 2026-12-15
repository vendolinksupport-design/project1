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
        <div class="modal-content" style="background-color: #0f172a; border: 1px solid #1e293b; color: #f8fafc; border-radius: 14px; box-shadow: 0 25px 60px rgba(0, 0, 0, 0.75);">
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

            <div class="modal-body p-3 p-sm-4" style="font-size: 0.9rem; line-height: 1.6; color: #cbd5e1;">
                <div class="tab-content" id="legalAgreementTabContent">
                    <!-- Tab 1: Terms & Conditions -->
                    <div class="tab-pane fade show active" id="termsTabPane" role="tabpanel" aria-labelledby="legal-terms-tab" tabindex="0">
                        <h6 class="text-white fw-bold mb-2">VendoLink Customer &amp; Machine Owner Terms &amp; Conditions</h6>
                        <p class="text-secondary small mb-3">By creating a VendoLink Owner account and activating controller hardware, you agree to the following terms:</p>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">1. Eligibility &amp; Hardware Activation Key Binding</div>
                            <div>Registration requires a valid, unused VendoLink Activation Key issued for your VendoLink controller hardware. Each key binds the associated machine to your Owner account upon email verification. Sharing, reselling, or claiming keys belonging to hardware you do not own or manage is prohibited.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">2. Owner Account Security &amp; Authorized Access</div>
                            <div>You are responsible for safeguarding your login password, email verification codes (OTP), and linked machine tokens. Activities performed under your authenticated Owner session are treated as authorized actions by your business.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">3. Connected Telemetry &amp; Automated Maintenance Lockout</div>
                            <div>VendoLink controllers communicate service events, tank sensor states, coin activity, and maintenance schedules with the server. When a critical service reminder configured on your machine becomes overdue, the system automatically engages Maintenance Lock and disables customer vending on that machine until you mark the maintenance task completed.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">4. Sales Audit, Offline Queue &amp; Physical Cash Responsibility</div>
                            <div>Digital transaction totals and cash collection logs are synchronized from device telemetry and offline controller queues upon reconnection. While VendoLink provides automated variance and audit tools, physical coin box handling, counting, and reconciliation remain the Owner's sole operational responsibility.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">5. Wireless OTA Firmware Updates &amp; Power-Interruption Recovery</div>
                            <div>Authorized administrators may publish wireless Over-The-Air (OTA) firmware updates for compatible controllers. Controllers automatically defer OTA installation while a customer session or credit balance is active and preserve interrupted sessions across power outages for safe recovery.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">6. Prohibited Conduct &amp; Account Suspension</div>
                            <div>You agree not to tamper with hardware identity tokens, bypass security controls, flood API endpoints, inject unauthorized firmware, or access another customer's tenant data. VendoLink reserves the right to suspend accounts involved in abuse or security violations.</div>
                        </div>

                        <div class="mb-0">
                            <div class="fw-semibold text-info">7. Service Disclaimer, Limitation of Liability &amp; Updates</div>
                            <div>VendoLink monitoring is provided on an &ldquo;as is&rdquo; basis and depends on local Wi-Fi, electrical power, and hosting availability. VendoLink is not liable for lost sales due to utility outages, damaged sensors, or unperformed maintenance. Material updates to these terms will carry a new effective version date.</div>
                        </div>
                    </div>

                    <!-- Tab 2: Data Privacy Policy (RA 10173) -->
                    <div class="tab-pane fade" id="privacyTabPane" role="tabpanel" aria-labelledby="legal-privacy-tab" tabindex="0">
                        <h6 class="text-white fw-bold mb-2">VendoLink Data Privacy Policy (Philippine Data Privacy Act &mdash; RA 10173)</h6>
                        <p class="text-secondary small mb-3">VendoLink respects your privacy and processes personal and hardware telemetry data responsibly under Republic Act No. 10173:</p>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">1. Personal &amp; Hardware Information Collected</div>
                            <div>During registration and system operation, we collect your Full Name, Username, Email Address, bcrypt-hashed password, Activation Key bindings, machine codes, device MAC address, controller IP/Wi-Fi signal telemetry, activity audit logs (timestamp, IP, browser agent), and machine sales/maintenance records.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">2. Lawful Purpose &amp; Email Communications Consent</div>
                            <div>Your information is used strictly to authenticate your Owner account, deliver single-use 6-digit OTP verification and password-reset emails, operate your monitoring dashboard, trigger hardware/tank/maintenance alerts, and generate your sales and audit reports.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">3. Strict Non-Sale Policy &amp; Limited Processing</div>
                            <div>VendoLink does not sell, rent, or disclose your personal data or revenue figures to advertisers or unrelated third parties. Email transport is processed solely to deliver verification codes and critical system notifications.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">4. Security Safeguards &amp; Data Retention</div>
                            <div>Account passwords are protected with bcrypt hashing, OTP codes expire after five minutes and are single-use, forms are CSRF-protected, and machine data is isolated per Owner account. Records are retained while your Owner account remains active or as required for operational auditing.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">5. Your Rights as a Data Subject</div>
                            <div>Under RA 10173, you have the right to be informed, to access your stored profile and transaction logs, to update or rectify inaccurate details via your profile settings, and to request account deactivation or data erasure when no longer operating connected machines.</div>
                        </div>

                        <div class="mb-0">
                            <div class="fw-semibold text-info">6. Data Privacy &amp; Support Contact</div>
                            <div>For questions about these Terms, data privacy requests, or account deletion inquiries, contact VendoLink Support at <a href="mailto:vendolink.support@gmail.com" class="text-info text-decoration-underline">vendolink.support@gmail.com</a>.</div>
                        </div>
                    </div>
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
    color: #94a3b8;
    background: rgba(30, 41, 59, 0.7);
    border: 1px solid rgba(148, 163, 184, 0.2);
}
#legalAgreementModal .nav-pills .nav-link.active {
    color: #020617;
    background: #38bdf8;
    border-color: #38bdf8;
    font-weight: 600;
}
</style>
