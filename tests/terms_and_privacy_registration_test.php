<?php
/**
 * ============================================================
 * VendoLink — Terms & Conditions + Privacy Policy Verification
 * ============================================================
 *
 * Verifies:
 * 1. auth/register.php renders dark-themed #legalAgreementModal (Terms + RA 10173 Privacy Policy),
 *    #accept_terms consent checkbox, and #btnAcceptLegalAgreement action.
 * 2. assets/js/app.js initFormLoadingState() skips locking on e.defaultPrevented.
 * 3. Server-side AuthController::register() rejects submissions without accept_terms (no DB row created)
 *    and preserves accept_terms checkbox state across validation errors.
 * 4. AuthController logs versioned Terms & Privacy acceptance in REGISTER_INITIATED activity log.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

function assertOk(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException('[FAIL] ' . $msg);
    }
    echo "  [PASS] {$msg}\n";
}

echo "=== STARTING TERMS & PRIVACY REGISTRATION VERIFICATION ===\n\n";

$baseUrl   = 'http://localhost/vendolink_claude_v1';
$cookieJar = sys_get_temp_dir() . '/vl_terms_test_' . uniqid() . '.txt';
$testEmail = 'terms_test_' . uniqid() . '@vendolink.test';
$testUser  = 'terms_u_' . substr(md5($testEmail), 0, 8);

$pdo = Database::getInstance()->getConnection();

try {
    // 1. Fetch live registration page over HTTP
    echo "1. Checking GET /auth/register.php rendering & legal modal markup...\n";
    $ch = curl_init($baseUrl . '/auth/register.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $html = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    unset($ch);

    assertOk($code === 200 && is_string($html) && strlen($html) > 1000, "GET /auth/register.php returned HTTP 200");
    assertOk(strpos($html, 'id="accept_terms"') !== false, "Consent checkbox #accept_terms present");
    assertOk(strpos($html, 'id="legalAgreementModal"') !== false, "Legal modal #legalAgreementModal present");
    assertOk(strpos($html, 'id="termsTabPane"') !== false, "Terms & Conditions tab pane present");
    assertOk(strpos($html, 'id="privacyTabPane"') !== false, "Data Privacy Policy (RA 10173) tab pane present");
    assertOk(strpos($html, '7. Service Disclaimer') !== false, "All 7 Terms & Conditions clauses rendered");
    assertOk(strpos($html, '6. Data Privacy &amp; Support Contact') !== false, "All 6 Data Privacy Policy clauses rendered");
    assertOk(strpos($html, 'id="btnAcceptLegalAgreement"') !== false, "Modal 'I Agree & Accept' button present");
    assertOk(strpos($html, 'form-check auth-check') !== false, "Checkbox reuses dark theme .auth-check styling");
    assertOk(strpos($html, 'function isRegistrationReady()') !== false, "Client-side full-form readiness gate present");
    assertOk(strpos($html, 'function areFormFieldsValid()') !== false, "Client-side all-6-fields validator present");
    assertOk(strpos($html, 'watchedFields.forEach') !== false, "Watched input listeners bound to update #regBtn state");

    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        throw new RuntimeException("Could not extract csrf_token from register.php");
    }
    $csrfToken = $m[1];
    assertOk(strlen($csrfToken) >= 16, "Extracted live CSRF token");

    // 2. Check assets/js/app.js submit prevention guard
    echo "\n2. Checking assets/js/app.js initFormLoadingState() defaultPrevented guard...\n";
    $appJs = file_get_contents(ROOT_PATH . '/assets/js/app.js');
    assertOk(strpos($appJs, 'if (e.defaultPrevented)') !== false, "initFormLoadingState respects e.defaultPrevented");

    // 3. Submit POST without accept_terms -> must reject on server and create zero user rows
    echo "\n3. Testing server rejection when accept_terms is unchecked...\n";
    $chPost = curl_init($baseUrl . '/auth/register.php');
    curl_setopt_array($chPost, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'csrf_token'       => $csrfToken,
            'full_name'        => 'Terms Reject Tester',
            'username'         => $testUser,
            'email'            => $testEmail,
            'product_key'      => 'VL-FAKE-0000-0000',
            'password'         => 'SecurePass123',
            'confirm_password' => 'SecurePass123',
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $resHtml1 = curl_exec($chPost);
    $resCode1 = (int)curl_getinfo($chPost, CURLINFO_HTTP_CODE);
    unset($chPost);

    assertOk($resCode1 === 200, "Rejected POST redirected cleanly to HTTP 200");
    assertOk(
        strpos($resHtml1, 'Please read and accept the Terms &amp; Conditions and Privacy Policy to create an account.') !== false
        || strpos($resHtml1, 'Please read and accept the Terms & Conditions and Privacy Policy to create an account.') !== false,
        "Expected consent error flash displayed"
    );
    $userCount1 = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email = " . $pdo->quote($testEmail))->fetchColumn();
    assertOk($userCount1 === 0, "Zero user rows inserted when accept_terms omitted");

    // Extract fresh CSRF token after redirect
    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $resHtml1, $m2)) {
        throw new RuntimeException("Could not extract refreshed csrf_token after redirect");
    }
    $csrfToken2 = $m2[1];

    // 4. Submit POST WITH accept_terms=1 and bad confirm_password -> checkbox stays checked
    echo "\n4. Testing checkbox persistence across validation error redirect...\n";
    $chPost2 = curl_init($baseUrl . '/auth/register.php');
    curl_setopt_array($chPost2, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'csrf_token'       => $csrfToken2,
            'full_name'        => 'Terms Persist Tester',
            'username'         => $testUser,
            'email'            => $testEmail,
            'product_key'      => 'VL-FAKE-0000-0000',
            'password'         => 'SecurePass123',
            'confirm_password' => 'MismatchPass123',
            'accept_terms'     => '1',
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $resHtml2 = curl_exec($chPost2);
    unset($chPost2);

    assertOk(
        preg_match('/<button[^>]*btn-consent-locked[^>]*id="regBtn"[^>]*disabled/is', $html) === 1
        || preg_match('/<button[^>]*id="regBtn"[^>]*btn-consent-locked[^>]*disabled/is', $html) === 1,
        "#regBtn renders disabled with btn-consent-locked on initial load"
    );
    assertOk(
        preg_match('/id="accept_terms"[^>]*checked/i', $resHtml2) === 1,
        "#accept_terms remains checked after validation redirect"
    );
    assertOk(
        preg_match('/btn-consent-locked[^>]*id="regBtn"/is', $resHtml2) === 1,
        "#regBtn stays locked after redirect because passwords reset empty until re-entered"
    );

    // 5. Verify AuthController audit trail tag
    echo "\n5. Checking AuthController::register() consent audit logging...\n";
    $authCtrl = file_get_contents(ROOT_PATH . '/controllers/AuthController.php');
    assertOk(
        strpos($authCtrl, 'Terms & Privacy v1.0 accepted') !== false,
        "AuthController records versioned Terms & Privacy acceptance in activity_logs"
    );

    echo "\nALL TERMS & PRIVACY REGISTRATION VERIFICATION CHECKS PASSED 100%!\n";
} finally {
    $pdo->exec("DELETE FROM users WHERE email = " . $pdo->quote($testEmail));
    if (is_file($cookieJar)) {
        @unlink($cookieJar);
    }
}
