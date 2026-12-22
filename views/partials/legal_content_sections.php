<?php
/**
 * ============================================================
 * VendoLink — Shared Legal Content (Terms & Privacy Policy)
 * ============================================================
 *
 * Single source of truth for both the registration modal and
 * the standalone public legal pages (legal.php, terms.php, privacy.php).
 */
?>
                    <!-- Tab 1: Terms & Conditions -->
                    <div class="tab-pane fade <?= ($activeLegalTab ?? 'terms') === 'terms' ? 'show active' : '' ?>" id="termsTabPane" role="tabpanel" aria-labelledby="legal-terms-tab" tabindex="0">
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
                    <div class="tab-pane fade <?= ($activeLegalTab ?? 'terms') === 'privacy' ? 'show active' : '' ?>" id="privacyTabPane" role="tabpanel" aria-labelledby="legal-privacy-tab" tabindex="0">
                        <h6 class="text-white fw-bold mb-2">VendoLink Data Privacy Policy (Philippine Data Privacy Act &mdash; RA 10173)</h6>
                        <p class="text-secondary small mb-3">VendoLink respects your privacy and processes personal and hardware telemetry data responsibly under Republic Act No. 10173:</p>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">1. Personal &amp; Hardware Information Collected</div>
                            <div>During registration and system operation, we collect your Full Name, Username, Email Address, optional Business Profile details (business name, business email, contact number, and business address), bcrypt-hashed password, Activation Key bindings, machine codes, device MAC address, controller IP/Wi-Fi signal telemetry, activity audit logs (timestamp, IP, browser agent), and machine sales/maintenance records.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">2. Lawful Purpose &amp; Email Communications Consent</div>
                            <div>Your information is used strictly to authenticate your Owner account, deliver single-use 6-digit OTP verification and password-reset emails, operate your monitoring dashboard, trigger hardware/tank/maintenance alerts and optional daily summaries, and generate your sales and audit reports.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">3. Strict Non-Sale Policy &amp; Limited Processing</div>
                            <div>VendoLink does not sell, rent, or disclose your personal data or revenue figures to advertisers or unrelated third parties. Email transport is processed solely to deliver verification codes and system notifications.</div>
                        </div>

                        <div class="mb-3">
                            <div class="fw-semibold text-info">4. Security Safeguards &amp; Data Retention</div>
                            <div>Account passwords are protected with bcrypt hashing, OTP codes expire after five minutes and are single-use, forms are CSRF-protected, and machine data is isolated per Owner account. Active Notifications are displayed for 7, 30, or 90 days as configured in Settings before moving to History, where records are retained for 12 months and then automatically purged (with optional CSV export beforehand). Core account and audit records are retained while your Owner account remains active or as required for operational auditing.</div>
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
